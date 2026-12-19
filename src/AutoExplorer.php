<?php
declare(strict_types=1);

final class EnterpriseAutoExplorer {
    private const SKIP_DIRS = ['.git', '.svn', 'node_modules', 'vendor', '_backups', '_patch_backups'];
    private const CODE_EXT  = ['php', 'phtml', 'js', 'html', 'htm', 'css', 'ts', 'py', 'sql', 'json', 'md'];
    private const TEXT_EXT  = ['php', 'phtml', 'js', 'mjs', 'ts', 'tsx', 'jsx', 'html', 'htm', 'css', 'scss', 'less', 'sql', 'json', 'md', 'txt', 'xml', 'svg', 'yml', 'yaml', 'ini', 'conf', 'sh', 'bat', 'ps1', 'py', 'csv', 'log'];

    private const RULES = [
        ['hardcoded-secret', 'critical', 'inmediata', 'vulnerabilidad', 'security', '/(api[_-]?key|secret|app_enc_key|db_pass|password|passwd|token)\s*[:=]\s*[\'"][^\'"]{8,}[\'"]/i',
            'Posible credencial o secreto escrito en el código', 'Mover credenciales a archivo protegido fuera del código fuente y rotar claves.'],
        ['eval-usage', 'critical', 'inmediata', 'vulnerabilidad', 'security', '/\b(eval|assert)\s*\(/i',
            'Ejecución dinámica peligrosa eval() / assert()', 'Eliminar eval/assert y reemplazar por lógica explícita segura.'],
        ['cmd-injection', 'critical', 'inmediata', 'vulnerabilidad', 'security', '/\b(exec|shell_exec|system|passthru|proc_open|popen)\s*\([^)]*\$/i',
            'Posible inyección de comandos del sistema', 'Escapar argumentos con escapeshellarg() o evitar llamadas de sistema.'],
        ['unsafe-unserialize', 'critical', 'inmediata', 'vulnerabilidad', 'security', '/\bunserialize\s*\(\s*\$_(GET|POST|COOKIE|REQUEST)|unserialize\s*\(\s*\$[a-zA-Z0-9_]+\s*\)/i',
            'Uso de unserialize() inseguro', 'Sustituir por json_decode() o usar allowed_classes => false.'],
        ['lfi-rfi', 'high', 'alta', 'vulnerabilidad', 'security', '/\b(include|include_once|require|require_once)\b[^;]*(\$_(GET|POST|REQUEST|COOKIE)|\$[a-zA-Z_][a-zA-Z0-9_]*\s*[;.])/i',
            'Inclusión dinámica de archivos (LFI/RFI)', 'Restringir inclusiones mediante lista blanca cerrada de rutas.'],
        ['sql-concat', 'high', 'alta', 'vulnerabilidad', 'security', '/(SELECT|INSERT|UPDATE|DELETE)\b[^;]*(\.\s*\$|\{\s*\$|\$_(GET|POST|REQUEST))/i',
            'Consulta SQL concatenando variables (riesgo SQLi)', 'Usar sentencias preparadas PDO/MySQLi con parámetros enlazados (?).'],
        ['xss-output', 'high', 'alta', 'vulnerabilidad', 'security', '/(echo|print|\<\?=)\s+[^;]*\$_(GET|POST|REQUEST|COOKIE)/i',
            'Salida de entrada de usuario sin escapar (XSS)', 'Escapar salida con htmlspecialchars($val, ENT_QUOTES, "UTF-8").'],
        ['js-dom-xss', 'high', 'alta', 'vulnerabilidad', 'security', '/\.(innerHTML|outerHTML)\s*=|document\.write\s*\(/i',
            'Inserción DOM potencialmente vulnerable a XSS', 'Usar textContent o sanitizar estrictamente el contenido HTML.'],
        ['file-upload', 'high', 'alta', 'vulnerabilidad', 'security', '/\bmove_uploaded_file\s*\(/i',
            'Subida de archivos: verificar tipo MIME y extensión', 'Validar MIME real (finfo), extensión permitida y renombrar archivo.'],
        ['weak-hash', 'medium', 'media', 'vulnerabilidad', 'security', '/\b(md5|sha1)\s*\([^)]*(pass|pwd|clave|secret)/i',
            'Hash criptográfico débil para contraseñas', 'Migrar a password_hash(..., PASSWORD_BCRYPT) y password_verify().'],
        ['debug-enabled', 'medium', 'media', 'error', 'quality', '/(display_errors\s*[\'"]?\s*,\s*[\'"]?1|var_dump\s*\(|print_r\s*\(|phpinfo\s*\()/i',
            'Modo debug o volcado de datos visible en código', 'Desactivar display_errors en producción y eliminar var_dump/print_r/phpinfo.'],
        ['http-plain', 'low', 'baja', 'mejora', 'security', '/http:\/\/(?!localhost|127\.0\.0\.1|www\.w3\.org|schemas\.)/i',
            'URL externa sin cifrado HTTPS', 'Actualizar el enlace a HTTPS para cifrar la comunicación.'],
        ['todo-mark', 'low', 'baja', 'mejora', 'quality', '/\b(TODO|FIXME|XXX|HACK)\b/',
            'Marca técnica pendiente (TODO/FIXME)', 'Revisar el comentario pendiente y planificar su cierre.'],
    ];

    public static function isTextExtension(string $ext): bool {
        return in_array(strtolower($ext), self::TEXT_EXT, true);
    }

    public static function indexProjectFilesOnly(PDO $db, string $proj): array {
        $info = Security::getRegisteredProject($proj);
        if (!$info) {
            throw new RuntimeException('Project not registered: ' . $proj);
        }
        $root = $info['path'];
        $now = date('Y-m-d H:i:s');

        $db->prepare("INSERT INTO project_meta (project_name, status, updated_at) VALUES (?, 'sin_terminar', ?) ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)")
           ->execute([$proj, $now]);

        $stFile = $db->prepare("
            INSERT INTO project_files (project_name, path_hash, file_path, extension, size_bytes, line_count, file_hash, syntax_ok, issues_count, last_scanned_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, ?)
            ON DUPLICATE KEY UPDATE
                extension = VALUES(extension),
                size_bytes = VALUES(size_bytes),
                line_count = VALUES(line_count),
                file_hash = VALUES(file_hash),
                last_scanned_at = VALUES(last_scanned_at)
        ");

        $filesIndexed = 0;
        foreach (self::collectProjectFilesIterator($proj) as $file) {
            if (!$file->isFile() || !$file->isReadable()) continue;
            if ($filesIndexed >= 2500) break;

            $fname = strtolower($file->getFilename());
            if (in_array($fname, ['config.php', '.env', '.env.local', '.env.production', '.htaccess', '.htpasswd', 'ai_catalog.json'], true)) continue;

            $rel = ltrim(str_replace([$root, '\\'], ['', '/'], $file->getPathname()), '/');
            $ext = strtolower($file->getExtension());
            $size = (int)$file->getSize();
            $pathHash = sha1($proj . '|' . $rel);
            $lineCount = 0;
            $fHash = $size < 1_500_000 ? (string)@sha1_file($file->getPathname()) : (string)$size;

            if (self::isTextExtension($ext) && $size <= 1_500_000) {
                $content = (string)@file_get_contents($file->getPathname());
                if ($content !== '') {
                    $lineCount = substr_count(str_replace(["\r\n", "\r"], "\n", $content), "\n") + 1;
                }
            }

            $stFile->execute([$proj, $pathHash, $rel, $ext, $size, $lineCount, $fHash, $now]);
            $filesIndexed++;
        }

        return ['project' => $proj, 'files_indexed' => $filesIndexed];
    }

    public static function collectProjectFilesIterator(string $proj): iterable {
        $info = Security::getRegisteredProject($proj);
        if (!$info) return [];
        $root = $info['path'];
        return new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                function ($f) {
                    if (!$f->isReadable()) return false;
                    if ($f->isDir() && in_array($f->getFilename(), self::SKIP_DIRS, true)) return false;
                    return true;
                }
            )
        );
    }

    public static function searchInProjectFiles(string $proj, string $query, bool $caseSensitive = false, int $maxMatches = 200): array {
        $info = Security::getRegisteredProject($proj);
        if (!$info || $query === '') return [];
        $root = $info['path'];
        $matches = [];
        $filesChecked = 0;

        foreach (self::collectProjectFilesIterator($proj) as $file) {
            if (count($matches) >= $maxMatches || $filesChecked >= 2500) break;
            if (!$file->isFile() || !$file->isReadable()) continue;
            $fname = strtolower($file->getFilename());
            if (in_array($fname, ['config.php', '.env', '.env.local', '.env.production', '.htaccess', '.htpasswd', 'ai_catalog.json', 'ia-panel.json'], true)) continue;
            $ext = strtolower($file->getExtension());
            if (!self::isTextExtension($ext) || $file->getSize() > 1_500_000) continue;

            $filesChecked++;
            $content = (string)@file_get_contents($file->getPathname());
            if ($content === '') continue;

            $foundInFile = $caseSensitive ? str_contains($content, $query) : (mb_stripos($content, $query) !== false);
            if (!$foundInFile) continue;

            $rel = ltrim(str_replace([$root, '\\'], ['', '/'], $file->getPathname()), '/');
            $lines = preg_split("/\r\n|\n|\r/", $content);
            foreach ($lines as $idx => $line) {
                $hit = $caseSensitive ? str_contains($line, $query) : (mb_stripos($line, $query) !== false);
                if ($hit) {
                    $matches[] = [
                        'file'    => $rel,
                        'line'    => $idx + 1,
                        'snippet' => Security::maskSecrets(mb_substr(trim($line), 0, 220)),
                    ];
                    if (count($matches) >= $maxMatches) break 2;
                }
            }
        }
        return $matches;
    }

    public static function exploreAndAuditProject(PDO $db, string $proj, string $agentName = 'Auto-Explorador', bool $createTasks = true, bool $saveReport = true): array {
        $info = Security::getRegisteredProject($proj);
        if (!$info) {
            throw new RuntimeException('Project not registered: ' . $proj);
        }
        $root = $info['path'];
        $now = date('Y-m-d H:i:s');

        $db->prepare("INSERT INTO project_meta (project_name, status, updated_at) VALUES (?, 'sin_terminar', ?) ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)")
           ->execute([$proj, $now]);

        $filesIndexed = 0;
        $findings = [];

        $stFile = $db->prepare("
            INSERT INTO project_files (project_name, path_hash, file_path, extension, size_bytes, line_count, file_hash, syntax_ok, issues_count, last_scanned_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                extension = VALUES(extension),
                size_bytes = VALUES(size_bytes),
                line_count = VALUES(line_count),
                file_hash = VALUES(file_hash),
                syntax_ok = VALUES(syntax_ok),
                issues_count = VALUES(issues_count),
                last_scanned_at = VALUES(last_scanned_at)
        ");

        foreach (self::collectProjectFilesIterator($proj) as $file) {
            if (!$file->isFile() || !$file->isReadable()) continue;
            if ($filesIndexed >= 2500) break;

            $rel = ltrim(str_replace([$root, '\\'], ['', '/'], $file->getPathname()), '/');
            $fname = strtolower($file->getFilename());
            if (in_array($fname, ['config.php', '.env', '.env.local', '.env.production', '.htaccess', '.htpasswd', 'ai_catalog.json'], true)) {
                if (str_starts_with($fname, '.env')) {
                    $findings[] = [
                        'rule_id' => 'exposed-sensitive-file', 'severity' => 'high', 'urgency' => 'alta',
                        'finding_type' => 'vulnerabilidad', 'category' => 'security', 'file_path' => $rel,
                        'line_number' => 1, 'code_snippet' => $fname,
                        'title' => 'Archivo .env expuesto en carpeta web',
                        'description' => 'Mover fuera de la raíz pública o bloquear con .htaccess.',
                    ];
                }
                continue;
            }

            $ext = strtolower($file->getExtension());
            $size = (int)$file->getSize();
            $pathHash = sha1($proj . '|' . $rel);
            $lineCount = 0;
            $syntaxOk = 1;
            $fileIssues = 0;
            $fHash = $size < 1_500_000 ? (string)@sha1_file($file->getPathname()) : (string)$size;

            if (in_array($fname, ['dump.sql', 'backup.sql'], true) || str_ends_with($fname, '.sql') || str_ends_with($fname, '.bak')) {
                $findings[] = [
                    'rule_id' => 'exposed-sensitive-file', 'severity' => 'high', 'urgency' => 'alta',
                    'finding_type' => 'vulnerabilidad', 'category' => 'security', 'file_path' => $rel,
                    'line_number' => 1, 'code_snippet' => $fname,
                    'title' => 'Archivo SQL o respaldo expuesto en carpeta web',
                    'description' => 'Mover fuera de la carpeta pública o bloquear con .htaccess.',
                ];
                $fileIssues++;
            }

            if (in_array($ext, self::CODE_EXT, true) && $size <= 1_500_000) {
                $content = (string)@file_get_contents($file->getPathname());
                if ($content !== '') {
                    $lines = preg_split("/\r\n|\n|\r/", $content);
                    $lineCount = count($lines);

                    if (($ext === 'php' || $ext === 'phtml') && defined('TOKEN_PARSE')) {
                        try {
                            @token_get_all($content, TOKEN_PARSE);
                        } catch (\ParseError $pe) {
                            $syntaxOk = 0;
                            $fileIssues++;
                            $findings[] = [
                                'rule_id' => 'php-syntax-error', 'severity' => 'critical', 'urgency' => 'inmediata',
                                'finding_type' => 'error', 'category' => 'syntax', 'file_path' => $rel,
                                'line_number' => max(1, (int)$pe->getLine()),
                                'code_snippet' => Security::maskSecrets(trim((string)($lines[max(0, (int)$pe->getLine() - 1)] ?? ''))),
                                'title' => 'Error de sintaxis PHP: ' . $pe->getMessage(),
                                'description' => 'Error fatal en la línea ' . $pe->getLine() . '. Impide ejecutar el archivo.',
                            ];
                        } catch (\Throwable $e) {}
                    }

                    if ($lineCount > 1500) {
                        $fileIssues++;
                        $findings[] = [
                            'rule_id' => 'large-file', 'severity' => 'low', 'urgency' => 'baja',
                            'finding_type' => 'mejora', 'category' => 'maintainability', 'file_path' => $rel,
                            'line_number' => 1, 'code_snippet' => $lineCount . ' lines',
                            'title' => 'Archivo extenso (' . $lineCount . ' líneas)',
                            'description' => 'Evaluar dividir en módulos para facilitar mantenimiento.',
                        ];
                    }

                    if (in_array($ext, ['php', 'html', 'htm'], true) && preg_match('/<form[^>]+method=["\']?post/i', $content) && !preg_match('/csrf/i', $content)) {
                        $fileIssues++;
                        $findings[] = [
                            'rule_id' => 'missing-csrf-form', 'severity' => 'medium', 'urgency' => 'media',
                            'finding_type' => 'vulnerabilidad', 'category' => 'security', 'file_path' => $rel,
                            'line_number' => 1, 'code_snippet' => '<form method="POST">',
                            'title' => 'Formulario POST sin token CSRF aparente',
                            'description' => 'Añadir token CSRF oculto y verificar con hash_equals().',
                        ];
                    }

                    foreach ($lines as $idx => $line) {
                        if (strlen($line) > 2000) continue;
                        foreach (self::RULES as [$ruleId, $sev, $urg, $ftype, $cat, $regex, $title, $desc]) {
                            if (preg_match($regex, $line)) {
                                $fileIssues++;
                                $findings[] = [
                                    'rule_id' => $ruleId, 'severity' => $sev, 'urgency' => $urg,
                                    'finding_type' => $ftype, 'category' => $cat, 'file_path' => $rel,
                                    'line_number' => $idx + 1,
                                    'code_snippet' => Security::maskSecrets(mb_substr(trim($line), 0, 180)),
                                    'title' => $title, 'description' => $desc,
                                ];
                            }
                        }
                    }
                }
            }

            $stFile->execute([$proj, $pathHash, $rel, $ext, $size, $lineCount, $fHash, $syntaxOk, $fileIssues, $now]);
            $filesIndexed++;
        }

        if ($proj !== '__webroot__' && !is_file($root . DIRECTORY_SEPARATOR . 'index.php') && !is_file($root . DIRECTORY_SEPARATOR . 'index.html') && !is_file($root . DIRECTORY_SEPARATOR . 'index.htm')) {
            $findings[] = [
                'rule_id' => 'no-entrypoint', 'severity' => 'low', 'urgency' => 'baja',
                'finding_type' => 'mejora', 'category' => 'structure', 'file_path' => '/',
                'line_number' => 0, 'code_snippet' => '',
                'title' => 'Sin archivo index.php ni index.html en raíz',
                'description' => 'Añadir página de entrada o proteger el listado con Options -Indexes.',
            ];
        }

        $grouped = [];
        foreach ($findings as $f) {
            $gKey = $f['rule_id'] . '|' . $f['file_path'];
            if (!isset($grouped[$gKey])) {
                $grouped[$gKey] = $f;
                $grouped[$gKey]['lines'] = [$f['line_number']];
            } else {
                $grouped[$gKey]['lines'][] = $f['line_number'];
            }
        }
        $compactFindings = [];
        foreach ($grouped as $g) {
            $linesList = array_values(array_unique(array_filter($g['lines'], fn($n) => (int)$n > 0)));
            sort($linesList);
            $occ = count($g['lines']);
            if ($occ > 1) {
                $g['title'] = $g['title'] . " ({$occ} ocurrencias)";
                $linesTxt = implode(', ', array_slice($linesList, 0, 18)) . (count($linesList) > 18 ? '...' : '');
                $g['code_snippet'] = "Líneas: {$linesTxt}" . ($g['code_snippet'] !== '' ? ' | ' . $g['code_snippet'] : '');
            }
            $compactFindings[] = $g;
        }
        $findings = $compactFindings;

        $db->prepare("DELETE FROM audit_findings WHERE project_name = ? AND source = 'static' AND status = 'open'")->execute([$proj]);

        $stFind = $db->prepare("
            INSERT INTO audit_findings (project_name, finding_hash, rule_id, severity, urgency, finding_type, category, file_path, line_number, code_snippet, title, description, status, source, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', 'static', ?, ?)
            ON DUPLICATE KEY UPDATE
                severity = VALUES(severity), urgency = VALUES(urgency), finding_type = VALUES(finding_type),
                line_number = VALUES(line_number), code_snippet = VALUES(code_snippet), title = VALUES(title),
                description = VALUES(description), updated_at = VALUES(updated_at)
        ");
        $stFindId  = $db->prepare("SELECT id FROM audit_findings WHERE finding_hash = ? LIMIT 1");
        $stTaskChk = $db->prepare("SELECT id FROM project_tasks WHERE finding_id = ? LIMIT 1");
        $stTaskIns = $db->prepare("INSERT INTO project_tasks (project_name, title, description, task_type, priority, status, finding_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'pending', ?, ?, ?)");

        $counts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        $tasksCreated = 0;

        foreach ($findings as $f) {
            $counts[$f['severity']] = ($counts[$f['severity']] ?? 0) + 1;
            $hash = sha1($proj . '|' . $f['rule_id'] . '|' . $f['file_path']);
            $stFind->execute([
                $proj, $hash, $f['rule_id'], $f['severity'], $f['urgency'], $f['finding_type'],
                $f['category'], $f['file_path'], $f['line_number'], Security::maskSecrets((string)$f['code_snippet']),
                $f['title'], $f['description'], $now, $now
            ]);

            if ($createTasks && in_array($f['severity'], ['critical', 'high'], true)) {
                $stFindId->execute([$hash]);
                $fid = (int)$stFindId->fetchColumn();
                if ($fid > 0) {
                    $stTaskChk->execute([$fid]);
                    if (!$stTaskChk->fetchColumn()) {
                        $tTitle = '[' . strtoupper($f['urgency']) . '] ' . $f['title'] . ' — ' . $f['file_path'];
                        $tDesc  = $f['description'] . ($f['code_snippet'] !== '' ? "\n" . Security::maskSecrets((string)$f['code_snippet']) : '');
                        $tType  = $f['finding_type'] === 'mejora' ? 'improve' : 'fix';
                        $stTaskIns->execute([$proj, mb_substr($tTitle, 0, 195), $tDesc, $tType, 'high', $fid, $now, $now]);
                        $tasksCreated++;
                    }
                }
            }
        }
        $db->prepare("DELETE FROM project_tasks WHERE project_name = ? AND status = 'pending' AND finding_id IS NOT NULL AND finding_id NOT IN (SELECT id FROM audit_findings WHERE project_name = ?)")->execute([$proj, $proj]);

        $penalty = ($counts['critical'] * 18) + ($counts['high'] * 8) + ($counts['medium'] * 3) + ($counts['low'] * 1);
        $score = max(0, min(100, 100 - $penalty));

        if ($counts['critical'] > 0) {
            $db->prepare("UPDATE project_meta SET status = 'con_errores', updated_at = ? WHERE project_name = ? AND status = 'sin_terminar'")->execute([$now, $proj]);
        }

        if ($saveReport) {
            $summary = "Archivos: {$filesIndexed} | Críticos: {$counts['critical']} | Altos: {$counts['high']} | Medios: {$counts['medium']} | Bajos: {$counts['low']} | Tareas: {$tasksCreated}";
            $reportHtml = self::buildReportHtml($proj, $agentName, $score, $filesIndexed, $counts, $findings, $now);
            $db->prepare("INSERT INTO audit_reports (project_name, agent_name, title, summary, score, critical_count, high_count, medium_count, low_count, report_body, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
               ->execute([$proj, $agentName, "Informe {$proj} ({$now})", $summary, $score, $counts['critical'], $counts['high'], $counts['medium'], $counts['low'], $reportHtml, $now]);
        }

        return ['project' => $proj, 'files_indexed' => $filesIndexed, 'findings' => $findings, 'counts' => $counts, 'tasks_created' => $tasksCreated, 'score' => $score];
    }

    private static function buildReportHtml(string $proj, string $agent, int $score, int $files, array $c, array $findings, string $now): string {
        $h = '<div><h4>' . Security::e($proj) . ' — ' . Security::e($agent) . ' (' . $now . ')</h4>';
        $h .= '<p><strong>Salud:</strong> ' . $score . '/100 | <strong>Archivos:</strong> ' . $files . ' | <strong>Críticos:</strong> ' . $c['critical'] . ' | <strong>Altos:</strong> ' . $c['high'] . ' | <strong>Medios:</strong> ' . $c['medium'] . ' | <strong>Bajos:</strong> ' . $c['low'] . '</p>';
        if (empty($findings)) return $h . '<p style="color:#10b981;">Sin problemas detectados en el análisis estático.</p></div>';
        $byRule = [];
        foreach ($findings as $f) {
            $rk = $f['rule_id'];
            if (!isset($byRule[$rk])) {
                $byRule[$rk] = ['severity'=>$f['severity'],'urgency'=>$f['urgency'],'title'=>preg_replace('/\s*\(\d+\s+ocurrencias\)$/','',$f['title']),'description'=>$f['description'],'locs'=>[]];
            }
            $snip = Security::maskSecrets((string)($f['code_snippet'] ?? ''));
            $byRule[$rk]['locs'][] = $f['file_path'] . ($snip !== '' ? ' (' . $snip . ')' : ':' . $f['line_number']);
        }
        $h .= '<table style="width:100%; border-collapse:collapse; font-size:12px; margin-top:8px;"><tr><th style="border:1px solid #334155; padding:6px;">Criticidad</th><th style="border:1px solid #334155; padding:6px;">Urgencia</th><th style="border:1px solid #334155; padding:6px;">Problema y Solución</th><th style="border:1px solid #334155; padding:6px;">Archivos afectados</th></tr>';
        foreach ($byRule as $g) {
            $locsHtml = implode('<br>', array_map([Security::class, 'e'], $g['locs']));
            $h .= '<tr><td style="border:1px solid #334155; padding:6px;">' . Security::e(strtoupper($g['severity'])) . '</td><td style="border:1px solid #334155; padding:6px;">' . Security::e(strtoupper($g['urgency'])) . '</td><td style="border:1px solid #334155; padding:6px;"><strong>' . Security::e($g['title']) . '</strong><br>' . Security::e($g['description']) . '</td><td style="border:1px solid #334155; padding:6px;">' . $locsHtml . '</td></tr>';
        }
        return $h . '</table></div>';
    }
}

<?php
declare(strict_types=1);

final class Schema {
    public static function ensureDatabaseSchema(PDO $db): void {
        try {
            $db->exec("
                CREATE TABLE IF NOT EXISTS `users` (`id` INT AUTO_INCREMENT PRIMARY KEY, `email` VARCHAR(191) NOT NULL UNIQUE, `password` VARCHAR(255) NOT NULL, `role` ENUM('admin','manager','developer','auditor','user') NOT NULL DEFAULT 'developer', `reset_token` VARCHAR(100) DEFAULT NULL, `reset_expires` DATETIME DEFAULT NULL, `created_at` DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `user_settings` (`user_id` INT PRIMARY KEY, `theme` VARCHAR(20) DEFAULT 'dark-blue', `lang` VARCHAR(16) NOT NULL DEFAULT 'es', `selected_model` VARCHAR(100) DEFAULT 'auto', `active_models_priority` LONGTEXT DEFAULT NULL, `ai_personal_config` LONGTEXT DEFAULT NULL, `updated_at` DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `ai_models` (`id` INT AUTO_INCREMENT PRIMARY KEY, `provider` VARCHAR(50) NOT NULL, `model_id` VARCHAR(150) NOT NULL, `name` VARCHAR(150) NOT NULL, `type` VARCHAR(50) DEFAULT 'chat', `priority` INT DEFAULT 10, `is_active` TINYINT(1) DEFAULT 1, `updated_at` DATETIME NOT NULL, UNIQUE KEY `uk_prov_model` (`provider`, `model_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `ghost_files` (`id` INT AUTO_INCREMENT PRIMARY KEY, `user_id` INT NOT NULL, `project_name` VARCHAR(150) NOT NULL, `file_path` VARCHAR(255) NOT NULL, `content` LONGTEXT NOT NULL, `created_at` DATETIME NOT NULL, UNIQUE KEY `uk_ghost_user_proj_file` (`user_id`, `project_name`, `file_path`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `changelog` (`id` INT AUTO_INCREMENT PRIMARY KEY, `project_name` VARCHAR(150) NOT NULL, `file_path` VARCHAR(255) NOT NULL, `user_id` INT NOT NULL, `action_type` VARCHAR(50) NOT NULL DEFAULT 'UPDATE', `description` TEXT NOT NULL, `backup_path` VARCHAR(255) DEFAULT NULL, `created_at` DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `file_meta` (`id` INT AUTO_INCREMENT PRIMARY KEY, `user_id` INT NOT NULL, `project_name` VARCHAR(150) NOT NULL, `file_path` VARCHAR(255) NOT NULL, `description` TEXT, `updated_at` DATETIME NOT NULL, UNIQUE KEY `uk_meta_u_p_f` (`user_id`, `project_name`, `file_path`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `ai_agents` (`id` INT AUTO_INCREMENT PRIMARY KEY, `user_id` INT NOT NULL, `name` VARCHAR(150) NOT NULL, `description` TEXT, `target_type` ENUM('file', 'project') DEFAULT 'project', `model_id` VARCHAR(150) DEFAULT 'auto', `steps` LONGTEXT NOT NULL, `created_at` DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `chat_history` (`id` INT AUTO_INCREMENT PRIMARY KEY, `user_id` INT NOT NULL, `project_context` VARCHAR(150) DEFAULT NULL, `file_context` VARCHAR(255) DEFAULT NULL, `sender` ENUM('user', 'assistant') NOT NULL, `message` MEDIUMTEXT NOT NULL, `created_at` DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `project_meta` (`id` INT AUTO_INCREMENT PRIMARY KEY, `project_name` VARCHAR(150) NOT NULL UNIQUE, `purpose` TEXT NULL, `status` ENUM('sin_terminar', 'con_errores', 'avanzado', 'testeando', 'terminado') NOT NULL DEFAULT 'sin_terminar', `error_history` LONGTEXT NULL, `pending_tasks` LONGTEXT NULL, `unused_files` LONGTEXT NULL, `used_files` LONGTEXT NULL, `updated_at` DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `ai_skills` (`id` INT AUTO_INCREMENT PRIMARY KEY, `user_id` INT NOT NULL, `name` VARCHAR(150) NOT NULL, `description` TEXT NULL, `instructions` LONGTEXT NOT NULL, `reference_files` LONGTEXT NULL, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `login_attempts` (`ip` VARCHAR(45) PRIMARY KEY, `attempts` INT DEFAULT 1, `last_attempt` DATETIME NOT NULL, `blocked_until` DATETIME DEFAULT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `audit_findings` (`id` INT AUTO_INCREMENT PRIMARY KEY, `project_name` VARCHAR(120) NOT NULL, `finding_hash` CHAR(40) NOT NULL UNIQUE, `rule_id` VARCHAR(80) NOT NULL, `severity` ENUM('critical','high','medium','low') NOT NULL DEFAULT 'medium', `urgency` ENUM('inmediata','alta','media','baja') NOT NULL DEFAULT 'media', `finding_type` ENUM('error','vulnerabilidad','mejora','calidad') NOT NULL DEFAULT 'vulnerabilidad', `category` VARCHAR(60) NOT NULL DEFAULT 'security', `file_path` VARCHAR(255) NOT NULL, `line_number` INT NOT NULL DEFAULT 0, `code_snippet` TEXT NULL, `title` VARCHAR(255) NOT NULL, `description` TEXT NULL, `status` ENUM('open','fixed','ignored') NOT NULL DEFAULT 'open', `source` ENUM('static','manual','ai') NOT NULL DEFAULT 'static', `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, INDEX `idx_audit_proj` (`project_name`, `status`, `severity`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `project_tasks` (`id` INT AUTO_INCREMENT PRIMARY KEY, `project_name` VARCHAR(120) NOT NULL, `title` VARCHAR(200) NOT NULL, `description` TEXT NULL, `task_type` ENUM('fix','improve','feature') NOT NULL DEFAULT 'improve', `priority` ENUM('high','medium','low') NOT NULL DEFAULT 'medium', `status` ENUM('pending','in_progress','done') NOT NULL DEFAULT 'pending', `agent_id` INT DEFAULT NULL, `finding_id` INT DEFAULT NULL, `due_date` DATETIME DEFAULT NULL, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, INDEX `idx_tasks_proj` (`project_name`, `status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `project_files` (`id` INT AUTO_INCREMENT PRIMARY KEY, `project_name` VARCHAR(120) NOT NULL, `path_hash` CHAR(40) NOT NULL UNIQUE, `file_path` VARCHAR(255) NOT NULL, `extension` VARCHAR(20) NOT NULL DEFAULT '', `size_bytes` INT NOT NULL DEFAULT 0, `line_count` INT NOT NULL DEFAULT 0, `file_hash` VARCHAR(64) NOT NULL DEFAULT '', `syntax_ok` TINYINT(1) NOT NULL DEFAULT 1, `issues_count` INT NOT NULL DEFAULT 0, `last_scanned_at` DATETIME NOT NULL, INDEX `idx_pf_proj` (`project_name`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `audit_reports` (`id` INT AUTO_INCREMENT PRIMARY KEY, `project_name` VARCHAR(120) NOT NULL, `agent_name` VARCHAR(120) NOT NULL, `title` VARCHAR(200) NOT NULL, `summary` TEXT NULL, `score` INT NOT NULL DEFAULT 100, `critical_count` INT NOT NULL DEFAULT 0, `high_count` INT NOT NULL DEFAULT 0, `medium_count` INT NOT NULL DEFAULT 0, `low_count` INT NOT NULL DEFAULT 0, `report_body` LONGTEXT NOT NULL, `created_at` DATETIME NOT NULL, INDEX `idx_rep_proj` (`project_name`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `user_project_access` (`id` INT AUTO_INCREMENT PRIMARY KEY, `user_id` INT NOT NULL, `project_name` VARCHAR(120) NOT NULL, `can_edit_code` TINYINT(1) NOT NULL DEFAULT 1, `can_run_audit` TINYINT(1) NOT NULL DEFAULT 1, `can_use_ide` TINYINT(1) NOT NULL DEFAULT 1, `can_use_ai` TINYINT(1) NOT NULL DEFAULT 1, `allowed_agent_ids` VARCHAR(255) NOT NULL DEFAULT '*', `created_at` DATETIME NOT NULL, UNIQUE KEY `uk_user_proj` (`user_id`, `project_name`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `registered_projects` (`id` INT AUTO_INCREMENT PRIMARY KEY, `project_name` VARCHAR(120) NOT NULL UNIQUE, `folder_path` VARCHAR(500) NOT NULL, `read_only` TINYINT(1) NOT NULL DEFAULT 0, `created_at` DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                CREATE TABLE IF NOT EXISTS `api_tokens` (`id` INT AUTO_INCREMENT PRIMARY KEY, `user_id` INT NOT NULL, `name` VARCHAR(120) NOT NULL, `token_hash` CHAR(64) NOT NULL UNIQUE, `token_prefix` VARCHAR(16) NOT NULL, `last_used_at` DATETIME DEFAULT NULL, `created_at` DATETIME NOT NULL, INDEX `idx_tok_user` (`user_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            $colRole = $db->query("SHOW COLUMNS FROM `users` LIKE 'role'")->fetch(PDO::FETCH_ASSOC);
            if ($colRole && !str_contains((string)$colRole['Type'], 'developer')) {
                $db->exec("ALTER TABLE `users` MODIFY COLUMN `role` ENUM('admin','manager','developer','auditor','user') NOT NULL DEFAULT 'developer'");
            }
            if (!$db->query("SHOW COLUMNS FROM `user_settings` LIKE 'lang'")->fetch()) {
                $db->exec("ALTER TABLE `user_settings` ADD COLUMN `lang` VARCHAR(16) NOT NULL DEFAULT 'es' AFTER `theme`");
            }
            if (!$db->query("SHOW COLUMNS FROM `user_project_access` LIKE 'can_use_ide'")->fetch()) {
                $db->exec("ALTER TABLE `user_project_access` ADD COLUMN `can_use_ide` TINYINT(1) NOT NULL DEFAULT 1 AFTER `can_run_audit`, ADD COLUMN `can_use_ai` TINYINT(1) NOT NULL DEFAULT 1 AFTER `can_use_ide`");
            }
            if (!$db->query("SHOW COLUMNS FROM `audit_findings` LIKE 'urgency'")->fetch()) {
                $db->exec("ALTER TABLE `audit_findings` ADD COLUMN `urgency` ENUM('inmediata','alta','media','baja') NOT NULL DEFAULT 'media' AFTER `severity`");
            }
            if (!$db->query("SHOW COLUMNS FROM `audit_findings` LIKE 'finding_type'")->fetch()) {
                $db->exec("ALTER TABLE `audit_findings` ADD COLUMN `finding_type` ENUM('error','vulnerabilidad','mejora','calidad') NOT NULL DEFAULT 'vulnerabilidad' AFTER `urgency`");
            }

            if ((int)$db->query("SELECT COUNT(*) FROM ai_agents")->fetchColumn() === 0) {
                $db->exec("
                    INSERT INTO `ai_agents` (`user_id`, `name`, `description`, `target_type`, `model_id`, `steps`, `created_at`) VALUES
                    (1, 'Inspector de Errores y Sintaxis', 'Localiza errores fatales PHP/JS, fallos lógicos y clasifica por urgencia inmediata.', 'project', 'auto', '[{\"title\":\"1. Inspección de errores\",\"prompt\":\"Examina el código buscando errores de sintaxis, variables indefinidas, excepciones no controladas y bugs lógicos.\"},{\"title\":\"2. Plan de corrección\",\"prompt\":\"Genera parches <<<PATCH>>> y lista de correcciones urgentes.\"}]', NOW()),
                    (1, 'Auditor de Seguridad OWASP', 'Detecta SQLi, XSS, CSRF, LFI, RCE y archivos sensibles expuestos generando informe y tareas.', 'project', 'auto', '[{\"title\":\"1. Auditoría OWASP\",\"prompt\":\"Audita vulnerabilidades de seguridad críticas y altas en los archivos del proyecto.\"},{\"title\":\"2. Remediación\",\"prompt\":\"Propón parches seguros <<<PATCH>>> para cerrar cada vulnerabilidad.\"}]', NOW()),
                    (1, 'Planificador de Mejoras y Arquitectura', 'Evalúa deuda técnica, rendimiento y archivos obsoletos generando tareas priorizadas.', 'project', 'auto', '[{\"title\":\"1. Diagnóstico técnico\",\"prompt\":\"Detecta cuellos de botella, código duplicado y mejoras prioritarias.\"}]', NOW());
                ");
            }
            if ((int)$db->query("SELECT COUNT(*) FROM ai_skills")->fetchColumn() === 0) {
                $db->exec("
                    INSERT INTO `ai_skills` (`user_id`, `name`, `description`, `instructions`, `reference_files`, `created_at`, `updated_at`) VALUES
                    (1, 'Estándar PHP Seguro Corporativo', 'Reglas obligatorias para todo código PHP empresarial.', '1. Usar PDO con sentencias preparadas.\n2. Escapar toda salida HTML con htmlspecialchars(..., ENT_QUOTES, UTF-8).\n3. Validar tokens CSRF en formularios POST.\n4. No dejar display_errors ni credenciales expuestas.', 'OWASP Top 10 PHP', NOW(), NOW());
                ");
            }
        } catch (Throwable $e) {}
    }

    public static function scanProjectsFast(PDO $db, ?int $userId = null, string $role = 'admin'): array {
        $projects = [];
        $accessMap = null;
        if ($role !== 'admin' && $userId !== null) {
            $stAcc = $db->prepare("SELECT project_name, can_edit_code, can_run_audit, can_use_ide, can_use_ai FROM user_project_access WHERE user_id = ?");
            $stAcc->execute([$userId]);
            $accessMap = [];
            foreach ($stAcc->fetchAll(PDO::FETCH_ASSOC) as $ar) {
                $accessMap[$ar['project_name']] = $ar;
            }
        }

        $riskCounts = []; $taskCounts = []; $fileCounts = []; $lastScores = []; $metaRows = []; $regRows = [];
        try {
            $regRows = $db->query("SELECT project_name, folder_path, read_only FROM registered_projects ORDER BY project_name ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($db->query("SELECT project_name, COUNT(*) as c FROM audit_findings WHERE status='open' AND (severity IN ('critical','high') OR urgency IN ('inmediata','alta')) GROUP BY project_name")->fetchAll(PDO::FETCH_ASSOC) as $r) $riskCounts[$r['project_name']] = (int)$r['c'];
            foreach ($db->query("SELECT project_name, COUNT(*) as c FROM project_tasks WHERE status!='done' GROUP BY project_name")->fetchAll(PDO::FETCH_ASSOC) as $r) $taskCounts[$r['project_name']] = (int)$r['c'];
            foreach ($db->query("SELECT project_name, COUNT(*) as c FROM project_files GROUP BY project_name")->fetchAll(PDO::FETCH_ASSOC) as $r) $fileCounts[$r['project_name']] = (int)$r['c'];
            foreach ($db->query("SELECT project_name, score FROM audit_reports WHERE id IN (SELECT MAX(id) FROM audit_reports GROUP BY project_name)")->fetchAll(PDO::FETCH_ASSOC) as $r) $lastScores[$r['project_name']] = (int)$r['score'];
            foreach ($db->query("SELECT project_name, status, purpose FROM project_meta")->fetchAll(PDO::FETCH_ASSOC) as $r) $metaRows[$r['project_name']] = $r;
        } catch (Throwable $e) {}

        $rootNorm = rtrim(str_replace('\\', '/', realpath(PROJECTS_ROOT) ?: PROJECTS_ROOT), '/');
        foreach ($regRows as $rr) {
            $item = (string)$rr['project_name'];
            $full = (string)$rr['folder_path'];
            if (!is_dir($full)) continue;
            if ($accessMap !== null && !isset($accessMap[$item])) continue;

            $mainFile = null;
            foreach (['index.php', 'index.html', 'index.htm'] as $f) {
                if (is_file(rtrim($full, '/\\') . DIRECTORY_SEPARATOR . $f)) {
                    $mainFile = $f;
                    break;
                }
            }
            $mtime = $mainFile ? (int)@filemtime(rtrim($full, '/\\') . DIRECTORY_SEPARATOR . $mainFile) : (int)@filemtime($full);

            $fullNorm = rtrim(str_replace('\\', '/', realpath($full) ?: $full), '/');
            $webUrl = '';
            if (str_starts_with($fullNorm, $rootNorm . '/')) {
                $relWeb = ltrim(substr($fullNorm, strlen($rootNorm)), '/');
                $webUrl = '/' . implode('/', array_map('rawurlencode', explode('/', $relWeb))) . '/';
            }

            $uAcc = $accessMap[$item] ?? ['can_edit_code' => 1, 'can_run_audit' => 1, 'can_use_ide' => 1, 'can_use_ai' => 1];
            $canEdit = ($role === 'admin') ? empty($rr['read_only']) : (empty($rr['read_only']) && $role !== 'auditor' && !empty($uAcc['can_edit_code']));

            $projects[$item] = [
                'name'        => $item,
                'label'       => $item,
                'folder_path' => $fullNorm,
                'read_only'   => !empty($rr['read_only']),
                'can_edit'    => $canEdit,
                'can_audit'   => ($role === 'admin') || !empty($uAcc['can_run_audit']),
                'can_ide'     => ($role === 'admin') || !empty($uAcc['can_use_ide']),
                'can_ai'      => ($role === 'admin') || !empty($uAcc['can_use_ai']),
                'web_url'     => $webUrl,
                'main_file'   => $mainFile,
                'mtime'       => $mtime,
                'date'        => date('Y-m-d H:i', $mtime),
                'files_count' => $fileCounts[$item] ?? 0,
                'risks'       => $riskCounts[$item] ?? 0,
                'tasks'       => $taskCounts[$item] ?? 0,
                'score'       => $lastScores[$item] ?? null,
                'meta_status' => $metaRows[$item]['status'] ?? 'sin_terminar',
                'purpose'     => $metaRows[$item]['purpose'] ?? '',
                'is_duplicate'=> false,
            ];
        }

        uksort($projects, 'strnatcasecmp');
        return $projects;
    }

    public static function listProjectFilesShallow(PDO $db, string $proj, int $userId, int $maxFiles = 2000): array {
        $info = Security::getRegisteredProject($proj);
        if (!$info) return [];
        $base = $info['path'];
        $files = [];

        try {
            $iterator = EnterpriseAutoExplorer::collectProjectFilesIterator($proj);
            foreach ($iterator as $item) {
                if (count($files) >= $maxFiles) break;
                if (!$item->isFile() || !$item->isReadable()) continue;
                $rel = ltrim(str_replace([$base, '\\'], ['', '/'], $item->getPathname()), '/');
                if (in_array(strtolower($item->getFilename()), ['config.php', '.env', '.env.local', '.env.production', '.htaccess', '.htpasswd', 'ai_catalog.json'], true)) continue;
                $files[] = [
                    'path'     => $rel,
                    'is_ghost' => false,
                    'size_kb'  => round($item->getSize() / 1024, 1),
                    'date'     => date('Y-m-d H:i', $item->getMTime())
                ];
            }
        } catch (Throwable $e) {}

        try {
            $stmt = $db->prepare("SELECT file_path, LENGTH(content) as len, created_at FROM ghost_files WHERE user_id = ? AND project_name = ?");
            $stmt->execute([$userId, $proj]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $g) {
                $files[] = [
                    'path'     => $g['file_path'],
                    'is_ghost' => true,
                    'size_kb'  => round(((int)$g['len']) / 1024, 1),
                    'date'     => date('Y-m-d H:i', strtotime($g['created_at']))
                ];
            }
        } catch (Throwable $e) {}

        usort($files, fn($a, $b) => strcasecmp($a['path'], $b['path']));
        return $files;
    }

    public static function listProjectDirsShallow(string $proj, int $maxDirs = 500): array {
        $info = Security::getRegisteredProject($proj);
        if (!$info) return [];
        $base = $info['path'];
        $dirs = [];
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveCallbackFilterIterator(
                    new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
                    function ($f) {
                        if (!$f->isDir() || !$f->isReadable()) return false;
                        return !in_array($f->getFilename(), ['.git', '.svn', 'node_modules', 'vendor', '_backups'], true);
                    }
                ),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($it as $item) {
                if (count($dirs) >= $maxDirs) break;
                if (!$item->isDir()) continue;
                $rel = ltrim(str_replace([$base, '\\'], ['', '/'], $item->getPathname()), '/');
                if ($rel !== '') $dirs[] = $rel;
            }
        } catch (Throwable $e) {}
        sort($dirs, SORT_NATURAL | SORT_FLAG_CASE);
        return $dirs;
    }

    public static function getProjectTabCounts(PDO $db, string $proj, int $userId): array {
        $counts = ['findings' => 0, 'tasks' => 0, 'reports' => 0, 'files' => 0, 'changelog' => 0, 'chats' => 0];
        if (!Security::isValidProjectName($proj)) return $counts;
        try {
            $s1 = $db->prepare("SELECT COUNT(*) FROM audit_findings WHERE project_name = ? AND status = 'open'"); $s1->execute([$proj]); $counts['findings'] = (int)$s1->fetchColumn();
            $s2 = $db->prepare("SELECT COUNT(*) FROM project_tasks WHERE project_name = ? AND status != 'done'"); $s2->execute([$proj]); $counts['tasks'] = (int)$s2->fetchColumn();
            $s3 = $db->prepare("SELECT COUNT(*) FROM audit_reports WHERE project_name = ?"); $s3->execute([$proj]); $counts['reports'] = (int)$s3->fetchColumn();
            $s4 = $db->prepare("SELECT COUNT(*) FROM project_files WHERE project_name = ?"); $s4->execute([$proj]);
            $dbFiles = (int)$s4->fetchColumn();
            $counts['files'] = $dbFiles > 0 ? $dbFiles : count(self::listProjectFilesShallow($db, $proj, $userId, 2000));
            $s5 = $db->prepare("SELECT COUNT(*) FROM changelog WHERE project_name = ?"); $s5->execute([$proj]); $counts['changelog'] = (int)$s5->fetchColumn();
            $s6 = $db->prepare("SELECT COUNT(*) FROM chat_history WHERE user_id = ? AND project_context = ?"); $s6->execute([$userId, $proj]); $counts['chats'] = (int)$s6->fetchColumn();
        } catch (Throwable $e) {}
        return $counts;
    }
}

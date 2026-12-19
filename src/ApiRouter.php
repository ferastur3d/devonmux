<?php
declare(strict_types=1);

final class ApiRouter {
    public static function handle(PDO $conex, AIConfigManager $aiManager, Lang $L): never {
        $action = (string)($_GET['action'] ?? '');
        if ($action === 'ai_bridge') {
            $tokenUser = Security::authenticateApiToken($conex);
            if ($tokenUser !== null) {
                self::handleAiBridge($conex, $tokenUser);
            }
            Security::requireAuth();
            if ($_SERVER['REQUEST_METHOD'] === 'POST') Security::requireCsrf();
            self::handleAiBridge($conex, $_SESSION['user']);
        }
        Security::requireAuth();
        $uid  = (int)$_SESSION['user']['id'];
        $role = (string)$_SESSION['user']['role'];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Security::requireCsrf();
        }

        if ($action === 'serve_file') {
            $proj = (string)($_GET['project'] ?? '');
            Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
            $resolved = Security::resolveSafeFile($proj, (string)($_GET['file'] ?? ''), true);
            if (!$resolved) { http_response_code(404); exit; }
            $ext = strtolower(pathinfo($resolved['full'], PATHINFO_EXTENSION));
            $mimes = ['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','gif'=>'image/gif','webp'=>'image/webp','ico'=>'image/x-icon','svg'=>'image/svg+xml','pdf'=>'application/pdf'];
            while (ob_get_level() > 0) @ob_end_clean();
            header('X-Content-Type-Options: nosniff');
            if ($ext === 'svg') {
                header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
            }
            header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
            header('Content-Length: ' . filesize($resolved['full']));
            readfile($resolved['full']);
            exit;
        }

        if ($action === 'preview_ghost') {
            $proj = (string)($_GET['project'] ?? '');
            $file = (string)($_GET['file'] ?? '');
            if (!Security::isValidProjectName($proj)) { http_response_code(404); exit; }
            Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
            $st = $conex->prepare("SELECT content FROM ghost_files WHERE user_id = ? AND project_name = ? AND file_path = ?");
            $st->execute([$uid, $proj, $file]);
            $content = $st->fetchColumn();
            if ($content === false) { http_response_code(404); die('Ghost file not found'); }
            header('X-Content-Type-Options: nosniff');
            header('Content-Type: text/plain; charset=utf-8');
            echo $content;
            exit;
        }

        if ($action === 'export_report') {
            $proj = (string)($_GET['project'] ?? '');
            if (!Security::isValidProjectName($proj)) { http_response_code(404); die('Invalid project'); }
            Security::requireProjectAccess($conex, $proj, $uid, $role, 'read');
            $sMeta = $conex->prepare("SELECT * FROM project_meta WHERE project_name = ?");
            $sMeta->execute([$proj]);
            $meta = $sMeta->fetch(PDO::FETCH_ASSOC) ?: ['purpose' => '', 'status' => 'sin_terminar'];
            $sFind = $conex->prepare("SELECT * FROM audit_findings WHERE project_name = ? ORDER BY FIELD(urgency,'inmediata','alta','media','baja'), FIELD(severity,'critical','high','medium','low'), id DESC");
            $sFind->execute([$proj]);
            $findings = $sFind->fetchAll(PDO::FETCH_ASSOC);
            $sTask = $conex->prepare("SELECT * FROM project_tasks WHERE project_name = ? ORDER BY status ASC, id DESC");
            $sTask->execute([$proj]);
            $tasks = $sTask->fetchAll(PDO::FETCH_ASSOC);

            $groupedRep = [];
            foreach ($findings as $f) {
                $rk = $f['rule_id'] . '|' . $f['status'];
                if (!isset($groupedRep[$rk])) {
                    $groupedRep[$rk] = $f;
                    $groupedRep[$rk]['base_title'] = preg_replace('/\s*\(\d+\s+ocurrencias\)$/', '', $f['title']);
                    $groupedRep[$rk]['locs'] = [];
                }
                $snip = Security::maskSecrets((string)($f['code_snippet'] ?? ''));
                $loc = $f['file_path'] . ($snip !== '' && str_starts_with($snip, 'Líneas:') ? ' — ' . explode(' | ', $snip)[0] : ':' . $f['line_number']);
                $groupedRep[$rk]['locs'][] = $loc;
            }

            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="' . Security::e($L->code) . '"><head><meta charset="utf-8"><title>' . Security::e($proj) . ' - Report</title>';
            echo '<style>body{font-family:system-ui,sans-serif;max-width:1020px;margin:24px auto;padding:0 16px;color:#0f172a}.bar{display:flex;justify-content:space-between;align-items:center;border-bottom:2px solid #0284c7;padding-bottom:12px;margin-bottom:20px}table{width:100%;border-collapse:collapse;margin:14px 0 28px}th,td{border:1px solid #cbd5e1;padding:8px 10px;font-size:13px;text-align:left;vertical-align:top}th{background:#f1f5f9}.sev{padding:2px 8px;border-radius:99px;font-weight:700;font-size:11px;color:#fff}.critical,.inmediata{background:#dc2626}.high,.alta{background:#ea580c}.medium,.media{background:#ca8a04}.low,.baja{background:#0284c7}@media print{.no-print{display:none}}</style></head><body>';
            echo '<div class="bar"><div><h1>' . Security::e(__('app.title')) . ' — ' . Security::e($proj) . '</h1><small>' . date('Y-m-d H:i') . ' | ' . Security::e($meta['status']) . '</small></div><button class="no-print" onclick="window.print()" style="padding:8px 14px;background:#0284c7;color:#fff;border:0;border-radius:6px;cursor:pointer;font-weight:700">' . Security::e(__('audit.export_btn')) . '</button></div>';
            echo '<p><strong>' . Security::e(__('ficha.purpose_label')) . ':</strong> ' . Security::e($meta['purpose'] ?: '-') . '</p>';
            echo '<h2>' . Security::e(__('tab.findings')) . ' (' . count($groupedRep) . ')</h2><table><tr><th>' . Security::e(__('col.severity')) . '</th><th>' . Security::e(__('col.urgency')) . '</th><th>' . Security::e(__('col.title')) . '</th><th>' . Security::e(__('col.file')) . '</th><th>' . Security::e(__('col.status')) . '</th></tr>';
            foreach ($groupedRep as $g) {
                $locsHtml = implode('<br>', array_map([Security::class, 'e'], $g['locs']));
                echo '<tr><td><span class="sev ' . Security::e($g['severity']) . '">' . Security::e(strtoupper($g['severity'])) . '</span></td><td><span class="sev ' . Security::e($g['urgency']) . '">' . Security::e(strtoupper($g['urgency'])) . '</span></td><td><strong>' . Security::e($g['base_title']) . '</strong><br><small>' . Security::e(Security::maskSecrets((string)$g['description'])) . '</small></td><td>' . $locsHtml . '</td><td>' . Security::e($g['status']) . '</td></tr>';
            }
            echo '</table><h2>' . Security::e(__('tab.tasks')) . ' (' . count($tasks) . ')</h2><table><tr><th>' . Security::e(__('col.title')) . '</th><th>' . Security::e(__('col.priority')) . '</th><th>' . Security::e(__('col.status')) . '</th></tr>';
            foreach ($tasks as $t) echo '<tr><td><strong>' . Security::e(Security::maskSecrets((string)$t['title'])) . '</strong><br><small>' . Security::e(Security::maskSecrets((string)$t['description'])) . '</small></td><td>' . Security::e($t['priority']) . '</td><td>' . Security::e($t['status']) . '</td></tr>';
            echo '</table></body></html>';
            exit;
        }

        switch ($action) {
            case 'get_dashboard':
                $projs = Schema::scanProjectsFast($conex, $uid, $role);
                $openRisks = 0; $pendTasks = 0; $totFiles = 0;
                foreach ($projs as $p) { $openRisks += $p['risks']; $pendTasks += $p['tasks']; $totFiles += $p['files_count']; }
                $actModels = (int)$conex->query("SELECT COUNT(*) FROM ai_models WHERE is_active=1")->fetchColumn();
                jsonOk(['kpis' => ['apps' => count($projs), 'files' => $totFiles, 'risks' => $openRisks, 'tasks' => $pendTasks, 'models' => $actModels], 'projects' => array_values($projs)]);

            case 'browse_server_dirs':
                Security::requireAdmin();
                $reqPath = dmxUnmaskPublicPath(trim((string)($_GET['path'] ?? '')));
                $drives = [];
                if (PHP_OS_FAMILY === 'Windows') {
                    foreach (range('C', 'Z') as $d) {
                        if (@is_dir($d . ':/')) $drives[] = $d . ':/';
                    }
                    if ($reqPath === '') $reqPath = 'C:/';
                } else {
                    $drives = ['/'];
                    if ($reqPath === '') $reqPath = '/';
                }
                $reqPath = str_replace('\\', '/', $reqPath);
                $real = realpath($reqPath);
                if ($real === false || !is_dir($real)) $real = realpath(PROJECTS_ROOT) ?: ADMIN_PATH;
                $curNorm = str_replace('\\', '/', $real);
                if (strlen($curNorm) > 3) $curNorm = rtrim($curNorm, '/');

                $parent = dirname($curNorm);
                $parentNorm = str_replace('\\', '/', $parent);
                if ($parentNorm === $curNorm) $parentNorm = '';

                $dirs = [];
                foreach (@scandir($real) ?: [] as $it) {
                    if ($it === '.' || $it === '..' || str_starts_with($it, '$')) continue;
                    $full = rtrim($curNorm, '/') . '/' . $it;
                    if (!@is_dir($full) || !@is_readable($full)) continue;
                    $subCount = 0;
                    foreach (@scandir($full) ?: [] as $sub) {
                        if ($sub !== '.' && $sub !== '..' && @is_dir($full . '/' . $sub)) $subCount++;
                    }
                    $dirs[] = ['name' => $it, 'path' => $full, 'sub_count' => $subCount];
                }
                usort($dirs, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
                jsonOk(['current' => $curNorm, 'parent' => $parentNorm, 'drives' => $drives, 'dirs' => $dirs]);

            case 'register_folder':
                Security::requireAdmin();
                $folderPath = str_replace('\\', '/', dmxUnmaskPublicPath(trim((string)($_POST['folder_path'] ?? ''))));
                $real = realpath($folderPath);
                if ($real === false || !is_dir($real)) {
                    jsonFail('Carpeta inválida o inaccesible.');
                }
                $realNorm = rtrim(str_replace('\\', '/', $real), '/');
                $readOnly  = ((int)($_POST['read_only'] ?? 0) === 1 || ($_POST['read_only'] ?? '') === 'true') ? 1 : 0;
                $splitSubs = ((int)($_POST['split_subfolders'] ?? 0) === 1 || ($_POST['split_subfolders'] ?? '') === 'true');
                $customName = trim((string)($_POST['custom_name'] ?? ''));

                $toRegister = [];
                if ($splitSubs) {
                    foreach (@scandir($real) ?: [] as $it) {
                        if ($it === '.' || $it === '..' || str_starts_with($it, '.')) continue;
                        $sub = $realNorm . '/' . $it;
                        if (@is_dir($sub)) {
                            $toRegister[] = ['base_name' => $it, 'path' => $sub];
                        }
                    }
                    if (empty($toRegister)) jsonFail('La carpeta seleccionada no contiene subcarpetas válidas para separar.');
                } else {
                    $bName = $customName !== '' ? $customName : basename($realNorm);
                    if ($bName === '' || $bName === ':') $bName = 'proyecto_local';
                    $toRegister[] = ['base_name' => $bName, 'path' => $realNorm];
                }

                $added = [];
                $stChkPath = $conex->prepare("SELECT project_name FROM registered_projects WHERE folder_path = ? LIMIT 1");
                $stChkName = $conex->prepare("SELECT id FROM registered_projects WHERE project_name = ? LIMIT 1");
                $stIns = $conex->prepare("INSERT INTO registered_projects (project_name, folder_path, read_only, created_at) VALUES (?, ?, ?, NOW())");

                foreach ($toRegister as $item) {
                    $stChkPath->execute([$item['path']]);
                    if ($existing = $stChkPath->fetchColumn()) {
                        $conex->prepare("UPDATE registered_projects SET read_only = ? WHERE project_name = ?")->execute([$readOnly, $existing]);
                        $added[] = $existing;
                        continue;
                    }
                    $slug = preg_replace('/[^a-zA-Z0-9._-]/', '_', $item['base_name']) ?: 'proyecto';
                    $finalSlug = $slug;
                    $n = 2;
                    while (true) {
                        $stChkName->execute([$finalSlug]);
                        if (!$stChkName->fetchColumn()) break;
                        $finalSlug = $slug . '_' . $n++;
                    }
                    $stIns->execute([$finalSlug, $item['path'], $readOnly]);
                    $added[] = $finalSlug;
                }
                Security::getRegisteredProject('', true);
                jsonOk(['added' => $added, 'message' => count($added) . ' proyecto(s) registrado(s) correctamente.']);

            case 'toggle_project_readonly':
                Security::requireAdmin();
                $proj = (string)($_POST['project'] ?? '');
                $ro = !empty($_POST['read_only']) ? 1 : 0;
                $conex->prepare("UPDATE registered_projects SET read_only = ? WHERE project_name = ?")->execute([$ro, $proj]);
                jsonOk(['message' => __('msg.saved')]);

            case 'unregister_project':
                Security::requireAdmin();
                $proj = (string)($_POST['project'] ?? '');
                $conex->prepare("DELETE FROM registered_projects WHERE project_name = ?")->execute([$proj]);
                $conex->prepare("DELETE FROM project_files WHERE project_name = ?")->execute([$proj]);
                $conex->prepare("DELETE FROM user_project_access WHERE project_name = ?")->execute([$proj]);
                jsonOk(['message' => __('folder.unregistered')]);

            case 'index_project_files_only':
                $proj = (string)($_POST['project'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
                try { jsonOk(EnterpriseAutoExplorer::indexProjectFilesOnly($conex, $proj)); }
                catch (Throwable $e) { jsonFail($e->getMessage()); }

            case 'delete_folder':
                $proj = (string)($_POST['project'] ?? '');
                $folder = (string)($_POST['folder'] ?? '');
                $confirmStep = (int)($_POST['confirm_step'] ?? 1);
                $confirmName = trim((string)($_POST['confirm_name'] ?? ''));
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                Security::requireWritableProject($proj);
                $res = Security::resolveSafeDir($proj, $folder);
                if (!$res || !is_dir($res['full'])) jsonFail('Folder not found');
                $filesCount = 0; $dirsCount = 0;
                $itCount = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($res['full'], FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
                foreach ($itCount as $item) {
                    if ($item->isDir()) $dirsCount++; else $filesCount++;
                }
                if (($filesCount > 0 || $dirsCount > 0) && $confirmStep < 2) {
                    jsonOk(['needs_double_confirm' => true, 'folder' => $res['rel'], 'folder_name' => basename($res['rel']), 'files_count' => $filesCount, 'dirs_count' => $dirsCount]);
                }
                if (($filesCount > 0 || $dirsCount > 0) && $confirmName !== basename($res['rel']) && $confirmName !== $res['rel']) {
                    jsonFail(__('folder.del_name_mismatch'));
                }
                $backedUp = 0;
                if (!is_dir(BACKUPS_DIR)) @mkdir(BACKUPS_DIR, 0755, true);
                $itDel = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($res['full'], FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($itDel as $item) {
                    if ($item->isDir()) {
                        @rmdir($item->getPathname());
                    } else {
                        $relItem = ltrim(str_replace([$res['base'], '\\'], ['', '/'], $item->getPathname()), '/');
                        if ($backedUp < 200 && $item->getSize() <= 5_000_000) {
                            $bak = $proj . '_' . str_replace('/', '_', $relItem) . '_DELDIR_' . date('Ymd_His') . '.bak';
                            if (@copy($item->getPathname(), BACKUPS_DIR . '/' . $bak)) $backedUp++;
                        }
                        @unlink($item->getPathname());
                    }
                }
                if (!@rmdir($res['full'])) jsonFail('Could not delete folder');
                $prefixLike = str_replace(['%', '_'], ['\\%', '\\_'], str_replace(chr(92), chr(92) . chr(92), $res['rel'])) . '/%';
                $conex->prepare("DELETE FROM project_files WHERE project_name = ? AND (file_path = ? OR file_path LIKE ?)")->execute([$proj, $res['rel'], $prefixLike]);
                $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, created_at) VALUES (?, ?, ?, 'DELETE_DIR', ?, NOW())")->execute([$proj, $res['rel'], $uid, "Deleted folder ({$filesCount} files, {$dirsCount} subdirs, {$backedUp} backed up)"]);
                jsonOk(['message' => __('folder.deleted_ok', ['count' => $backedUp])]);

            case 'get_api_tokens':
                $st = $conex->prepare("SELECT id, name, token_prefix, last_used_at, created_at FROM api_tokens WHERE user_id = ? ORDER BY id DESC");
                $st->execute([$uid]);
                jsonOk(['tokens' => $st->fetchAll(PDO::FETCH_ASSOC)]);

            case 'create_api_token':
                $name = trim((string)($_POST['name'] ?? 'AI Agent')) ?: 'AI Agent';
                $plain = 'dmx_' . bin2hex(random_bytes(20));
                $hash = hash('sha256', $plain);
                $prefix = substr($plain, 0, 12) . '...';
                $conex->prepare("INSERT INTO api_tokens (user_id, name, token_hash, token_prefix, created_at) VALUES (?, ?, ?, ?, NOW())")->execute([$uid, mb_substr($name, 0, 110), $hash, $prefix]);
                jsonOk(['token' => $plain, 'prefix' => $prefix, 'message' => __('msg.saved')]);

            case 'delete_api_token':
                $tid = (int)($_POST['id'] ?? 0);
                $conex->prepare("DELETE FROM api_tokens WHERE id = ? AND user_id = ?")->execute([$tid, $uid]);
                jsonOk(['message' => __('msg.deleted')]);

            case 'autoexplore_reset':
                Security::requireAdmin();
                $validNames = array_keys(Schema::scanProjectsFast($conex));
                if (empty($validNames)) {
                    $conex->exec("TRUNCATE TABLE project_files");
                } else {
                    $placeholders = implode(',', array_fill(0, count($validNames), '?'));
                    $conex->prepare("DELETE FROM project_files WHERE project_name NOT IN ({$placeholders})")->execute($validNames);
                    $conex->prepare("DELETE FROM audit_findings WHERE project_name NOT IN ({$placeholders})")->execute($validNames);
                    $conex->prepare("DELETE FROM project_tasks WHERE project_name NOT IN ({$placeholders})")->execute($validNames);
                }
                jsonOk(['projects' => $validNames]);

            case 'autoexplore_project':
                $proj = (string)($_POST['project'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'audit');
                try { jsonOk(EnterpriseAutoExplorer::exploreAndAuditProject($conex, $proj, 'Auto-Explorador', true, true)); }
                catch (Throwable $e) { jsonFail($e->getMessage()); }

            case 'get_users_access':
                Security::requireAdmin();
                $users = $conex->query("SELECT id, email, role, created_at FROM users ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
                $accRows = $conex->query("SELECT * FROM user_project_access")->fetchAll(PDO::FETCH_ASSOC);
                $byUser = [];
                foreach ($accRows as $ar) $byUser[(int)$ar['user_id']][] = $ar;
                foreach ($users as &$u) $u['access'] = $byUser[(int)$u['id']] ?? [];
                $allProjs = array_keys(Schema::scanProjectsFast($conex));
                $allAgents = $conex->query("SELECT id, name FROM ai_agents ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
                jsonOk(['users' => $users, 'projects' => $allProjs, 'agents' => $allAgents]);

            case 'save_user_access':
                Security::requireAdmin();
                $editId = (int)($_POST['user_id'] ?? 0);
                $email  = trim((string)($_POST['email'] ?? ''));
                $pass   = (string)($_POST['password'] ?? '');
                $uRole  = in_array($_POST['role'] ?? '', ['admin','manager','developer','auditor'], true) ? $_POST['role'] : 'developer';
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) jsonFail('Invalid email');

                $stDup = $conex->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
                $stDup->execute([$email, $editId]);
                if ($stDup->fetchColumn()) jsonFail('Email already exists');

                if ($editId > 0) {
                    $conex->prepare("UPDATE users SET email = ?, role = ? WHERE id = ?")->execute([$email, $uRole, $editId]);
                    if ($pass !== '') {
                        if (strlen($pass) < 6) jsonFail('Password min 6 chars');
                        $conex->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($pass, PASSWORD_BCRYPT), $editId]);
                    }
                } else {
                    if (strlen($pass) < 6) jsonFail('Password min 6 chars');
                    $conex->prepare("INSERT INTO users (email, password, role, created_at) VALUES (?, ?, ?, NOW())")->execute([$email, password_hash($pass, PASSWORD_BCRYPT), $uRole]);
                    $editId = (int)$conex->lastInsertId();
                    $conex->prepare("INSERT IGNORE INTO user_settings (user_id, theme, selected_model, updated_at) VALUES (?, 'dark-blue', 'auto', NOW())")->execute([$editId]);
                }

                $conex->prepare("DELETE FROM user_project_access WHERE user_id = ?")->execute([$editId]);
                $perms = json_decode((string)($_POST['access_json'] ?? '[]'), true);
                if (is_array($perms) && $uRole !== 'admin') {
                    $stIns = $conex->prepare("INSERT INTO user_project_access (user_id, project_name, can_edit_code, can_run_audit, can_use_ide, can_use_ai, allowed_agent_ids, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                    foreach ($perms as $pm) {
                        $pn = (string)($pm['project_name'] ?? '');
                        if (!Security::isValidProjectName($pn)) continue;
                        $agIds = trim((string)($pm['allowed_agent_ids'] ?? '*')) ?: '*';
                        $stIns->execute([
                            $editId, $pn,
                            !empty($pm['can_edit_code']) ? 1 : 0,
                            !empty($pm['can_run_audit']) ? 1 : 0,
                            !empty($pm['can_use_ide']) ? 1 : 0,
                            !empty($pm['can_use_ai']) ? 1 : 0,
                            $agIds
                        ]);
                    }
                }
                jsonOk(['message' => __('msg.saved')]);

            case 'generate_root_portal':
                Security::requireAdmin();
                $rootBase = rtrim(str_replace('\\', '/', realpath(PROJECTS_ROOT) ?: PROJECTS_ROOT), '/');
                $target = $rootBase . '/index.php';
                if (Security::isAdminPath($target) || $rootBase === ADMIN_PATH_NORM) {
                    jsonFail('Target cannot be inside Connector folder');
                }
                $confirm = !empty($_POST['confirm_overwrite']);
                $existed = is_file($target);

                if ($existed && !$confirm) {
                    jsonOk(['needs_confirm' => true, 'target' => $target]);
                }

                $backupName = null;
                if ($existed) {
                    if (!is_dir(BACKUPS_DIR)) @mkdir(BACKUPS_DIR, 0755, true);
                    $backupName = 'root_index.php_' . date('Ymd_His') . '.bak';
                    if (!@copy($target, BACKUPS_DIR . '/' . $backupName)) {
                        jsonFail('Could not create backup of existing root index.php');
                    }
                }

                if (!str_starts_with(ADMIN_PATH_NORM, $rootBase . '/')) {
                    jsonFail('DevonMux folder must be inside WebRoot to generate root portal.');
                }
                $relConnector = ltrim(substr(ADMIN_PATH_NORM, strlen($rootBase)), '/');
                $portalCode = <<<'PHP'
<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Madrid');
$connectorRel = __CONNECTOR_REL__;
$connectorDir = __DIR__ . '/' . $connectorRel;
$configFile   = $connectorDir . '/config.php';
if (!is_file($configFile)) { die('Connector config.php not found.'); }
require_once $configFile;

if (session_status() === PHP_SESSION_NONE) {
    session_name('CONNECTORSESSID');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','httponly'=>true,'samesite'=>'Lax']);
    session_start();
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
$msg = '';

if (isset($_GET['logout'])) {
    $_SESSION = []; session_destroy(); header('Location: index.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['portal_login'])) {
    if (!hash_equals((string)$_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $msg = 'CSRF caducado, recarga la página.';
    } else {
        $chk = $conex->prepare("SELECT attempts, blocked_until, last_attempt FROM login_attempts WHERE ip = ?");
        $chk->execute([$ip]); $rec = $chk->fetch(PDO::FETCH_ASSOC);
        if ($rec && !empty($rec['blocked_until']) && time() < strtotime($rec['blocked_until'])) {
            $msg = 'IP bloqueada temporalmente por seguridad.';
        } else {
            $email = trim((string)($_POST['email'] ?? ''));
            $pass  = (string)($_POST['password'] ?? '');
            $st = $conex->prepare("SELECT * FROM users WHERE email = ? AND role IN ('admin','manager','developer','auditor') LIMIT 1");
            $st->execute([$email]); $u = $st->fetch(PDO::FETCH_ASSOC);
            if ($u && password_verify($pass, $u['password'])) {
                $conex->prepare("DELETE FROM login_attempts WHERE ip = ?")->execute([$ip]);
                session_regenerate_id(true);
                $_SESSION['user'] = ['id'=>(int)$u['id'],'email'=>$u['email'],'role'=>$u['role']];
                header('Location: index.php'); exit;
            }
            $att = ($rec && (time() - strtotime($rec['last_attempt'])) <= 1800) ? ((int)$rec['attempts'] + 1) : 1;
            $blk = $att >= 5 ? date('Y-m-d H:i:s', time() + 1800) : null;
            $conex->prepare("REPLACE INTO login_attempts (ip, attempts, last_attempt, blocked_until) VALUES (?, ?, NOW(), ?)")->execute([$ip, $att, $blk]);
            $msg = 'Credenciales incorrectas.';
        }
    }
}

$user = $_SESSION['user'] ?? null;
$apps = [];
$rootNorm = rtrim(str_replace('\\', '/', realpath(__DIR__) ?: __DIR__), '/');
if ($user) {
    $role = (string)$user['role'];
    if ($role === 'admin') {
        $rows = $conex->query("SELECT project_name, folder_path, read_only FROM registered_projects ORDER BY project_name ASC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $rp) {
            $rp['can_edit_code'] = empty($rp['read_only']) ? 1 : 0;
            $rp['can_run_audit'] = 1; $rp['can_use_ide'] = 1; $rp['can_use_ai'] = 1;
            $apps[] = $rp;
        }
    } else {
        $st = $conex->prepare("SELECT a.project_name, r.folder_path, r.read_only, a.can_edit_code, a.can_run_audit, a.can_use_ide, a.can_use_ai FROM user_project_access a INNER JOIN registered_projects r ON r.project_name = a.project_name WHERE a.user_id = ? ORDER BY a.project_name ASC");
        $st->execute([(int)$user['id']]);
        $apps = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Portal Corporativo Local</title>
<style>
body{margin:0;min-height:100vh;background:linear-gradient(135deg,#080d1a,#0c4a6e);color:#f1f5f9;font-family:system-ui,sans-serif;padding:24px}
.wrap{max-width:1040px;margin:0 auto}.card{background:#10182b;border:1px solid #233357;border-radius:16px;padding:24px;margin-bottom:18px;box-shadow:0 12px 32px rgba(0,0,0,.35)}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px}
input{width:100%;padding:10px;margin:6px 0 12px;background:#080d1a;border:1px solid #233357;color:#fff;border-radius:8px;box-sizing:border-box}
.btn{display:inline-block;padding:9px 14px;border-radius:8px;background:linear-gradient(135deg,#38bdf8,#3b82f6);color:#fff;text-decoration:none;font-weight:700;border:0;cursor:pointer;font-size:.85rem;margin-right:6px}
.btn.sec{background:#16223d;border:1px solid #233357}.btn.red{background:#b91c1c}
.pill{display:inline-block;padding:3px 9px;border-radius:999px;font-size:.75rem;font-weight:700;background:#1e3a8a;color:#93c5fd}
</style></head><body><div class="wrap">
<?php if (!$user): ?>
<div class="card" style="max-width:380px;margin:48px auto;">
    <h2 style="margin-top:0">Portal de Aplicaciones</h2>
    <p style="color:#94a3b8;font-size:.88rem">Inicia sesión con tu cuenta para acceder a tus proyectos asignados.</p>
    <?php if ($msg !== ''): ?><p style="background:#ef4444;padding:8px;border-radius:8px;font-size:.84rem"><?= $e($msg) ?></p><?php endif; ?>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="portal_login" value="1">
        <input type="email" name="email" placeholder="Correo electrónico" required>
        <input type="password" name="password" placeholder="Contraseña" required>
        <button class="btn" style="width:100%" type="submit">Entrar</button>
    </form>
</div>
<?php else: ?>
<div class="card" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
    <div>
        <h2 style="margin:0 0 4px">Bienvenido, <?= $e($user['email']) ?> <span class="pill"><?= $e(strtoupper($user['role'])) ?></span></h2>
        <small style="color:#94a3b8">Acceso filtrado según tus carpetas y utilidades permitidas.</small>
    </div>
    <div>
        <a class="btn" href="<?= $e($connectorRel) ?>/index.php">Abrir Panel</a>
        <a class="btn red" href="?logout=1">Salir</a>
    </div>
</div>
<div class="grid">
<?php if (empty($apps)): ?><div class="card">No tienes aplicaciones asignadas todavía.</div><?php endif; ?>
<?php foreach ($apps as $a):
    $pn = (string)$a['project_name'];
    $fp = rtrim(str_replace('\\', '/', (string)(realpath((string)$a['folder_path']) ?: $a['folder_path'])), '/');
    $relUrl = str_starts_with($fp, $rootNorm . '/') ? implode('/', array_map('rawurlencode', explode('/', ltrim(substr($fp, strlen($rootNorm)), '/')))) . '/' : '';
?>
    <div class="card">
        <h3 style="margin-top:0"><?= $e($pn) ?></h3>
        <p style="font-size:.82rem;color:#94a3b8">
            Permisos: <?= !empty($a['can_edit_code'])?'Editar ':'' ?><?= !empty($a['can_run_audit'])?'Auditar ':'' ?><?= !empty($a['can_use_ide'])?'IDE ':'' ?><?= !empty($a['can_use_ai'])?'IA':'' ?>
        </p>
        <?php if ($relUrl !== '' && $pn !== '__webroot__'): ?><a class="btn" target="_blank" href="<?= $e($relUrl) ?>">Abrir App</a><?php endif; ?>
        <?php if (!empty($a['can_use_ide']) || !empty($a['can_run_audit'])): ?>
            <a class="btn sec" href="<?= $e($connectorRel) ?>/index.php?project=<?= $e(rawurlencode($pn)) ?>">Revisar en Panel</a>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div></body></html>
PHP;
                $portalCode = str_replace('__CONNECTOR_REL__', var_export($relConnector, true), $portalCode);
                if (@file_put_contents($target, $portalCode) === false) {
                    jsonFail('Write failed on root index.php (check permissions)');
                }
                jsonOk(['created' => true, 'backup' => $backupName, 'target' => $target, 'message' => $backupName ? "Portal creado. Backup guardado en _backups/{$backupName}" : 'Portal de entrada creado en la raíz.']);

            case 'delete_user_access':
                Security::requireAdmin();
                $delId = (int)($_POST['id'] ?? 0);
                if ($delId === $uid) jsonFail('Cannot delete active admin');
                $conex->prepare("DELETE FROM user_project_access WHERE user_id = ?")->execute([$delId]);
                $conex->prepare("DELETE FROM users WHERE id = ?")->execute([$delId]);
                jsonOk(['message' => __('msg.deleted')]);

            case 'get_project_ficha':
                $proj = (string)($_GET['project'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'read');
                $st = $conex->prepare("SELECT * FROM project_meta WHERE project_name = ?");
                $st->execute([$proj]);
                $meta = $st->fetch(PDO::FETCH_ASSOC) ?: ['project_name' => $proj, 'purpose' => '', 'status' => 'sin_terminar'];
                jsonOk(['meta' => $meta, 'counts' => Schema::getProjectTabCounts($conex, $proj, $uid)]);

            case 'get_tab_data':
                $proj = (string)($_GET['project'] ?? '');
                $tab = (string)($_GET['tab'] ?? 'findings');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, $tab === 'files' ? 'ide' : 'read');
                $counts = Schema::getProjectTabCounts($conex, $proj, $uid);
                $rows = [];
                if ($tab === 'findings') {
                    $s = $conex->prepare("SELECT * FROM audit_findings WHERE project_name = ? ORDER BY FIELD(status,'open','ignored','fixed'), FIELD(urgency,'inmediata','alta','media','baja'), FIELD(severity,'critical','high','medium','low'), id DESC");
                    $s->execute([$proj]);
                    $rows = $s->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as &$r) {
                        $r['code_snippet'] = Security::maskSecrets((string)($r['code_snippet'] ?? ''));
                        $r['description']  = Security::maskSecrets((string)($r['description'] ?? ''));
                    }
                    unset($r);
                } elseif ($tab === 'tasks') {
                    $s = $conex->prepare("SELECT * FROM project_tasks WHERE project_name = ? ORDER BY FIELD(status,'pending','in_progress','done'), FIELD(priority,'high','medium','low'), id DESC");
                    $s->execute([$proj]);
                    $rows = $s->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as &$r) {
                        $r['description'] = Security::maskSecrets((string)($r['description'] ?? ''));
                    }
                    unset($r);
                } elseif ($tab === 'reports') {
                    $s = $conex->prepare("SELECT * FROM audit_reports WHERE project_name = ? ORDER BY id DESC LIMIT 100");
                    $s->execute([$proj]);
                    $rows = $s->fetchAll(PDO::FETCH_ASSOC);
                } elseif ($tab === 'files') {
                    $s = $conex->prepare("SELECT file_path as path, extension, ROUND(size_bytes/1024,1) as size_kb, line_count, syntax_ok, issues_count, last_scanned_at as date, 0 as is_ghost FROM project_files WHERE project_name = ? ORDER BY issues_count DESC, file_path ASC");
                    $s->execute([$proj]);
                    $rows = $s->fetchAll(PDO::FETCH_ASSOC);
                    if (empty($rows)) {
                        $rows = Schema::listProjectFilesShallow($conex, $proj, $uid, 2000);
                    }
                    foreach ($rows as &$r) {
                        $ext = (string)($r['extension'] ?? pathinfo((string)$r['path'], PATHINFO_EXTENSION));
                        $r['is_text'] = EnterpriseAutoExplorer::isTextExtension($ext);
                    }
                    unset($r);
                } elseif ($tab === 'changelog') {
                    $s = $conex->prepare("SELECT c.*, u.email as user_email FROM changelog c LEFT JOIN users u ON c.user_id = u.id WHERE c.project_name = ? ORDER BY c.id DESC LIMIT 200");
                    $s->execute([$proj]);
                    $rows = $s->fetchAll(PDO::FETCH_ASSOC);
                } elseif ($tab === 'chats') {
                    $s = $conex->prepare("SELECT id, file_context, sender, message, created_at FROM chat_history WHERE user_id = ? AND project_context = ? ORDER BY id DESC LIMIT 150");
                    $s->execute([$uid, $proj]);
                    $rows = $s->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as &$r) {
                        $r['message'] = Security::maskSecrets((string)($r['message'] ?? ''));
                    }
                    unset($r);
                }
                jsonOk(['tab' => $tab, 'rows' => $rows, 'counts' => $counts]);

            case 'search_project_text':
                $proj = (string)($_GET['project'] ?? $_POST['project'] ?? '');
                $query = trim((string)($_GET['query'] ?? $_POST['query'] ?? ''));
                $caseSensitive = !empty($_GET['case_sensitive'] ?? $_POST['case_sensitive'] ?? false);
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
                if ($query === '' || mb_strlen($query) < 2) jsonFail('Search query too short');
                $matches = EnterpriseAutoExplorer::searchInProjectFiles($proj, $query, $caseSensitive, 250);
                jsonOk(['matches' => $matches, 'query' => $query]);

            case 'view_file_text':
                $proj = (string)($_GET['project'] ?? $_POST['project'] ?? '');
                $file = (string)($_GET['file'] ?? $_POST['file'] ?? '');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
                $res = Security::resolveSafeFile($proj, $file, true);
                if (!$res) jsonFail('File inaccessible');
                $ext = strtolower(pathinfo($res['rel'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg','jpeg','png','gif','webp','ico','pdf','zip','exe','dll','bin'], true)) {
                    jsonFail('Binary file cannot be searched as text');
                }
                if (filesize($res['full']) > 1_500_000) jsonFail('File exceeds 1.5 MB preview limit');
                jsonOk(['path' => $res['rel'], 'content' => (string)@file_get_contents($res['full'])]);

            case 'execute_agent_project':
                $proj = (string)($_POST['project'] ?? '');
                $agId = (int)($_POST['agent_id'] ?? 0);
                $mode = (string)($_POST['mode'] ?? 'local');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                $acc = Security::requireProjectAccess($conex, $proj, $uid, $role, 'audit');
                if ($acc['allowed_agent_ids'] !== '*') {
                    $allowedAg = array_map('intval', explode(',', (string)$acc['allowed_agent_ids']));
                    if (!in_array($agId, $allowedAg, true)) jsonFail('Agent not assigned to you on this project', 403);
                }
                if ($mode === 'ai') {
                    Security::requireProjectAccess($conex, $proj, $uid, $role, 'ai');
                }
                $stAg = $conex->prepare("SELECT * FROM ai_agents WHERE id = ?");
                $stAg->execute([$agId]);
                $agent = $stAg->fetch(PDO::FETCH_ASSOC) ?: ['name' => 'Inspector', 'description' => 'Auditor', 'model_id' => 'auto', 'steps' => '[]'];
                $explore = EnterpriseAutoExplorer::exploreAndAuditProject($conex, $proj, (string)$agent['name'], true, true);
                $aiReportAdded = false;
                if ($mode === 'ai') {
                    $sFiles = $conex->prepare("SELECT file_path, line_count, syntax_ok, issues_count FROM project_files WHERE project_name = ? ORDER BY issues_count DESC LIMIT 120");
                    $sFiles->execute([$proj]);
                    $filesCsv = json_encode($sFiles->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
                    $sOpen = $conex->prepare("SELECT severity, urgency, title, file_path, line_number FROM audit_findings WHERE project_name = ? AND status='open' LIMIT 30");
                    $sOpen->execute([$proj]);
                    $openJson = json_encode($sOpen->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
                    $mainCode = '';
                    foreach (['index.php','index.html','app.js'] as $mf) {
                        $rf = Security::resolveSafeFile($proj, $mf, true);
                        if ($rf) { $mainCode = mb_substr((string)@file_get_contents($rf['full']), 0, 18000); break; }
                    }
                    $sys = "You are {$agent['name']}. Role: {$agent['description']}. Language: {$L->code}. Return ONLY valid JSON: {\"summary\":\"executive summary\",\"score\":0-100,\"findings\":[{\"severity\":\"critical|high|medium|low\",\"urgency\":\"inmediata|alta|media|baja\",\"type\":\"error|vulnerabilidad|mejora\",\"file\":\"path\",\"line\":1,\"title\":\"...\",\"description\":\"...\"}],\"tasks\":[{\"title\":\"...\",\"description\":\"...\",\"priority\":\"high|medium|low\",\"type\":\"fix|improve|feature\"}]}";
                    try {
                        $aiRes = $aiManager->callChatCascade($uid, $sys, "PROJECT: {$proj}\nFILES: {$filesCsv}\nSTATIC_FINDINGS: {$openJson}\nMAIN_CODE:\n{$mainCode}", [], (string)($agent['model_id'] ?: 'auto'), true);
                        if (preg_match('/\{[\s\S]*\}/', $aiRes['answer'], $m) && is_array($parsed = json_decode($m[0], true))) {
                            $now = date('Y-m-d H:i:s');
                            $stF = $conex->prepare("INSERT IGNORE INTO audit_findings (project_name, finding_hash, rule_id, severity, urgency, finding_type, category, file_path, line_number, title, description, status, source, created_at, updated_at) VALUES (?, ?, 'ai-agent', ?, ?, ?, 'ai', ?, ?, ?, ?, 'open', 'ai', ?, ?)");
                            foreach ($parsed['findings'] ?? [] as $f) {
                                $ftitle = trim((string)($f['title'] ?? '')); if ($ftitle === '') continue;
                                $sev = in_array($f['severity'] ?? '', ['critical','high','medium','low'], true) ? $f['severity'] : 'medium';
                                $urg = in_array($f['urgency'] ?? '', ['inmediata','alta','media','baja'], true) ? $f['urgency'] : 'media';
                                $ftp = in_array($f['type'] ?? '', ['error','vulnerabilidad','mejora','calidad'], true) ? $f['type'] : 'mejora';
                                $fp = (string)($f['file'] ?? '/'); $ln = (int)($f['line'] ?? 0);
                                $stF->execute([$proj, sha1($proj.'|ai|'.$fp.'|'.$ln.'|'.$ftitle), $sev, $urg, $ftp, $fp, $ln, mb_substr($ftitle, 0, 250), Security::maskSecrets((string)($f['description'] ?? '')), $now, $now]);
                            }
                            $stT = $conex->prepare("INSERT INTO project_tasks (project_name, title, description, task_type, priority, status, agent_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'pending', ?, ?, ?)");
                            foreach ($parsed['tasks'] ?? [] as $tk) {
                                $tt = trim((string)($tk['title'] ?? '')); if ($tt === '') continue;
                                $tp = in_array($tk['type'] ?? '', ['fix','improve','feature'], true) ? $tk['type'] : 'improve';
                                $pr = in_array($tk['priority'] ?? '', ['high','medium','low'], true) ? $tk['priority'] : 'medium';
                                $stT->execute([$proj, mb_substr($tt, 0, 195), Security::maskSecrets((string)($tk['description'] ?? '')), $tp, $pr, $agId > 0 ? $agId : null, $now, $now]);
                            }
                            $score = max(0, min(100, (int)($parsed['score'] ?? $explore['score'])));
                            $sum = Security::maskSecrets((string)($parsed['summary'] ?? 'AI Report'));
                            $body = '<div><h4>' . Security::e($agent['name']) . ' (' . Security::e($aiRes['used_model']) . ')</h4><p>' . Security::e($sum) . '</p></div>';
                            $conex->prepare("INSERT INTO audit_reports (project_name, agent_name, title, summary, score, critical_count, high_count, medium_count, low_count, report_body, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                                  ->execute([$proj, $agent['name'] . ' (IA)', "Informe IA {$proj}", $sum, $score, $explore['counts']['critical'], $explore['counts']['high'], $explore['counts']['medium'], $explore['counts']['low'], $body, $now]);
                            $aiReportAdded = true;
                        }
                    } catch (Throwable $e) {
                        jsonOk(['explore' => $explore, 'ai_warning' => $e->getMessage(), 'message' => __('agents.exec_done')]);
                    }
                }
                jsonOk(['explore' => $explore, 'ai_added' => $aiReportAdded, 'message' => __('agents.exec_done')]);

            case 'save_project_meta':
                $proj = (string)($_POST['project'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                $purpose = trim((string)($_POST['purpose'] ?? ''));
                $status  = in_array($_POST['status'] ?? '', ['sin_terminar','con_errores','avanzado','testeando','terminado'], true) ? $_POST['status'] : 'sin_terminar';
                $conex->prepare("INSERT INTO project_meta (project_name, purpose, status, updated_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE purpose = VALUES(purpose), status = VALUES(status), updated_at = NOW()")
                      ->execute([$proj, $purpose, $status]);
                jsonOk(['message' => __('msg.saved')]);

            case 'autofill_project_meta':
                $proj = (string)($_POST['project'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ai');
                $files = Schema::listProjectFilesShallow($conex, $proj, $uid, 200);
                $csv = implode("\n", array_map(fn($f) => $f['path'] . ',' . $f['size_kb'] . 'KB', $files));
                $main = '';
                foreach (['index.php','index.html','app.js'] as $mf) {
                    $res = Security::resolveSafeFile($proj, $mf, true);
                    if ($res) { $main = mb_substr((string)@file_get_contents($res['full']), 0, 25000); break; }
                }
                try {
                    $res = $aiManager->callChatCascade($uid, 'Return ONLY valid JSON: {"purpose":"concise summary","status":"sin_terminar|con_errores|avanzado|testeando|terminado"}. Language: ' . $L->code, "PROJECT: {$proj}\nFILES:\n{$csv}\nCODE:\n{$main}", [], 'auto', true);
                    preg_match('/\{[\s\S]*\}/', $res['answer'], $m);
                    $parsed = json_decode($m[0] ?? '', true);
                    if (!is_array($parsed)) jsonFail('Invalid AI JSON response');
                    jsonOk(['meta' => ['purpose' => (string)($parsed['purpose'] ?? ''), 'status' => (string)($parsed['status'] ?? 'sin_terminar')]]);
                } catch (Throwable $e) { jsonFail($e->getMessage()); }

            case 'run_audit':
                $proj = (string)($_POST['project'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'audit');
                try {
                    $res = EnterpriseAutoExplorer::exploreAndAuditProject($conex, $proj, 'Auditor Manual', true, true);
                    $s = $conex->prepare("SELECT * FROM audit_findings WHERE project_name = ? ORDER BY FIELD(status,'open','ignored','fixed'), FIELD(urgency,'inmediata','alta','media','baja'), FIELD(severity,'critical','high','medium','low'), id DESC");
                    $s->execute([$proj]);
                    $rows = $s->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as &$r) {
                        $r['code_snippet'] = Security::maskSecrets((string)($r['code_snippet'] ?? ''));
                    }
                    unset($r);
                    jsonOk(['detected_now' => count($res['findings']), 'rows' => $rows, 'counts' => Schema::getProjectTabCounts($conex, $proj, $uid)]);
                } catch (Throwable $e) { jsonFail($e->getMessage()); }

            case 'save_finding':
                $proj = (string)($_POST['project'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'audit');
                $title = trim((string)($_POST['title'] ?? ''));
                if ($title === '') jsonFail('Title required');
                $sev = in_array($_POST['severity'] ?? '', ['critical','high','medium','low'], true) ? $_POST['severity'] : 'medium';
                $urg = in_array($_POST['urgency'] ?? '', ['inmediata','alta','media','baja'], true) ? $_POST['urgency'] : 'media';
                $ftp = in_array($_POST['finding_type'] ?? '', ['error','vulnerabilidad','mejora','calidad'], true) ? $_POST['finding_type'] : 'error';
                $file = trim((string)($_POST['file_path'] ?? '/')) ?: '/';
                $line = max(0, (int)($_POST['line_number'] ?? 0));
                $desc = Security::maskSecrets(trim((string)($_POST['description'] ?? '')));
                $now = date('Y-m-d H:i:s');
                $hash = sha1($proj . '|manual|' . $file . '|' . $line . '|' . $title . '|' . microtime(true));
                $conex->prepare("INSERT INTO audit_findings (project_name, finding_hash, rule_id, severity, urgency, finding_type, category, file_path, line_number, title, description, status, source, created_at, updated_at) VALUES (?, ?, 'manual', ?, ?, ?, 'manual', ?, ?, ?, ?, 'open', 'manual', ?, ?)")
                      ->execute([$proj, $hash, $sev, $urg, $ftp, $file, $line, $title, $desc, $now, $now]);
                jsonOk(['message' => __('msg.saved'), 'counts' => Schema::getProjectTabCounts($conex, $proj, $uid)]);

            case 'update_finding_status':
                $id = (int)($_POST['id'] ?? 0);
                Security::requireProjectAccessByRecord($conex, 'audit_findings', $id, $uid, $role, 'audit');
                $status = in_array($_POST['status'] ?? '', ['open','fixed','ignored'], true) ? $_POST['status'] : 'open';
                $conex->prepare("UPDATE audit_findings SET status = ?, updated_at = NOW() WHERE id = ?")->execute([$status, $id]);
                jsonOk(['message' => __('msg.saved')]);

            case 'delete_finding':
                $id = (int)($_POST['id'] ?? 0);
                Security::requireProjectAccessByRecord($conex, 'audit_findings', $id, $uid, $role, 'edit');
                $conex->prepare("DELETE FROM audit_findings WHERE id = ?")->execute([$id]);
                jsonOk(['message' => __('msg.deleted')]);

            case 'save_task':
                $proj = (string)($_POST['project'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                $id = (int)($_POST['id'] ?? 0);
                $title = trim((string)($_POST['title'] ?? ''));
                if ($title === '') jsonFail('Title required');
                $desc = Security::maskSecrets(trim((string)($_POST['description'] ?? '')));
                $type = in_array($_POST['task_type'] ?? '', ['fix','improve','feature'], true) ? $_POST['task_type'] : 'improve';
                $prio = in_array($_POST['priority'] ?? '', ['high','medium','low'], true) ? $_POST['priority'] : 'medium';
                $stat = in_array($_POST['status'] ?? '', ['pending','in_progress','done'], true) ? $_POST['status'] : 'pending';
                $due = trim((string)($_POST['due_date'] ?? ''));
                $dueTs = $due !== '' ? strtotime($due) : false;
                $dueSql = $dueTs !== false ? date('Y-m-d H:i:s', $dueTs) : null;
                $findId = !empty($_POST['finding_id']) ? (int)$_POST['finding_id'] : null;
                if ($id > 0) {
                    $conex->prepare("UPDATE project_tasks SET title=?, description=?, task_type=?, priority=?, status=?, due_date=?, updated_at=NOW() WHERE id=? AND project_name=?")->execute([$title, $desc, $type, $prio, $stat, $dueSql, $id, $proj]);
                } else {
                    $conex->prepare("INSERT INTO project_tasks (project_name, title, description, task_type, priority, status, finding_id, due_date, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())")->execute([$proj, $title, $desc, $type, $prio, $stat, $findId, $dueSql]);
                }
                jsonOk(['message' => __('msg.saved'), 'counts' => Schema::getProjectTabCounts($conex, $proj, $uid)]);

            case 'update_task_status':
                $id = (int)($_POST['id'] ?? 0);
                Security::requireProjectAccessByRecord($conex, 'project_tasks', $id, $uid, $role, 'edit');
                $st = in_array($_POST['status'] ?? '', ['pending','in_progress','done'], true) ? $_POST['status'] : 'done';
                $conex->prepare("UPDATE project_tasks SET status = ?, updated_at = NOW() WHERE id = ?")->execute([$st, $id]);
                jsonOk(['message' => __('msg.saved')]);

            case 'delete_task':
                $id = (int)($_POST['id'] ?? 0);
                Security::requireProjectAccessByRecord($conex, 'project_tasks', $id, $uid, $role, 'edit');
                $conex->prepare("DELETE FROM project_tasks WHERE id = ?")->execute([$id]);
                jsonOk(['message' => __('msg.deleted')]);

            case 'execute_task_ai':
                $taskId = (int)($_POST['id'] ?? 0);
                $proj   = (string)($_POST['project'] ?? '');
                if ($taskId <= 0) jsonFail('Invalid task id');
                $stT = $conex->prepare("SELECT * FROM project_tasks WHERE id = ? LIMIT 1");
                $stT->execute([$taskId]);
                $task = $stT->fetch(PDO::FETCH_ASSOC);
                if (!$task) jsonFail('Task not found', 404);
                if ($proj === '') $proj = (string)$task['project_name'];
                if ($proj !== (string)$task['project_name'] || !Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ai');
                Security::requireWritableProject($proj);

                $finding = null;
                if (!empty($task['finding_id'])) {
                    $stF = $conex->prepare("SELECT file_path, line_number, code_snippet, description FROM audit_findings WHERE id = ? LIMIT 1");
                    $stF->execute([(int)$task['finding_id']]);
                    $finding = $stF->fetch(PDO::FETCH_ASSOC) ?: null;
                }

                $candidatePaths = [];
                if ($finding && !empty($finding['file_path']) && $finding['file_path'] !== '/') {
                    $candidatePaths[] = (string)$finding['file_path'];
                }
                $haystack = (string)$task['title'] . ' ' . (string)$task['description'];
                if (preg_match_all('/\b([a-zA-Z0-9_\-\.\/]+\.(?:php|phtml|js|ts|css|html|htm|json|sql))\b/', $haystack, $pm)) {
                    foreach ($pm[1] as $cp) $candidatePaths[] = $cp;
                }
                $allFilesList = array_map(fn($f) => $f['path'], Schema::listProjectFilesShallow($conex, $proj, $uid, 200));
                foreach (['index.php', 'app.js', 'assets/js/app.js', 'src/ApiRouter.php'] as $df) {
                    $candidatePaths[] = $df;
                }
                foreach ($allFilesList as $af) {
                    $candidatePaths[] = $af;
                }
                $candidatePaths = array_values(array_unique($candidatePaths));

                $filesBundle = [];
                $totalChars = 0;
                foreach ($candidatePaths as $relCand) {
                    if (count($filesBundle) >= 8 || $totalChars >= 95000) break;
                    $rf = Security::resolveSafeFile($proj, $relCand, true);
                    if (!$rf || filesize($rf['full']) > 400000) continue;
                    $extCand = strtolower(pathinfo($rf['rel'], PATHINFO_EXTENSION));
                    if (!EnterpriseAutoExplorer::isTextExtension($extCand)) continue;
                    $raw = (string)@file_get_contents($rf['full']);
                    if ($raw === '') continue;
                    $filesBundle[$rf['rel']] = mb_substr($raw, 0, 32000);
                    $totalChars += mb_strlen($filesBundle[$rf['rel']]);
                }
                $sys = "Eres un Ingeniero Senior de Software. Idioma: {$L->code}. Tu trabajo es resolver la tarea propuesta generando reemplazos literales exactos en los archivos necesarios.\n"
                     . "Responde UNICAMENTE con JSON valido con esta estructura exactissima:\n"
                     . "{\"summary\":\"resumen corto de los cambios\",\"mark_done\":true,\"changes\":[{\"file\":\"ruta/relativa.ext\",\"edits\":[{\"search\":\"literal exacto unico del archivo\",\"replace\":\"texto nuevo\"}]}]}\n"
                     . "REGLAS CRITICAS:\n"
                     . "1) Cada 'search' debe ser un bloque literal EXACTO que aparezca UNA SOLA VEZ en ese archivo (incluye lineas vecinas suficientes para garantizar unicidad).\n"
                     . "2) Puedes modificar uno o varios archivos y varias partes en cada archivo.\n"
                     . "3) Si no se requiere modificar archivos, devuelve changes: [] y explica en summary.";

                $userPrompt = "PROYECTO: {$proj}\nTAREA #{$taskId}: {$task['title']}\nDESCRIPCION: {$task['description']}\n";
                if ($finding) {
                    $userPrompt .= "HALLAZGO VINCULADO: {$finding['file_path']}:{$finding['line_number']} | {$finding['code_snippet']}\n";
                }
                $userPrompt .= "\nCONTENIDO DE ARCHIVOS RELEVANTES:\n";
                foreach ($filesBundle as $rPath => $rCode) {
                    $userPrompt .= "\n=== FILE: {$rPath} ===\n{$rCode}\n";
                }
                $userPrompt .= "\nLISTA DE ARCHIVOS DEL PROYECTO:\n" . implode("\n", array_slice($allFilesList, 0, 100));

                session_write_close();
                try {
                    $aiRes = $aiManager->callChatCascade($uid, $sys, $userPrompt, [], 'auto', true);
                } catch (Throwable $e) {
                    jsonFail($e->getMessage());
                }

                if (!preg_match('/\{[\s\S]*\}/', $aiRes['answer'], $jm)) {
                    jsonFail('La IA no devolvio un JSON valido.');
                }
                $parsed = json_decode($jm[0], true);
                if (!is_array($parsed)) {
                    jsonFail('JSON invalido en la respuesta de la IA.');
                }

                $rawChanges = is_array($parsed['changes'] ?? null) ? $parsed['changes'] : [];
                $preparedWrites = [];
                foreach ($rawChanges as $chg) {
                    $relFile = trim((string)($chg['file'] ?? ''));
                    $edits = is_array($chg['edits'] ?? null) ? $chg['edits'] : [];
                    if ($relFile === '' || empty($edits)) continue;
                    $resolved = Security::resolveSafeFile($proj, $relFile, true);
                    if (!$resolved) {
                        jsonFail("Archivo invalido o inaccesible sugerido por la IA: {$relFile}");
                    }
                    $origRaw = (string)@file_get_contents($resolved['full']);
                    $hasCrlf = str_contains($origRaw, "\r\n");
                    $working = str_replace(["\r\n", "\r"], "\n", $origRaw);
                    $editsApplied = 0;
                    foreach ($edits as $ed) {
                        $search = str_replace(["\r\n", "\r"], "\n", (string)($ed['search'] ?? ''));
                        $replace = str_replace(["\r\n", "\r"], "\n", (string)($ed['replace'] ?? ''));
                        if ($search === '') jsonFail("Literal 'search' vacio para {$resolved['rel']}");
                        $cnt = substr_count($working, $search);
                        if ($cnt === 0) {
                            jsonFail("Literal no encontrado en {$resolved['rel']}: " . mb_substr($search, 0, 120));
                        }
                        if ($cnt > 1) {
                            jsonFail("El literal aparece {$cnt} veces en {$resolved['rel']} (debe aparecer solo una vez).");
                        }
                        $pos = strpos($working, $search);
                        $working = substr($working, 0, $pos) . $replace . substr($working, $pos + strlen($search));
                        $editsApplied++;
                    }
                    if ($editsApplied > 0 && $working !== str_replace(["\r\n", "\r"], "\n", $origRaw)) {
                        $preparedWrites[] = [
                            'rel' => $resolved['rel'],
                            'full' => $resolved['full'],
                            'content' => $hasCrlf ? str_replace("\n", "\r\n", $working) : $working,
                            'edits_count' => $editsApplied,
                        ];
                    }
                }

                $appliedFiles = [];
                if (!empty($preparedWrites)) {
                    if (!is_dir(BACKUPS_DIR)) @mkdir(BACKUPS_DIR, 0755, true);
                    $ts = date('Ymd_His');
                    foreach ($preparedWrites as $pw) {
                        $bakName = $proj . '_' . str_replace('/', '_', $pw['rel']) . '_TASK' . $taskId . '_' . $ts . '.bak';
                        if (!@copy($pw['full'], BACKUPS_DIR . '/' . $bakName)) {
                            jsonFail("No se pudo crear copia de seguridad para {$pw['rel']}");
                        }
                        if (@file_put_contents($pw['full'], $pw['content']) === false) {
                            jsonFail("Error escribiendo {$pw['rel']}");
                        }
                        try {
                            $ext = strtolower(pathinfo($pw['rel'], PATHINFO_EXTENSION));
                            $conex->prepare("INSERT INTO project_files (project_name, path_hash, file_path, extension, size_bytes, line_count, file_hash, syntax_ok, issues_count, last_scanned_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, NOW()) ON DUPLICATE KEY UPDATE size_bytes=VALUES(size_bytes), line_count=VALUES(line_count), file_hash=VALUES(file_hash), last_scanned_at=NOW()")
                                  ->execute([$proj, sha1($proj . '|' . $pw['rel']), $pw['rel'], $ext, (int)filesize($pw['full']), substr_count($pw['content'], "\n") + 1, sha1($pw['content'])]);
                        } catch (Throwable $e) {}
                        $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, backup_path, created_at) VALUES (?, ?, ?, 'TASK_AI_PATCH', ?, ?, NOW())")
                              ->execute([$proj, $pw['rel'], $uid, "Task #{$taskId} ({$pw['edits_count']} patch): " . mb_substr((string)$task['title'], 0, 120), $bakName]);
                        $appliedFiles[] = ['file' => $pw['rel'], 'edits' => $pw['edits_count'], 'backup' => $bakName];
                    }
                }

                $markedDone = false;
                if (!empty($appliedFiles) && !empty($parsed['mark_done'])) {
                    $conex->prepare("UPDATE project_tasks SET status = 'done', updated_at = NOW() WHERE id = ?")->execute([$taskId]);
                    if (!empty($task['finding_id'])) {
                        $conex->prepare("UPDATE audit_findings SET status = 'fixed', updated_at = NOW() WHERE id = ?")->execute([(int)$task['finding_id']]);
                    }
                    $markedDone = true;
                }

                jsonOk([
                    'summary' => (string)($parsed['summary'] ?? ''),
                    'used_model' => $aiRes['used_model'],
                    'applied_files' => $appliedFiles,
                    'task_done' => $markedDone,
                    'counts' => Schema::getProjectTabCounts($conex, $proj, $uid),
                    'message' => __('msg.saved')
                ]);

            case 'add_changelog_note':
                $proj = (string)($_POST['project'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                $file = trim((string)($_POST['file_path'] ?? '/')) ?: '/';
                $desc = trim((string)($_POST['description'] ?? ''));
                if ($desc === '') jsonFail('Description required');
                $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, created_at) VALUES (?, ?, ?, 'NOTE', ?, NOW())")->execute([$proj, $file, $uid, $desc]);
                jsonOk(['message' => __('msg.saved'), 'counts' => Schema::getProjectTabCounts($conex, $proj, $uid)]);

            case 'restore_backup':
                $id = (int)($_POST['id'] ?? 0);
                $proj = Security::requireProjectAccessByRecord($conex, 'changelog', $id, $uid, $role, 'edit');
                $s = $conex->prepare("SELECT * FROM changelog WHERE id = ? LIMIT 1");
                $s->execute([$id]);
                $log = $s->fetch(PDO::FETCH_ASSOC);
                if (!$log || empty($log['backup_path'])) jsonFail('Backup not found');
                $bakName = basename((string)$log['backup_path']);
                $bakFile = realpath(BACKUPS_DIR . '/' . $bakName);
                if ($bakFile === false || !str_starts_with($bakFile, realpath(BACKUPS_DIR) . DIRECTORY_SEPARATOR)) jsonFail('Backup missing');
                Security::requireWritableProject($proj);
                $resolved = Security::resolveSafeFile($proj, (string)$log['file_path'], false);
                if (!$resolved) jsonFail('Path denied');
                if (is_file($resolved['full'])) {
                    if (!is_dir(BACKUPS_DIR)) @mkdir(BACKUPS_DIR, 0755, true);
                    @copy($resolved['full'], BACKUPS_DIR . '/' . $proj . '_' . str_replace('/', '_', $resolved['rel']) . '_PRERESTORE_' . date('Ymd_His') . '.bak');
                }
                @mkdir(dirname($resolved['full']), 0755, true);
                if (!@copy($bakFile, $resolved['full'])) jsonFail('Restore failed');
                $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, backup_path, created_at) VALUES (?, ?, ?, 'RESTORE', ?, ?, NOW())")->execute([$proj, $resolved['rel'], $uid, 'Restored from ' . $bakName, $bakName]);
                jsonOk(['message' => __('msg.saved')]);

            case 'get_project_files':
                $proj = (string)($_GET['project'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
                jsonOk([
                    'files' => Schema::listProjectFilesShallow($conex, $proj, $uid, 2000),
                    'dirs'  => Schema::listProjectDirsShallow($proj, 500),
                ]);

            case 'load_file':
                $proj = (string)($_POST['project'] ?? '');
                $file = (string)($_POST['file'] ?? '');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
                $res = Security::resolveSafeFile($proj, $file, true);
                if (!$res) jsonFail('File inaccessible');
                $ext = strtolower(pathinfo($res['rel'], PATHINFO_EXTENSION));
                $isImg = in_array($ext, ['jpg','jpeg','png','gif','webp','ico'], true);
                $isPdf = ($ext === 'pdf');
                $desc = '';
                try {
                    $st = $conex->prepare("SELECT description FROM file_meta WHERE user_id = ? AND project_name = ? AND file_path = ?");
                    $st->execute([$uid, $proj, $res['rel']]);
                    $desc = (string)($st->fetchColumn() ?: '');
                } catch (Throwable $e) {}
                jsonOk([
                    'content'     => ($isImg || $isPdf) ? '' : (string)@file_get_contents($res['full']),
                    'path'        => $res['rel'],
                    'is_ghost'    => false,
                    'is_image'    => $isImg,
                    'is_pdf'      => $isPdf,
                    'url'         => 'index.php?action=serve_file&project=' . rawurlencode($proj) . '&file=' . rawurlencode($res['rel']) . '&t=' . filemtime($res['full']),
                    'description' => $desc
                ]);

            case 'load_ghost_file':
                $proj = (string)($_POST['project'] ?? '');
                $file = (string)($_POST['file'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
                $st = $conex->prepare("SELECT content FROM ghost_files WHERE user_id = ? AND project_name = ? AND file_path = ?");
                $st->execute([$uid, $proj, $file]);
                $content = $st->fetchColumn();
                if ($content === false) jsonFail('Ghost not found');
                jsonOk(['content' => $content, 'path' => $file, 'is_ghost' => true, 'is_image' => false, 'is_pdf' => false]);

            case 'save_file':
                $proj = (string)($_POST['project'] ?? '');
                $file = (string)($_POST['file'] ?? '');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                Security::requireWritableProject($proj);
                $content = (string)($_POST['content'] ?? '');
                $notes = trim((string)($_POST['notes'] ?? 'Manual update'));
                $res = Security::resolveSafeFile($proj, $file, false);
                if (!$res) jsonFail('Path denied');
                if (!is_dir(dirname($res['full']))) @mkdir(dirname($res['full']), 0755, true);
                $bakName = null;
                if (is_file($res['full'])) {
                    if (!is_dir(BACKUPS_DIR)) @mkdir(BACKUPS_DIR, 0755, true);
                    $bakName = $proj . '_' . str_replace('/', '_', $res['rel']) . '_' . date('Ymd_His') . '.bak';
                    @copy($res['full'], BACKUPS_DIR . '/' . $bakName);
                }
                if (@file_put_contents($res['full'], $content) === false) jsonFail('Write error');
                $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, backup_path, created_at) VALUES (?, ?, ?, 'UPDATE', ?, ?, NOW())")->execute([$proj, $res['rel'], $uid, $notes, $bakName]);
                try {
                    $rel = $res['rel'];
                    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
                    $conex->prepare("INSERT INTO project_files (project_name, path_hash, file_path, extension, size_bytes, line_count, file_hash, syntax_ok, issues_count, last_scanned_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, NOW()) ON DUPLICATE KEY UPDATE extension=VALUES(extension), size_bytes=VALUES(size_bytes), line_count=VALUES(line_count), file_hash=VALUES(file_hash), last_scanned_at=NOW()")
                          ->execute([$proj, sha1($proj . '|' . $rel), $rel, $ext, (int)filesize($res['full']), substr_count($content, "\n") + 1, sha1($content)]);
                } catch (Throwable $e) {}
                jsonOk(['message' => __('msg.saved')]);

            case 'create_file':
                $proj = (string)($_POST['project'] ?? '');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                Security::requireWritableProject($proj);
                $res = Security::resolveSafeFile($proj, (string)($_POST['filename'] ?? ''), false);
                if (!$res) jsonFail('Invalid path');
                if (is_file($res['full'])) jsonFail('File already exists');
                if (!is_dir(dirname($res['full']))) {
                    if (!@mkdir(dirname($res['full']), 0755, true)) jsonFail('Could not create parent directory');
                }
                $ext = strtolower(pathinfo($res['rel'], PATHINFO_EXTENSION));
                $initialBody = ($ext === 'php' || $ext === 'phtml') ? "<?php\n// Created via DevonMux\n" : "";
                if (@file_put_contents($res['full'], $initialBody) === false) jsonFail('Write error');
                $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, created_at) VALUES (?, ?, ?, 'CREATE', 'File created', NOW())")->execute([$proj, $res['rel'], $uid]);
                try {
                    $rel = $res['rel'];
                    $conex->prepare("INSERT INTO project_files (project_name, path_hash, file_path, extension, size_bytes, line_count, file_hash, syntax_ok, issues_count, last_scanned_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, NOW()) ON DUPLICATE KEY UPDATE extension=VALUES(extension), size_bytes=VALUES(size_bytes), line_count=VALUES(line_count), file_hash=VALUES(file_hash), syntax_ok=1, issues_count=0, last_scanned_at=NOW()")
                          ->execute([$proj, sha1($proj . '|' . $rel), $rel, $ext, (int)filesize($res['full']), substr_count($initialBody, "\n") + 1, sha1($initialBody)]);
                } catch (Throwable $e) {}
                jsonOk(['file' => $res['rel'], 'message' => __('msg.saved')]);

            case 'create_folder':
                $proj = (string)($_POST['project'] ?? '');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                Security::requireWritableProject($proj);
                $res = Security::resolveSafeDir($proj, (string)($_POST['folder'] ?? ''));
                if (!$res) jsonFail('Invalid folder path');
                if (file_exists($res['full'])) jsonFail('Folder or file already exists');
                if (!@mkdir($res['full'], 0755, true)) jsonFail('Could not create folder');
                $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, created_at) VALUES (?, ?, ?, 'CREATE_DIR', 'Folder created', NOW())")->execute([$proj, $res['rel'], $uid]);
                jsonOk(['folder' => $res['rel'], 'message' => __('msg.saved')]);

            case 'rename_physical_file':
                $proj = (string)($_POST['project'] ?? '');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                Security::requireWritableProject($proj);
                $src = Security::resolveSafeFile($proj, (string)($_POST['old_file'] ?? ''), true);
                $dst = Security::resolveSafeFile($proj, (string)($_POST['new_file'] ?? ''), false);
                if (!$src || !$dst) jsonFail('Invalid path');
                if (file_exists($dst['full'])) jsonFail('Destination exists');
                if (!is_dir(dirname($dst['full']))) @mkdir(dirname($dst['full']), 0755, true);
                if (!@rename($src['full'], $dst['full'])) jsonFail('Rename failed');
                $conex->prepare("DELETE FROM project_files WHERE path_hash = ?")->execute([sha1($proj . '|' . $src['rel'])]);
                $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, created_at) VALUES (?, ?, ?, 'RENAME', ?, NOW())")->execute([$proj, $dst['rel'], $uid, 'Renamed from ' . $src['rel']]);
                jsonOk(['new_file' => $dst['rel'], 'message' => __('msg.saved')]);

            case 'delete_file':
                $proj = (string)($_POST['project'] ?? '');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                Security::requireWritableProject($proj);
                $res = Security::resolveSafeFile($proj, (string)($_POST['file'] ?? ''), true);
                if (!$res) jsonFail('File not found');
                if (!is_dir(BACKUPS_DIR)) @mkdir(BACKUPS_DIR, 0755, true);
                $bakName = $proj . '_' . str_replace('/', '_', $res['rel']) . '_DEL_' . date('Ymd_His') . '.bak';
                @copy($res['full'], BACKUPS_DIR . '/' . $bakName);
                if (!@unlink($res['full'])) jsonFail('Delete failed');
                $conex->prepare("DELETE FROM project_files WHERE path_hash = ?")->execute([sha1($proj . '|' . $res['rel'])]);
                $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, backup_path, created_at) VALUES (?, ?, ?, 'DELETE', 'File deleted', ?, NOW())")->execute([$proj, $res['rel'], $uid, $bakName]);
                jsonOk(['message' => __('msg.deleted')]);

            case 'materialize_ghost':
                $proj = (string)($_POST['project'] ?? '');
                $file = (string)($_POST['file'] ?? '');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                Security::requireWritableProject($proj);
                $res = Security::resolveSafeFile($proj, $file, false);
                if (!$res) jsonFail('Invalid path');
                $st = $conex->prepare("SELECT content FROM ghost_files WHERE user_id = ? AND project_name = ? AND file_path = ?");
                $st->execute([$uid, $proj, $file]);
                $content = $st->fetchColumn();
                if ($content === false) jsonFail('Ghost not found');
                if (!is_dir(dirname($res['full']))) @mkdir(dirname($res['full']), 0755, true);
                $bakName = null;
                if (is_file($res['full'])) {
                    if (!is_dir(BACKUPS_DIR)) @mkdir(BACKUPS_DIR, 0755, true);
                    $bakName = $proj . '_' . str_replace('/', '_', $res['rel']) . '_GHOST_' . date('Ymd_His') . '.bak';
                    @copy($res['full'], BACKUPS_DIR . '/' . $bakName);
                }
                if (@file_put_contents($res['full'], $content) === false) jsonFail('Write error');
                $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, backup_path, created_at) VALUES (?, ?, ?, 'MATERIALIZE', 'Applied AI draft', ?, NOW())")->execute([$proj, $res['rel'], $uid, $bakName]);
                $conex->prepare("DELETE FROM ghost_files WHERE user_id = ? AND project_name = ? AND file_path = ?")->execute([$uid, $proj, $file]);
                jsonOk(['message' => __('msg.saved')]);

            case 'delete_ghost_file':
                $proj = (string)($_POST['project'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
                $conex->prepare("DELETE FROM ghost_files WHERE user_id = ? AND project_name = ? AND file_path = ?")->execute([$uid, $proj, (string)($_POST['file'] ?? '')]);
                jsonOk(['message' => __('msg.deleted')]);

            case 'save_file_meta':
                $proj = (string)($_POST['project'] ?? '');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                $res = Security::resolveSafeFile($proj, (string)($_POST['file'] ?? ''), true);
                if (!$res) jsonFail('Invalid file');
                $conex->prepare("INSERT INTO file_meta (user_id, project_name, file_path, description, updated_at) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE description = VALUES(description), updated_at = NOW()")->execute([$uid, $proj, $res['rel'], trim((string)($_POST['description'] ?? ''))]);
                jsonOk(['message' => __('msg.saved')]);

            case 'edit_image_ai':
                $proj = (string)($_POST['project'] ?? '');
                $prompt = trim((string)($_POST['prompt'] ?? ''));
                $model = trim((string)($_POST['model'] ?? 'auto'));
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ai');
                Security::requireWritableProject($proj);
                $res = Security::resolveSafeFile($proj, (string)($_POST['file'] ?? ''), true);
                if (!$res || $prompt === '') jsonFail('Invalid image or prompt');
                $models = $aiManager->getModels('image', true);
                if ($model !== 'auto' && $model !== '') {
                    $st = $conex->prepare("SELECT * FROM ai_models WHERE model_id = ? LIMIT 1");
                    $st->execute([$model]);
                    if ($r = $st->fetch(PDO::FETCH_ASSOC)) array_unshift($models, $r);
                }
                $mime = mime_content_type($res['full']) ?: 'image/png';
                $b64 = base64_encode((string)@file_get_contents($res['full']));
                $outB64 = null; $used = ''; $errs = [];
                foreach ($models as $im) {
                    $prov = $im['provider'];
                    try {
                        $key = $aiManager->getCredential($prov, 'image', $uid);
                        if ($prov === 'gemini') {
                            $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$im['model_id']}:generateContent?key=" . urlencode($key));
                            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_TIMEOUT=>90, CURLOPT_HTTPHEADER=>['Content-Type: application/json'], CURLOPT_POSTFIELDS=>json_encode(['contents'=>[['parts'=>[['text'=>$prompt], ['inline_data'=>['mime_type'=>$mime,'data'=>$b64]]]]]])]);
                            $raw = curl_exec($ch); $cErr = curl_error($ch); curl_close($ch);
                            if ($raw === false) throw new RuntimeException($cErr ?: 'cURL error');
                            $d = json_decode((string)$raw, true);
                            foreach ($d['candidates'][0]['content']['parts'] ?? [] as $part) {
                                if (!empty($part['inlineData']['data'])) { $outB64 = $part['inlineData']['data']; break; }
                            }
                            if (!$outB64) throw new RuntimeException($d['error']['message'] ?? 'No image');
                            $used = $im['model_id']; break;
                        } elseif ($prov === 'openai') {
                            $ch = curl_init('https://api.openai.com/v1/images/generations');
                            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_TIMEOUT=>90, CURLOPT_HTTPHEADER=>['Content-Type: application/json', "Authorization: Bearer {$key}"], CURLOPT_POSTFIELDS=>json_encode(['model'=>$im['model_id'],'prompt'=>$prompt,'response_format'=>'b64_json'])]);
                            $raw = curl_exec($ch); $cErr = curl_error($ch); curl_close($ch);
                            if ($raw === false) throw new RuntimeException($cErr ?: 'cURL error');
                            $d = json_decode((string)$raw, true);
                            if (empty($d['data'][0]['b64_json'])) throw new RuntimeException($d['error']['message'] ?? 'No image');
                            $outB64 = $d['data'][0]['b64_json']; $used = $im['model_id']; break;
                        }
                    } catch (Throwable $e) { $errs[] = "{$prov}: " . $e->getMessage(); }
                }
                if (!$outB64) jsonFail(!empty($errs) ? implode(' | ', $errs) : 'No active image model');
                $imgBin = base64_decode((string)$outB64, true);
                if ($imgBin === false || $imgBin === '') jsonFail('Invalid image data returned by AI');
                $ext = pathinfo($res['rel'], PATHINFO_EXTENSION) ?: 'png';
                $newName = pathinfo($res['rel'], PATHINFO_FILENAME) . '_ai_' . date('Ymd_His') . '.' . $ext;
                $newRel = (dirname($res['rel']) === '.' ? '' : dirname($res['rel']) . '/') . $newName;
                if (@file_put_contents(dirname($res['full']) . '/' . $newName, $imgBin) === false) jsonFail('Write error');
                $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, created_at) VALUES (?, ?, ?, 'AI_IMAGE', ?, NOW())")->execute([$proj, $newRel, $uid, "Model: {$used} | {$prompt}"]);
                jsonOk(['new_file' => $newRel, 'used_model' => $used]);

            case 'chat_ai':
                $prompt = trim((string)($_POST['prompt'] ?? ''));
                $proj = (string)($_POST['project'] ?? '');
                $activeFile = (string)($_POST['active_file'] ?? '');
                $codeCtx = (string)($_POST['code_context'] ?? '');
                $model = trim((string)($_POST['model'] ?? 'auto'));
                $skillId = (int)($_POST['skill_id'] ?? 0);
                $voiceMode = !empty($_POST['voice_mode']);
                if ($prompt === '' || !Security::isValidProjectName($proj)) jsonFail('Invalid prompt or project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ai');
                $skillText = '';
                if ($skillId > 0) {
                    $sk = $conex->prepare("SELECT name, instructions FROM ai_skills WHERE id = ?");
                    $sk->execute([$skillId]);
                    if ($row = $sk->fetch(PDO::FETCH_ASSOC)) $skillText = "\n\n[CORPORATE SKILL: {$row['name']}]\n{$row['instructions']}";
                }
                $sMeta = $conex->prepare("SELECT purpose, status FROM project_meta WHERE project_name = ? LIMIT 1");
                $sMeta->execute([$proj]);
                $pMeta = $sMeta->fetch(PDO::FETCH_ASSOC) ?: ['purpose' => '', 'status' => 'sin_terminar'];

                $sFind = $conex->prepare("SELECT severity, urgency, title, file_path, line_number FROM audit_findings WHERE project_name = ? AND status='open' ORDER BY FIELD(urgency,'inmediata','alta','media','baja') LIMIT 12");
                $sFind->execute([$proj]);
                $pFinds = $sFind->fetchAll(PDO::FETCH_ASSOC);

                $sTask = $conex->prepare("SELECT priority, title FROM project_tasks WHERE project_name = ? AND status!='done' LIMIT 10");
                $sTask->execute([$proj]);
                $pTasks = $sTask->fetchAll(PDO::FETCH_ASSOC);

                $filesCsv = implode("\n", array_map(fn($f) => $f['path'] . ',' . $f['size_kb'] . 'KB', Schema::listProjectFilesShallow($conex, $proj, $uid, 200)));
                $fichaCtx = "[PROYECTO: {$proj} | Estado: {$pMeta['status']}]\nObjetivo: " . ($pMeta['purpose'] ?: 'Sin definir');
                if ($pFinds) $fichaCtx .= "\n[HALLAZGOS ABIERTOS]:\n" . implode("\n", array_map(fn($x) => "- [{$x['severity']}/{$x['urgency']}] {$x['title']} ({$x['file_path']}:{$x['line_number']})", $pFinds));
                if ($pTasks) $fichaCtx .= "\n[TAREAS PENDIENTES]:\n" . implode("\n", array_map(fn($x) => "- [{$x['priority']}] {$x['title']}", $pTasks));

                $histStmt = $conex->prepare("SELECT sender, message FROM chat_history WHERE user_id = ? AND project_context = ? ORDER BY id DESC LIMIT 6");
                $histStmt->execute([$uid, $proj]);
                $prev = array_reverse($histStmt->fetchAll(PDO::FETCH_ASSOC));

                $voiceHint = $voiceMode ? "\n6) MODO VOZ ACTIVO: Responde en texto natural, directo y breve (máximo 3-4 frases claras para leer en voz alta), poniendo el código únicamente en etiquetas <<<PATCH>>> o <<<FILE>>>." : "";
                $sys = "Eres un Ingeniero Senior de Seguridad y Desarrollo de Software. Idioma: {$L->code}.
REGLAS: 1) NO uses Markdown (ni **, ##, ```). 2) Prioriza detectar errores PHP/JS y vulnerabilidades (SQLi, XSS, CSRF, LFI, RCE).
3) Archivo nuevo completo: <<<FILE:ruta>>>código<<</FILE>>>
4) Parche exacto: <<<PATCH:ruta>>><<<SEARCH>>>original<<<REPLACE>>>nuevo<<</PATCH>>>
5) Herramientas: <<<REQUEST_FILE:ruta/archivo.ext>>> para leer un archivo, <<<SEARCH_TEXT:texto>>> para buscar en el proyecto, <<<CREATE_TASK:titulo|high|descripcion>>> para proponer una tarea." . $voiceHint . $skillText;
                $userMsg = $prompt . "\n\n{$fichaCtx}" . ($codeCtx !== '' ? "\n\n[ACTIVE FILE: {$activeFile}]\n" . mb_substr($codeCtx, 0, 160000) : '') . "\n\n[PROJECT FILES]\n{$filesCsv}";
                session_write_close();
                $t0 = microtime(true);
                try { $res = $aiManager->callChatCascade($uid, $sys, $userMsg, $prev, $model, false); } catch (Throwable $e) { jsonFail($e->getMessage()); }
                $elapsedSec = round(microtime(true) - $t0, 2);
                $ans = $res['answer'];

                $requested = [];
                if (preg_match_all('/<{2,3}REQUEST_FILE:\s*([a-zA-Z0-9_\-\.\/]+)\s*>{2,3}/', $ans, $rm)) {
                    $requested = array_values(array_unique(array_map('trim', $rm[1])));
                    $ans = (string)preg_replace('/<{2,3}REQUEST_FILE:\s*[a-zA-Z0-9_\-\.\/]+\s*>{2,3}/', '', $ans);
                }
                $searches = [];
                if (preg_match_all('/<{2,3}SEARCH_TEXT:\s*([^<>]+?)\s*>{2,3}/', $ans, $sm)) {
                    $searches = array_values(array_unique(array_map('trim', $sm[1])));
                    $ans = (string)preg_replace('/<{2,3}SEARCH_TEXT:\s*[^<>]+?\s*>{2,3}/', '', $ans);
                }
                $proposedTasks = [];
                if (preg_match_all('/<{2,3}CREATE_TASK:\s*([^<>]+?)\s*>{2,3}/', $ans, $tm)) {
                    foreach ($tm[1] as $rawT) {
                        $pts = array_map('trim', explode('|', $rawT, 3));
                        if (!empty($pts[0])) {
                            $proposedTasks[] = ['title' => mb_substr($pts[0], 0, 180), 'priority' => in_array($pts[1] ?? '', ['high','medium','low'], true) ? $pts[1] : 'medium', 'description' => (string)($pts[2] ?? '')];
                        }
                    }
                    $ans = (string)preg_replace('/<{2,3}CREATE_TASK:\s*[^<>]+?\s*>{2,3}/', '', $ans);
                }
                $ghosts = [];
                $fPat = '/<{2,3}FILE:\s*([a-zA-Z0-9_\-\.\/]+)\s*>{2,3}(.*?)(?:<{2,3}\/FILE>{2,3}|(?=<{2,3}(?:FILE|PATCH):)|$)/s';
                if (preg_match_all($fPat, $ans, $fm, PREG_SET_ORDER)) {
                    $stG = $conex->prepare("INSERT INTO ghost_files (user_id, project_name, file_path, content, created_at) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE content = VALUES(content), created_at = NOW()");
                    foreach ($fm as $m) {
                        $gp = trim($m[1]);
                        $gb = rtrim((string)preg_replace('/\s*<{2,3}\s*(\/?\s*FILE\s*)?>{0,3}\s*$/i', '', trim($m[2])));
                        if ($gp !== '' && $gb !== '' && Security::resolveSafeFile($proj, $gp, false)) {
                            $stG->execute([$uid, $proj, $gp, $gb]);
                            $ghosts[] = $gp;
                        }
                    }
                    $ans = (string)preg_replace($fPat, '', $ans);
                }
                $patches = [];
                $pPat = '/<{2,3}PATCH:\s*([a-zA-Z0-9_\-\.\/]+)\s*>{2,3}\s*<{2,3}SEARCH>{2,3}(.*?)<{2,3}REPLACE>{2,3}(.*?)(?:<{2,3}\/?PATCH.*?>{2,3}|(?=<{2,3}PATCH:)|$)/si';
                if (preg_match_all($pPat, $ans, $pm, PREG_SET_ORDER)) {
                    foreach ($pm as $m) {
                        $stxt = trim($m[2], "\r\n");
                        $rtxt = (string)preg_replace('/<{1,3}\/?PATCH.*?$/is', '', trim($m[3], "\r\n"));
                        if ($stxt !== '') $patches[] = ['file' => trim($m[1]), 'search' => $stxt, 'replace' => $rtxt];
                    }
                    $ans = (string)preg_replace($pPat, '', $ans);
                }
                $ans = trim(str_replace(['```php','```javascript','```html','```css','```','**','##'], '', (string)preg_replace('/<{2,3}\/?(?:PATCH|FILE|SEARCH|REPLACE|SEARCH_TEXT|CREATE_TASK).*?>{2,3}/is', '', $ans)));
                $conex->prepare("INSERT INTO chat_history (user_id, project_context, file_context, sender, message, created_at) VALUES (?, ?, ?, 'user', ?, NOW())")->execute([$uid, $proj, $activeFile, $prompt]);
                $conex->prepare("INSERT INTO chat_history (user_id, project_context, file_context, sender, message, created_at) VALUES (?, ?, ?, 'assistant', ?, NOW())")->execute([$uid, $proj, $activeFile, $ans]);
                jsonOk(['response' => $ans, 'used_model' => $res['used_model'], 'elapsed_sec' => $elapsedSec, 'ghosts' => $ghosts, 'patches' => $patches, 'requested_files' => $requested, 'searches' => $searches, 'proposed_tasks' => $proposedTasks]);

            case 'get_chat_history':
                $proj = (string)($_GET['project'] ?? '');
                $file = (string)($_GET['file'] ?? '');
                if (!Security::isValidProjectName($proj)) jsonOk(['messages' => []]);
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ai');
                $st = $conex->prepare("SELECT sender, message FROM chat_history WHERE user_id = ? AND project_context = ? AND (file_context = ? OR file_context IS NULL) ORDER BY id DESC LIMIT 15");
                $st->execute([$uid, $proj, $file]);
                $msgs = array_reverse($st->fetchAll(PDO::FETCH_ASSOC));
                foreach ($msgs as &$m) {
                    $m['message'] = Security::maskSecrets((string)($m['message'] ?? ''));
                }
                unset($m);
                jsonOk(['messages' => $msgs]);

            case 'get_agents_and_skills':
                jsonOk([
                    'agents' => $conex->query("SELECT * FROM ai_agents ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC),
                    'skills' => $conex->query("SELECT * FROM ai_skills ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC),
                ]);

            case 'save_agent':
                Security::requireAdmin();
                $id = (int)($_POST['agent_id'] ?? 0);
                $name = trim((string)($_POST['name'] ?? ''));
                $desc = trim((string)($_POST['description'] ?? ''));
                $scope = in_array($_POST['target_type'] ?? '', ['file','project'], true) ? $_POST['target_type'] : 'project';
                $model = trim((string)($_POST['model_id'] ?? 'auto'));
                $steps = (string)($_POST['steps'] ?? '[]');
                if ($name === '') jsonFail('Name required');
                if ($id > 0) $conex->prepare("UPDATE ai_agents SET name=?, description=?, target_type=?, model_id=?, steps=? WHERE id=?")->execute([$name, $desc, $scope, $model, $steps, $id]);
                else $conex->prepare("INSERT INTO ai_agents (user_id, name, description, target_type, model_id, steps, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())")->execute([$uid, $name, $desc, $scope, $model, $steps]);
                jsonOk(['message' => __('msg.saved')]);

            case 'delete_agent':
                Security::requireAdmin();
                $conex->prepare("DELETE FROM ai_agents WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                jsonOk(['message' => __('msg.deleted')]);

            case 'save_skill':
                Security::requireAdmin();
                $id = (int)($_POST['skill_id'] ?? 0);
                $name = trim((string)($_POST['name'] ?? ''));
                $desc = trim((string)($_POST['description'] ?? ''));
                $refs = trim((string)($_POST['reference_files'] ?? ''));
                $inst = trim((string)($_POST['instructions'] ?? ''));
                if ($name === '' || $inst === '') jsonFail('Name and instructions required');
                if ($id > 0) $conex->prepare("UPDATE ai_skills SET name=?, description=?, instructions=?, reference_files=?, updated_at=NOW() WHERE id=?")->execute([$name, $desc, $inst, $refs, $id]);
                else $conex->prepare("INSERT INTO ai_skills (user_id, name, description, instructions, reference_files, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())")->execute([$uid, $name, $desc, $inst, $refs]);
                jsonOk(['message' => __('msg.saved')]);

            case 'delete_skill':
                Security::requireAdmin();
                $conex->prepare("DELETE FROM ai_skills WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                jsonOk(['message' => __('msg.deleted')]);

            case 'save_keys':
                Security::requireAdmin();
                $cat = $aiManager->getCatalog();
                $syncedAuto = [];
                foreach (array_keys($cat['providers'] ?? []) as $p) {
                    $kDef = trim((string)($_POST["key_{$p}_default"] ?? ''));
                    $kImg = trim((string)($_POST["key_{$p}_image"] ?? ''));
                    $ep   = trim((string)($_POST["endpoint_{$p}"] ?? ''));
                    $ctx  = (int)($_POST["ctx_{$p}"] ?? 0);
                    if ($kDef !== '') {
                        $cat['providers'][$p]['system_keys']['default'] = Security::encrypt($kDef);
                        $syncedAuto[] = $p;
                    }
                    if ($kImg !== '') $cat['providers'][$p]['system_keys']['image'] = Security::encrypt($kImg);
                    if ($ep !== '' && isset($cat['providers'][$p]['endpoint'])) {
                        $cat['providers'][$p]['endpoint'] = rtrim($ep, '/');
                        $syncedAuto[] = $p;
                    }
                    if ($ctx >= 1024 && isset($cat['providers'][$p]['ctx_tokens'])) {
                        $cat['providers'][$p]['ctx_tokens'] = $ctx;
                    }
                }
                $aiManager->saveCatalog($cat);
                foreach (array_unique($syncedAuto) as $sp) {
                    try { $aiManager->syncModelsFromAPI($sp, $uid); } catch (Throwable $e) {}
                }
                jsonOk([
                    'message' => __('msg.saved'),
                    'chat_models' => $aiManager->getModels('chat', true, $uid),
                    'all_models'  => array_merge($aiManager->getModels('chat', false, $uid), $aiManager->getModels('image', false, $uid)),
                    'img_models'  => $aiManager->getModels('image', true, $uid),
                ]);

            case 'delete_provider_key':
                Security::requireAdmin();
                $prov = (string)($_POST['provider'] ?? '');
                $cat = $aiManager->getCatalog();
                if (!isset($cat['providers'][$prov])) jsonFail('Invalid provider');
                $cat['providers'][$prov]['system_keys']['default'] = '';
                if (isset($cat['providers'][$prov]['system_keys']['image'])) $cat['providers'][$prov]['system_keys']['image'] = '';
                $aiManager->saveCatalog($cat);
                $conex->prepare("DELETE FROM ai_models WHERE provider = ?")->execute([$prov]);
                jsonOk([
                    'message' => __('msg.deleted'),
                    'chat_models' => $aiManager->getModels('chat', true, $uid),
                    'all_models'  => array_merge($aiManager->getModels('chat', false, $uid), $aiManager->getModels('image', false, $uid)),
                    'img_models'  => $aiManager->getModels('image', true, $uid),
                ]);

            case 'sync_models':
                Security::requireAdmin();
                $prov = preg_replace('/[^a-z0-9_-]/i', '', (string)($_POST['provider'] ?? 'gemini')) ?: 'gemini';
                $cat  = $aiManager->getCatalog();
                $isLocalReq = !empty($_POST['is_local']) || !empty($cat['providers'][$prov]['is_local']);
                $inlineKey  = trim((string)($_POST['api_key'] ?? ''));
                $inlineImg  = trim((string)($_POST['image_key'] ?? ''));
                $inlineEp   = trim((string)($_POST['endpoint'] ?? ''));
                $inlineCtx  = (int)($_POST['ctx_tokens'] ?? 0);
                $inlineName = trim((string)($_POST['provider_name'] ?? ''));
                $inlineUrl  = trim((string)($_POST['api_url'] ?? ''));
                $initInactive = !empty($_POST['init_inactive']);

                $changed = false;
                if (!isset($cat['providers'][$prov]) && $isLocalReq) {
                    $cat['providers'][$prov] = [
                        'name'        => $inlineName !== '' ? $inlineName : ($prov . ' (IA Local)'),
                        'api_url'     => $inlineUrl !== '' ? $inlineUrl : 'http://127.0.0.1/',
                        'endpoint'    => $inlineEp !== '' ? rtrim($inlineEp, '/') : 'http://127.0.0.1:1234/v1',
                        'ctx_tokens'  => $inlineCtx >= 1024 ? $inlineCtx : 8192,
                        'is_local'    => true,
                        'active'      => true,
                        'system_keys' => ['default' => '']
                    ];
                    $changed = true;
                }
                if ($inlineKey !== '') { $cat['providers'][$prov]['system_keys']['default'] = Security::encrypt($inlineKey); $changed = true; }
                if ($inlineImg !== '') { $cat['providers'][$prov]['system_keys']['image'] = Security::encrypt($inlineImg); $changed = true; }
                if ($inlineEp !== '' && isset($cat['providers'][$prov])) { $cat['providers'][$prov]['endpoint'] = rtrim($inlineEp, '/'); $changed = true; }
                if ($inlineCtx >= 1024 && isset($cat['providers'][$prov])) { $cat['providers'][$prov]['ctx_tokens'] = $inlineCtx; $changed = true; }
                if ($changed) $aiManager->saveCatalog($cat);

                try {
                    if ($initInactive) {
                        $conex->prepare("UPDATE ai_models SET is_active = 0 WHERE provider = ?")->execute([$prov]);
                    }
                    $found = $aiManager->syncModelsFromAPI($prov, $uid, $initInactive ? 0 : 1);
                    jsonOk([
                        'provider' => $prov,
                        'models' => $found,
                        'message' => count($found) . ' modelo(s) sincronizado(s) en ' . $prov,
                        'chat_models' => $aiManager->getModels('chat', true, $uid),
                        'all_models'  => array_merge($aiManager->getModels('chat', false, $uid), $aiManager->getModels('image', false, $uid)),
                        'img_models'  => $aiManager->getModels('image', true, $uid),
                    ]);
                } catch (Throwable $e) { jsonFail($e->getMessage()); }

            case 'refresh_all_models':
                Security::requireAdmin();
                $confs = $aiManager->getConfiguredProviders($uid);
                $total = 0; $errs = [];
                foreach ($confs as $cp) {
                    try { $total += count($aiManager->syncModelsFromAPI($cp, $uid, 1)); }
                    catch (Throwable $e) { $errs[] = "{$cp}: " . $e->getMessage(); }
                }
                jsonOk([
                    'message' => __('set.refresh_done', ['count' => $total]) . (!empty($errs) ? ' | ' . implode('; ', $errs) : ''),
                    'chat_models' => $aiManager->getModels('chat', true, $uid),
                    'all_models'  => array_merge($aiManager->getModels('chat', false, $uid), $aiManager->getModels('image', false, $uid)),
                    'img_models'  => $aiManager->getModels('image', true, $uid),
                ]);

            case 'save_models_priority':
                Security::requireAdmin();
                $items = json_decode((string)($_POST['models_json'] ?? '[]'), true);
                $exclusive = !empty($_POST['exclusive_cascade']);
                if (is_array($items)) {
                    if ($exclusive) $conex->exec("UPDATE ai_models SET is_active = 0");
                    $st = $conex->prepare("UPDATE ai_models SET priority = ?, is_active = ? WHERE provider = ? AND model_id = ?");
                    foreach ($items as $it) {
                        $st->execute([(int)($it['priority'] ?? 10), !empty($it['is_active']) ? 1 : 0, (string)$it['provider'], (string)$it['model_id']]);
                    }
                }
                jsonOk(['message' => __('msg.saved')]);

            case 'set_active_model':
                $conex->prepare("INSERT INTO user_settings (user_id, selected_model, updated_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE selected_model = VALUES(selected_model), updated_at = NOW()")
                      ->execute([$uid, trim((string)($_POST['model_id'] ?? 'auto'))]);
                jsonOk(['message' => __('msg.saved')]);

            case 'upload_lang_pack':
                Security::requireAdmin();
                try { jsonOk(['code' => Lang::installPack((string)($_POST['json'] ?? '')), 'message' => __('msg.saved')]); }
                catch (Throwable $e) { jsonFail($e->getMessage()); }

            case 'set_theme':
                $theme = in_array($_POST['theme'] ?? '', ['dark-blue','dark-emerald','dark-violet','dark-amber','light'], true) ? $_POST['theme'] : 'dark-blue';
                $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
                $conex->prepare("INSERT INTO user_settings (user_id, theme, updated_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE theme = VALUES(theme), updated_at = NOW()")
                      ->execute([$uid, $theme]);
                setcookie('app_theme', $theme, ['expires' => time() + 31536000, 'path' => '/', 'secure' => $isHttps, 'httponly' => true, 'samesite' => 'Lax']);
                jsonOk(['theme' => $theme]);

            default:
                jsonFail('Unknown action');
        }
    }

    private static function handleAiBridge(PDO $conex, array $user): never {
        $uid  = (int)$user['id'];
        $role = (string)$user['role'];
        $rawBody = file_get_contents('php://input');
        $jsonIn = $rawBody ? json_decode($rawBody, true) : null;
        $in = is_array($jsonIn) ? array_merge($_GET, $_POST, $jsonIn) : array_merge($_GET, $_POST);
        $op = (string)($in['op'] ?? 'capabilities');
        $proj = (string)($in['project'] ?? '');

        switch ($op) {
            case 'capabilities':
                jsonOk([
                    'bridge' => 'DevonMux AI & Automation Bridge',
                    'auth' => 'Header: Authorization: Bearer dmx_...',
                    'operations' => [
                        'capabilities' => ['method' => 'GET', 'desc' => 'List available operations and schemas'],
                        'list_projects' => ['method' => 'GET', 'desc' => 'List accessible projects and RO/RW flags'],
                        'list_files' => ['method' => 'GET', 'params' => ['project'], 'desc' => 'List files and directories'],
                        'read_file' => ['method' => 'GET', 'params' => ['project', 'file'], 'desc' => 'Read file content safely'],
                        'search_text' => ['method' => 'GET|POST', 'params' => ['project', 'query', 'case_sensitive?'], 'desc' => 'Grep inside project files'],
                        'get_findings' => ['method' => 'GET', 'params' => ['project'], 'desc' => 'List audit findings'],
                        'get_tasks' => ['method' => 'GET', 'params' => ['project'], 'desc' => 'List project tasks'],
                        'run_audit' => ['method' => 'POST', 'params' => ['project'], 'desc' => 'Run static syntax & OWASP audit'],
                        'save_task' => ['method' => 'POST', 'params' => ['project', 'title', 'description?', 'priority?'], 'desc' => 'Create task'],
                        'propose_ghost' => ['method' => 'POST', 'params' => ['project', 'file', 'content'], 'desc' => 'Save non-destructive ghost draft in DB'],
                        'apply_patch' => ['method' => 'POST', 'params' => ['project', 'file', 'search', 'replace', 'notes?'], 'desc' => 'Apply exact search/replace patch with .bak backup'],
                    ],
                ]);
            case 'list_projects':
                jsonOk(['projects' => array_values(Schema::scanProjectsFast($conex, $uid, $role))]);
            case 'list_files':
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
                jsonOk(['files' => Schema::listProjectFilesShallow($conex, $proj, $uid, 2000), 'dirs' => Schema::listProjectDirsShallow($proj, 500)]);
            case 'read_file':
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
                $res = Security::resolveSafeFile($proj, (string)($in['file'] ?? ''), true);
                if (!$res) jsonFail('File inaccessible');
                if (filesize($res['full']) > 1_500_000) jsonFail('File too large');
                jsonOk(['path' => $res['rel'], 'content' => (string)@file_get_contents($res['full'])]);
            case 'search_text':
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
                $q = trim((string)($in['query'] ?? ''));
                if (mb_strlen($q) < 2) jsonFail('Query too short');
                jsonOk(['matches' => EnterpriseAutoExplorer::searchInProjectFiles($proj, $q, !empty($in['case_sensitive']), 250)]);
            case 'get_findings':
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'read');
                $s = $conex->prepare("SELECT id, severity, urgency, finding_type, file_path, line_number, title, description, status FROM audit_findings WHERE project_name = ? ORDER BY id DESC LIMIT 200");
                $s->execute([$proj]);
                jsonOk(['findings' => $s->fetchAll(PDO::FETCH_ASSOC)]);
            case 'get_tasks':
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'read');
                $s = $conex->prepare("SELECT id, title, description, task_type, priority, status, due_date FROM project_tasks WHERE project_name = ? ORDER BY id DESC LIMIT 200");
                $s->execute([$proj]);
                jsonOk(['tasks' => $s->fetchAll(PDO::FETCH_ASSOC)]);
            case 'run_audit':
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'audit');
                jsonOk(EnterpriseAutoExplorer::exploreAndAuditProject($conex, $proj, 'AI Bridge', true, true));
            case 'save_task':
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                $title = trim((string)($in['title'] ?? ''));
                if ($title === '') jsonFail('Title required');
                $prio = in_array($in['priority'] ?? '', ['high','medium','low'], true) ? $in['priority'] : 'medium';
                $conex->prepare("INSERT INTO project_tasks (project_name, title, description, task_type, priority, status, created_at, updated_at) VALUES (?, ?, ?, 'improve', ?, 'pending', NOW(), NOW())")->execute([$proj, mb_substr($title, 0, 195), Security::maskSecrets((string)($in['description'] ?? '')), $prio]);
                jsonOk(['message' => 'Task created']);
            case 'propose_ghost':
                if (!Security::isValidProjectName($proj)) jsonFail('Invalid project');
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'ide');
                $file = (string)($in['file'] ?? ''); $content = (string)($in['content'] ?? '');
                if (!Security::resolveSafeFile($proj, $file, false) || $content === '') jsonFail('Invalid ghost path or empty content');
                $conex->prepare("INSERT INTO ghost_files (user_id, project_name, file_path, content, created_at) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE content = VALUES(content), created_at = NOW()")->execute([$uid, $proj, $file, $content]);
                jsonOk(['ghost' => $file, 'message' => 'Ghost draft saved']);
            case 'apply_patch':
                Security::requireProjectAccess($conex, $proj, $uid, $role, 'edit');
                Security::requireWritableProject($proj);
                $res = Security::resolveSafeFile($proj, (string)($in['file'] ?? ''), true);
                if (!$res) jsonFail('File not found');
                $search = str_replace(["\r\n", "\r"], "\n", (string)($in['search'] ?? ''));
                $replace = str_replace(["\r\n", "\r"], "\n", (string)($in['replace'] ?? ''));
                if ($search === '') jsonFail('Search block required');
                $raw = str_replace(["\r\n", "\r"], "\n", (string)@file_get_contents($res['full']));
                $pos = strpos($raw, $search);
                if ($pos === false) jsonFail('Search block not found in target file');
                if (!is_dir(BACKUPS_DIR)) @mkdir(BACKUPS_DIR, 0755, true);
                $bakName = $proj . '_' . str_replace('/', '_', $res['rel']) . '_BRIDGE_' . date('Ymd_His') . '.bak';
                @copy($res['full'], BACKUPS_DIR . '/' . $bakName);
                $updated = substr($raw, 0, $pos) . $replace . substr($raw, $pos + strlen($search));
                if (@file_put_contents($res['full'], $updated) === false) jsonFail('Write error');
                $conex->prepare("INSERT INTO changelog (project_name, file_path, user_id, action_type, description, backup_path, created_at) VALUES (?, ?, ?, 'AI_BRIDGE_PATCH', ?, ?, NOW())")->execute([$proj, $res['rel'], $uid, trim((string)($in['notes'] ?? 'Patch via AI Bridge')), $bakName]);
                jsonOk(['file' => $res['rel'], 'backup' => $bakName, 'message' => 'Patch applied']);
            default:
                jsonFail('Unknown ai_bridge operation');
        }
    }
}

<?php
declare(strict_types=1);

final class Security {
    private static string $legacyCipher = 'AES-256-CBC';

    private static function getKey(): string {
        if (defined('APP_ENC_KEY') && APP_ENC_KEY !== '') {
            return hash('sha256', (string)APP_ENC_KEY, true);
        }
        throw new RuntimeException('APP_ENC_KEY missing in config.php');
    }

    public static function encrypt(string $data): string {
        if ($data === '') return '';
        if (in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
            $iv = random_bytes(12);
            $tag = '';
            $enc = openssl_encrypt($data, 'aes-256-gcm', self::getKey(), OPENSSL_RAW_DATA, $iv, $tag);
            if ($enc !== false && $tag !== '') {
                return 'gcm::' . base64_encode($iv) . '::' . base64_encode($tag) . '::' . base64_encode($enc);
            }
        }
        $iv = random_bytes(openssl_cipher_iv_length(self::$legacyCipher));
        $enc = openssl_encrypt($data, self::$legacyCipher, self::getKey(), 0, $iv);
        return base64_encode($enc . '::' . $iv);
    }

    public static function decrypt(string $data): string {
        if ($data === '') return '';
        if (str_starts_with($data, 'gcm::')) {
            $parts = explode('::', $data, 4);
            if (count($parts) !== 4) return '';
            $iv  = base64_decode($parts[1], true);
            $tag = base64_decode($parts[2], true);
            $enc = base64_decode($parts[3], true);
            if ($iv === false || $tag === false || $enc === false) return '';
            $dec = openssl_decrypt($enc, 'aes-256-gcm', self::getKey(), OPENSSL_RAW_DATA, $iv, $tag);
            return $dec === false ? '' : (string)$dec;
        }
        $raw = base64_decode($data, true);
        if ($raw === false) return '';
        $parts = explode('::', $raw, 2);
        if (count($parts) !== 2) return '';
        $dec = openssl_decrypt($parts[0], self::$legacyCipher, self::getKey(), 0, $parts[1]);
        return $dec === false ? '' : (string)$dec;
    }

    public static function maskSecrets(string $s): string {
        if ($s === '') return '';
        $names = '(?:[A-Za-z0-9_$-]*(?:password|passwd|pwd|pass|api[_-]?key|apikey|secret|token|clave|credential|auth|enc_key|db_pass)[A-Za-z0-9_$-]*)';
        $s = (string)preg_replace('/(' . $names . '["\'\]]*\s*(?:=>|=|:)\s*["\'])([^"\']{3,})(["\'])/i', '$1********$3', $s);
        $s = (string)preg_replace('/(define\s*\(\s*[\'"][A-Z0-9_]*(?:PASS|KEY|SECRET|TOKEN)[A-Z0-9_]*[\'"]\s*,\s*[\'"])([^\'"]{3,})([\'"]\s*\))/i', '$1********$3', $s);
        $s = (string)preg_replace('/(Bearer\s+)[A-Za-z0-9._~+\/-]{8,}/', '$1********', $s);
        $s = (string)preg_replace('/\b(sk-[A-Za-z0-9_-]{10,}|AIza[A-Za-z0-9_-]{10,}|ghp_[A-Za-z0-9]{10,}|xox[baprs]-[A-Za-z0-9-]{10,})\b/', '********', $s);
        $s = (string)preg_replace('/((?:password|passwd|pwd|api[_-]?key|secret|token)\s*=\s*)([^\s;"\'&]{3,})/i', '$1********', $s);
        return $s;
    }

    public static function e(string|int|float|null $val): string {
        return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
    }

    public static function getClientIP(): string {
        return (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public static function requireCsrf(): void {
        $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
        if ($token === '' || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
            jsonFail('CSRF validation failed', 403);
        }
    }

    public static function requireAuth(): void {
        $role = (string)($_SESSION['user']['role'] ?? '');
        if (empty($_SESSION['user']) || !in_array($role, ['admin', 'manager', 'developer', 'auditor'], true)) {
            jsonFail('Unauthorized', 403);
        }
    }

    public static function requireAdmin(): void {
        if (empty($_SESSION['user']) || (($_SESSION['user']['role'] ?? '') !== 'admin')) {
            jsonFail('Forbidden: admin required', 403);
        }
    }

    public static function authenticateApiToken(PDO $db): ?array {
        $hdr = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($hdr === '' && function_exists('apache_request_headers')) {
            $all = apache_request_headers();
            $hdr = (string)($all['Authorization'] ?? $all['authorization'] ?? '');
        }
        if (!preg_match('/^Bearer\s+(dmx_[A-Za-z0-9]{20,})$/i', trim($hdr), $m)) {
            return null;
        }
        $hash = hash('sha256', $m[1]);
        $st = $db->prepare("SELECT t.id AS token_id, u.id, u.email, u.role FROM api_tokens t INNER JOIN users u ON u.id = t.user_id WHERE t.token_hash = ? AND u.role IN ('admin','manager','developer','auditor') LIMIT 1");
        $st->execute([$hash]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $db->prepare("UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?")->execute([(int)$row['token_id']]);
        return ['id' => (int)$row['id'], 'email' => (string)$row['email'], 'role' => (string)$row['role'], 'via_token' => true];
    }

    public static function getProjectAccess(PDO $db, string $proj, int $userId, string $role): ?array {
        if ($role === 'admin') {
            return ['can_edit_code' => 1, 'can_run_audit' => 1, 'can_use_ide' => 1, 'can_use_ai' => 1, 'allowed_agent_ids' => '*'];
        }
        $st = $db->prepare("SELECT can_edit_code, can_run_audit, can_use_ide, can_use_ai, allowed_agent_ids FROM user_project_access WHERE user_id = ? AND project_name = ? LIMIT 1");
        $st->execute([$userId, $proj]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function requireProjectAccess(PDO $db, string $proj, int $userId, string $role, string $perm = 'read'): array {
        $acc = self::getProjectAccess($db, $proj, $userId, $role);
        if (!$acc) jsonFail('Access denied for this folder', 403);
        if ($perm === 'edit' && ($role === 'auditor' || empty($acc['can_edit_code']))) {
            jsonFail('Read-only permission on this folder', 403);
        }
        if ($perm === 'audit' && empty($acc['can_run_audit'])) {
            jsonFail('Audit permission denied on this folder', 403);
        }
        if ($perm === 'ide' && empty($acc['can_use_ide'])) {
            jsonFail('IDE access restricted on this folder', 403);
        }
        if ($perm === 'ai' && empty($acc['can_use_ai'])) {
            jsonFail('AI access restricted on this folder', 403);
        }
        return $acc;
    }

    public static function requireProjectAccessByRecord(PDO $db, string $table, int $id, int $userId, string $role, string $perm = 'edit'): string {
        if ($id <= 0 || !in_array($table, ['audit_findings', 'project_tasks', 'changelog'], true)) {
            jsonFail('Invalid record', 400);
        }
        $st = $db->prepare("SELECT project_name FROM `{$table}` WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $proj = (string)$st->fetchColumn();
        if ($proj === '' || !self::isValidProjectName($proj)) {
            jsonFail('Record or project not found', 404);
        }
        self::requireProjectAccess($db, $proj, $userId, $role, $perm);
        return $proj;
    }

    public static function isInsideConnector(string $path): bool {
        return false; // Permite auditar la carpeta propia de DevonMux como proyecto si se registra
    }

    public static function isAdminPath(string $path): bool {
        $norm = rtrim(str_replace('\\', '/', realpath($path) ?: $path), '/');
        return $norm === ADMIN_PATH_NORM || str_starts_with($norm, ADMIN_PATH_NORM . '/');
    }

    public static function getRegisteredProject(string $proj, bool $fresh = false): ?array {
        global $conex;
        static $cache = [];
        if ($fresh) $cache = [];
        if ($proj === '' || !isset($conex) || !($conex instanceof PDO)) return null;
        if (isset($cache[$proj])) return $cache[$proj];
        try {
            $st = $conex->prepare("SELECT project_name, folder_path, read_only FROM registered_projects WHERE project_name = ? LIMIT 1");
            $st->execute([$proj]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row || !is_dir((string)$row['folder_path'])) {
                return null;
            }
            $real = realpath((string)$row['folder_path']) ?: (string)$row['folder_path'];
            $cache[$proj] = ['name' => $row['project_name'], 'path' => $real, 'read_only' => !empty($row['read_only'])];
            return $cache[$proj];
        } catch (Throwable $e) {
            return null;
        }
    }

    public static function requireWritableProject(string $proj): array {
        $info = self::getRegisteredProject($proj);
        if (!$info) jsonFail('Project not registered', 404);
        if ($info['read_only']) {
            jsonFail(__('msg.readonly_blocked'), 403);
        }
        return $info;
    }

    public static function isValidProjectName(string $proj): bool {
        return self::getRegisteredProject($proj) !== null;
    }

    public static function resolveSafeFile(string $proj, string $relFile, bool $mustExist = true): ?array {
        $projInfo = self::getRegisteredProject($proj);
        if (!$projInfo) return null;
        $relFile = str_replace(['\\', "\0"], ['/', ''], trim($relFile));
        $relFile = ltrim($relFile, '/');
        if ($relFile === '') return null;

        $parts = explode('/', $relFile);
        $blockedNames = ['config.php', '.env', '.env.local', '.env.production', '.htaccess', '.htpasswd', 'ai_catalog.json', 'ia-panel.json'];
        $blockedDirs  = ['.git', '.svn', '_backups'];
        foreach ($parts as $p) {
            if ($p === '' || $p === '.' || $p === '..' || in_array(strtolower($p), $blockedDirs, true)) return null;
        }
        if (in_array(strtolower(end($parts)), $blockedNames, true)) return null;

        $base = rtrim($projInfo['path'], '/\\');
        $prefix = ($base === '' || $base === '/' || $base === '\\') ? DIRECTORY_SEPARATOR : $base . DIRECTORY_SEPARATOR;

        $targetRaw = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relFile);

        if ($mustExist) {
            if (!is_file($targetRaw)) return null;
            $fullReal = realpath($targetRaw);
            if ($fullReal === false || !str_starts_with($fullReal, $prefix)) return null;
            return ['base' => $projInfo['path'], 'full' => $fullReal, 'rel' => $relFile];
        }

        if (file_exists($targetRaw)) {
            $fullReal = realpath($targetRaw);
            if ($fullReal === false || !str_starts_with($fullReal, $prefix)) return null;
            return ['base' => $projInfo['path'], 'full' => $fullReal, 'rel' => $relFile];
        }

        $probe = dirname($targetRaw);
        while ($probe !== '' && !file_exists($probe)) {
            $next = dirname($probe);
            if ($next === $probe) break;
            $probe = $next;
        }
        $probeReal = realpath($probe);
        if ($probeReal === false) return null;
        if ($probeReal !== $base && !str_starts_with($probeReal . DIRECTORY_SEPARATOR, $prefix)) {
            return null;
        }

        return ['base' => $projInfo['path'], 'full' => $targetRaw, 'rel' => $relFile];
    }

    public static function resolveSafeDir(string $proj, string $relDir): ?array {
        $projInfo = self::getRegisteredProject($proj);
        if (!$projInfo) return null;
        $relDir = trim(str_replace(['\\', "\0"], ['/', ''], $relDir), '/ ');
        if ($relDir === '') return null;

        $parts = explode('/', $relDir);
        $blockedDirs = ['.git', '.svn', '_backups'];
        foreach ($parts as $p) {
            if ($p === '' || $p === '.' || $p === '..' || in_array(strtolower($p), $blockedDirs, true)) return null;
        }

        $base = rtrim($projInfo['path'], '/\\');
        $prefix = ($base === '' || $base === '/' || $base === '\\') ? DIRECTORY_SEPARATOR : $base . DIRECTORY_SEPARATOR;
        $targetRaw = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relDir);

        $probe = $targetRaw;
        while ($probe !== '' && !file_exists($probe)) {
            $next = dirname($probe);
            if ($next === $probe) break;
            $probe = $next;
        }
        $probeReal = realpath($probe);
        if ($probeReal === false) return null;
        if ($probeReal !== $base && !str_starts_with($probeReal . DIRECTORY_SEPARATOR, $prefix)) {
            return null;
        }

        return ['base' => $projInfo['path'], 'full' => $targetRaw, 'rel' => $relDir];
    }
}

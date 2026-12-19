<?php
/**
 * DevonMux · Connector Enterprise (Modular Bootstrap)
 */
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);
ini_set('max_execution_time', '300');
set_time_limit(300);
ini_set('log_errors', '1');
date_default_timezone_set('Europe/Madrid');

$empresa  = 'DevonMux';
$logotipo = 'assets/images/logo.png';

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
    session_name('CONNECTORSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function detectWebRoot(): string {
    $dirNorm = str_replace('\\', '/', __DIR__);

    foreach (['/htdocs', '/public_html', '/httpdocs', '/wwwroot'] as $marker) {
        $pos = stripos($dirNorm, $marker);
        if ($pos !== false) {
            $end = $pos + strlen($marker);
            if ($end === strlen($dirNorm) || $dirNorm[$end] === '/') {
                $candidate = substr($dirNorm, 0, $end);
                if (is_dir($candidate)) return $candidate;
            }
        }
    }

    $docRoot = str_replace('\\', '/', rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\'));
    if ($docRoot !== '' && is_dir($docRoot)) {
        $realDoc = realpath($docRoot);
        $realDir = realpath(__DIR__);
        if ($realDoc !== false && $realDir !== false) {
            $docPrefix = rtrim(str_replace('\\', '/', $realDoc), '/') . '/';
            $dirStr    = rtrim(str_replace('\\', '/', $realDir), '/') . '/';
            if (str_starts_with($dirStr, $docPrefix)) {
                return rtrim(str_replace('\\', '/', $realDoc), '/');
            }
        }
        return $docRoot;
    }

    $posWww = stripos($dirNorm, '/www');
    if ($posWww !== false) {
        $end = $posWww + 4;
        if ($end === strlen($dirNorm) || $dirNorm[$end] === '/') {
            $candidate = substr($dirNorm, 0, $end);
            if (is_dir($candidate)) return $candidate;
        }
    }

    return dirname(__DIR__);
}

define('ADMIN_PATH', __DIR__);
define('ADMIN_PATH_NORM', rtrim(str_replace('\\', '/', realpath(__DIR__) ?: __DIR__), '/'));
define('CONNECTOR_DIR_NAME', basename(__DIR__));
define('PROJECTS_ROOT', detectWebRoot());
define('CONFIG_FILE', ADMIN_PATH . '/config.php');
define('CATALOG_FILE', ADMIN_PATH . '/config/ai_catalog.json');
define('BACKUPS_DIR', ADMIN_PATH . '/_backups');
define('LANG_DIR', ADMIN_PATH . '/lang');

require_once ADMIN_PATH . '/src/Helpers.php';
require_once ADMIN_PATH . '/src/Security.php';
require_once ADMIN_PATH . '/src/Schema.php';
require_once ADMIN_PATH . '/src/AIConfigManager.php';
require_once ADMIN_PATH . '/src/AutoExplorer.php';
require_once ADMIN_PATH . '/src/Installer.php';
require_once ADMIN_PATH . '/src/ApiRouter.php';

dmxStartOutputMasker();

$configNeedsInstall = !is_file(CONFIG_FILE);
if (!$configNeedsInstall) {
    $cfgRaw = (string)@file_get_contents(CONFIG_FILE);
    if (preg_match("/define\s*\(\s*'DB_NAME'\s*,\s*''\s*\)/", $cfgRaw) || preg_match("/define\s*\(\s*'APP_ENC_KEY'\s*,\s*''\s*\)/", $cfgRaw)) {
        $configNeedsInstall = true;
    }
}
if ($configNeedsInstall) {
    Installer::handleInstallationProcess($empresa, $logotipo);
    exit;
}

require_once CONFIG_FILE;
if (!isset($conex) || !($conex instanceof PDO)) {
    die('Critical SQL connection error in config.php');
}

Schema::ensureDatabaseSchema($conex);
$aiManager = new AIConfigManager($conex, CATALOG_FILE);

$availLangCodes = array_column(Lang::available(), 'code');
$dbUserLang = '';
if (!empty($_SESSION['user']['id'])) {
    try {
        $stL = $conex->prepare("SELECT lang FROM user_settings WHERE user_id = ? LIMIT 1");
        $stL->execute([(int)$_SESSION['user']['id']]);
        $dbUserLang = (string)($stL->fetchColumn() ?: '');
    } catch (Throwable $e) {}
}

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
$langCode = (string)($_GET['lang'] ?? $_COOKIE['devonmux_lang'] ?? ($dbUserLang !== '' ? $dbUserLang : 'es'));
if (!in_array($langCode, $availLangCodes, true)) $langCode = 'es';

if (isset($_GET['lang'])) {
    if (!headers_sent()) {
        setcookie('devonmux_lang', $langCode, ['expires' => time() + 31536000, 'path' => '/', 'secure' => $isHttps, 'httponly' => true, 'samesite' => 'Lax']);
    }
    if (!empty($_SESSION['user']['id'])) {
        try {
            $conex->prepare("INSERT INTO user_settings (user_id, lang, updated_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE lang = VALUES(lang), updated_at = NOW()")
                  ->execute([(int)$_SESSION['user']['id'], $langCode]);
        } catch (Throwable $e) {}
    }
} elseif (!isset($_COOKIE['devonmux_lang']) && $dbUserLang !== '' && in_array($dbUserLang, $availLangCodes, true)) {
    $langCode = $dbUserLang;
    if (!headers_sent()) {
        setcookie('devonmux_lang', $langCode, ['expires' => time() + 31536000, 'path' => '/', 'secure' => $isHttps, 'httponly' => true, 'samesite' => 'Lax']);
    }
}

$L = new Lang($langCode);

if (!empty($_SESSION['user']) && !in_array((string)($_SESSION['user']['role'] ?? ''), ['admin', 'manager', 'developer', 'auditor'], true)) {
    $_SESSION = [];
    session_destroy();
}

$authMessage = '';
$authStatus  = '';
$clientIP    = Security::getClientIP();

try {
    $stmtIP = $conex->prepare("SELECT attempts, blocked_until FROM login_attempts WHERE ip = ?");
    $stmtIP->execute([$clientIP]);
    if ($ipRec = $stmtIP->fetch(PDO::FETCH_ASSOC)) {
        if (!empty($ipRec['blocked_until'])) {
            $until = strtotime($ipRec['blocked_until']);
            if (time() < $until) {
                Installer::renderFullAuthScreen($empresa, $logotipo, __('auth.blocked', ['min' => (int)ceil(($until - time()) / 60)]), 'error');
                exit;
            }
            $conex->prepare("DELETE FROM login_attempts WHERE ip = ?")->execute([$clientIP]);
        }
    }
} catch (Throwable $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['auth_action'])) {
    if (!hash_equals((string)$_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $authMessage = __('auth.csrf_error');
        $authStatus  = 'error';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $pwd   = (string)($_POST['password'] ?? '');
        $stmt  = $conex->prepare("SELECT * FROM users WHERE email = ? AND role IN ('admin','manager','developer','auditor') LIMIT 1");
        $stmt->execute([$email]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($u && password_verify($pwd, $u['password'])) {
            $conex->prepare("DELETE FROM login_attempts WHERE ip = ?")->execute([$clientIP]);
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int)$u['id'], 'email' => $u['email'], 'role' => $u['role']];
            try {
                $stUL = $conex->prepare("SELECT lang FROM user_settings WHERE user_id = ? LIMIT 1");
                $stUL->execute([(int)$u['id']]);
                $uLang = (string)($stUL->fetchColumn() ?: '');
                if ($uLang !== '' && in_array($uLang, $availLangCodes, true)) {
                    setcookie('devonmux_lang', $uLang, ['expires' => time() + 31536000, 'path' => '/', 'secure' => $isHttps, 'httponly' => true, 'samesite' => 'Lax']);
                }
            } catch (Throwable $e) {}
            header('Location: index.php');
            exit;
        }

        $now = date('Y-m-d H:i:s');
        $chk = $conex->prepare("SELECT attempts, last_attempt FROM login_attempts WHERE ip = ?");
        $chk->execute([$clientIP]);
        $att = $chk->fetch(PDO::FETCH_ASSOC);
        if ($att && (time() - strtotime($att['last_attempt'])) <= 1800) {
            $newAtt = (int)$att['attempts'] + 1;
            $block  = ($newAtt >= 5) ? date('Y-m-d H:i:s', time() + 1800) : null;
            $conex->prepare("UPDATE login_attempts SET attempts = ?, last_attempt = ?, blocked_until = ? WHERE ip = ?")->execute([$newAtt, $now, $block, $clientIP]);
        } else {
            $newAtt = 1;
            $conex->prepare("REPLACE INTO login_attempts (ip, attempts, last_attempt, blocked_until) VALUES (?, 1, ?, NULL)")->execute([$clientIP, $now]);
        }
        $left = max(0, 5 - $newAtt);
        $authMessage = $left === 0 ? __('auth.blocked', ['min' => 30]) : __('auth.bad_creds', ['left' => $left]);
        $authStatus  = 'error';
    }
}

if (isset($_GET['action'])) {
    ApiRouter::handle($conex, $aiManager, $L);
    exit;
}

if (empty($_SESSION['user'])) {
    Installer::renderFullAuthScreen($empresa, $logotipo, $authMessage, $authStatus);
    exit;
}

if (isset($_GET['setup_step']) && (($_SESSION['user']['role'] ?? '') === 'admin')) {
    $step = (int)$_GET['setup_step'];
    if ($step === 2) {
        Installer::renderSetupStep2($empresa, $logotipo, $aiManager, $L);
        exit;
    }
    if ($step === 3) {
        Installer::renderSetupStep3($empresa, $logotipo, $L);
        exit;
    }
}

$uid      = (int)$_SESSION['user']['id'];
$userRole = (string)($_SESSION['user']['role'] ?? 'developer');
$isAdmin  = ($userRole === 'admin');
$projects = Schema::scanProjectsFast($conex, $uid, $userRole);
$activeProject = (string)($_GET['project'] ?? array_key_first($projects) ?? '');
if ($activeProject !== '' && !Security::isValidProjectName($activeProject)) {
    $activeProject = (string)(array_key_first($projects) ?? '');
}
$activeFile = $activeProject !== '' ? (string)($projects[$activeProject]['main_file'] ?? '') : '';

$theme = $_COOKIE['app_theme'] ?? 'dark-blue';
$selectedModel = 'auto';
try {
    $st = $conex->prepare("SELECT theme, selected_model FROM user_settings WHERE user_id = ?");
    $st->execute([$uid]);
    if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
        $theme = $_COOKIE['app_theme'] ?? ($row['theme'] ?: 'dark-blue');
        $selectedModel = $row['selected_model'] ?: 'auto';
    }
} catch (Throwable $e) {}

$chatModels  = $aiManager->getModels('chat', true, $uid);
$allChatMods = $aiManager->getModels('chat', false, $uid);
$imgModels   = $aiManager->getModels('image', true, $uid);
$allImgMods  = $aiManager->getModels('image', false, $uid);
$catalog     = $aiManager->getCatalog();
$skillsList  = $conex->query("SELECT id, name FROM ai_skills ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$agentsList  = $conex->query("SELECT * FROM ai_agents ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$availLangs  = Lang::available();
$backupsCount = count(glob(BACKUPS_DIR . '/*.bak') ?: []);

$totalFilesReg = 0;
$openRisksTotal = 0;
$pendTasksTotal = 0;
foreach ($projects as $p) {
    $totalFilesReg  += (int)$p['files_count'];
    $openRisksTotal += (int)$p['risks'];
    $pendTasksTotal += (int)$p['tasks'];
}
$activeModelsTotal = count($chatModels) + count($imgModels);
$needsInitialAutoExplore = ($isAdmin && $totalFilesReg === 0 && count($projects) > 0 && empty($_GET['guided_tour']));
$startGuidedTour = !empty($_GET['guided_tour']);

require ADMIN_PATH . '/templates/workspace.php';

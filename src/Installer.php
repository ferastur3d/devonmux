<?php
declare(strict_types=1);

final class Installer {
    public static function detectLocalMysqlInfo(): array {
        $info = ['detected' => false, 'stack' => '', 'ini_path' => '', 'host' => '127.0.0.1', 'port' => 3306, 'user' => 'root', 'pass' => '', 'bind_local' => false, 'root_nopass' => false];
        $candidates = [
            'XAMPP' => [dirname(PROJECTS_ROOT) . '/mysql/bin/my.ini', 'C:/xampp/mysql/bin/my.ini', '/opt/lampp/etc/my.cnf', '/Applications/XAMPP/xamppfiles/etc/my.cnf'],
            'MAMP'  => ['/Applications/MAMP/conf/my.cnf', 'C:/MAMP/conf/my.cnf'],
            'MySQL' => ['/etc/mysql/my.cnf', '/etc/my.cnf'],
        ];
        foreach ($candidates as $stack => $paths) {
            foreach ($paths as $p) {
                if (is_file($p) && is_readable($p)) {
                    $info['detected'] = true;
                    $info['stack'] = $stack;
                    $info['ini_path'] = str_replace('\\', '/', $p);
                    $raw = (string)@file_get_contents($p);
                    if (preg_match('/^\s*port\s*=\s*(\d+)/mi', $raw, $m)) $info['port'] = (int)$m[1];
                    if (preg_match('/^\s*password\s*=\s*["\']?([^"\'\r\n#]+)["\']?/mi', $raw, $m)) $info['pass'] = trim($m[1]);
                    if (preg_match('/^\s*bind-address\s*=\s*["\']?(127\.0\.0\.1|localhost)["\']?/mi', $raw)) $info['bind_local'] = true;
                    break 2;
                }
            }
        }
        try {
            new PDO("mysql:host=127.0.0.1;port={$info['port']};charset=utf8mb4", 'root', $info['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 2]);
            $info['detected'] = true;
            if ($info['stack'] === '') $info['stack'] = 'Local MySQL';
            $info['root_nopass'] = ($info['pass'] === '');
        } catch (Throwable $e) {}
        return $info;
    }

    public static function handleInstallationProcess(string $empresa, string $logotipo): void {
        $availLangs = Lang::available();
        $availCodes = array_column($availLangs, 'code');
        $explicitLang = isset($_GET['lang']) && in_array((string)$_GET['lang'], $availCodes, true);
        $reqLang = (string)($_GET['lang'] ?? $_POST['install_lang'] ?? $_COOKIE['devonmux_lang'] ?? '');
        $needsLangPopup = (!$explicitLang && $_SERVER['REQUEST_METHOD'] !== 'POST');
        $curLangCode = in_array($reqLang, $availCodes, true) ? $reqLang : 'es';
        if ($explicitLang && !headers_sent()) {
            setcookie('devonmux_lang', $curLangCode, ['expires' => time() + 31536000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        }
        $L = new Lang($curLangCode);

        $local = self::detectLocalMysqlInfo();
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $curPath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
        $curUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1') . ($curPath !== '' ? $curPath : '') . '/';
        $suggestedAppPass = bin2hex(random_bytes(8));
        $err = '';
        $showFormDirect = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_install']));

        if ($showFormDirect) {
            if (!hash_equals((string)$_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
                $err = $L->t('auth.csrf_error');
            } else {
                $dbHost = trim((string)($_POST['db_host'] ?? '127.0.0.1'));
                $dbPort = max(1, (int)($_POST['db_port'] ?? 3306));
                $dbName = preg_replace('/[^a-zA-Z0-9_]/', '', trim((string)($_POST['db_name'] ?? 'devonmux_db'))) ?: 'devonmux_db';
                $dbUser = trim((string)($_POST['db_user'] ?? 'root'));
                $dbPass = (string)($_POST['db_pass'] ?? '');
                $createAppUser = !empty($_POST['create_app_user']);
                $appDbUser = preg_replace('/[^a-zA-Z0-9_]/', '', trim((string)($_POST['app_db_user'] ?? 'devonmux_app'))) ?: 'devonmux_app';
                $appDbPass = (string)($_POST['app_db_pass'] ?? '');
                $protectRoot = !empty($_POST['protect_root']);
                $newRootPass = (string)($_POST['new_root_pass'] ?? '');
                $adminEmail = trim((string)($_POST['admin_email'] ?? ''));
                $adminPass  = (string)($_POST['admin_pass'] ?? '');
                $installLang = in_array((string)($_POST['install_lang'] ?? ''), $availCodes, true) ? (string)$_POST['install_lang'] : $curLangCode;

                try {
                    if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) throw new RuntimeException($L->t('install.err_email'));
                    if (strlen($adminPass) < 6) throw new RuntimeException($L->t('install.err_pass'));

                    $pdoRoot = new PDO("mysql:host={$dbHost};port={$dbPort};charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    $pdoRoot->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

                    $finalUser = $dbUser;
                    $finalPass = $dbPass;

                    if ($createAppUser) {
                        if (strlen($appDbPass) < 6) throw new RuntimeException($L->t('install.err_pass'));
                        $qPass = $pdoRoot->quote($appDbPass);
                        foreach (['127.0.0.1', 'localhost'] as $h) {
                            $pdoRoot->exec("CREATE USER IF NOT EXISTS '{$appDbUser}'@'{$h}' IDENTIFIED BY {$qPass}");
                            $pdoRoot->exec("ALTER USER '{$appDbUser}'@'{$h}' IDENTIFIED BY {$qPass}");
                            $pdoRoot->exec("GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$appDbUser}'@'{$h}'");
                        }
                        $pdoRoot->exec("FLUSH PRIVILEGES");
                        $finalUser = $appDbUser;
                        $finalPass = $appDbPass;
                    }

                    if ($protectRoot && $newRootPass !== '') {
                        if (strlen($newRootPass) < 6) throw new RuntimeException($L->t('install.err_pass'));
                        $qRoot = $pdoRoot->quote($newRootPass);
                        foreach (['127.0.0.1', 'localhost'] as $h) {
                            try { $pdoRoot->exec("ALTER USER 'root'@'{$h}' IDENTIFIED BY {$qRoot}"); } catch (Throwable $ignore) {}
                        }
                        $pdoRoot->exec("FLUSH PRIVILEGES");
                    }

                    $pdo = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4", $finalUser, $finalPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    $encKey = bin2hex(random_bytes(16));
                    $cfg = "<?php\ndeclare(strict_types=1);\n"
                         . "define('DB_HOST', " . var_export($dbHost, true) . ");\n"
                         . "define('DB_PORT', " . var_export((string)$dbPort, true) . ");\n"
                         . "define('DB_NAME', " . var_export($dbName, true) . ");\n"
                         . "define('DB_USER', " . var_export($finalUser, true) . ");\n"
                         . "define('DB_PASS', " . var_export($finalPass, true) . ");\n"
                         . "define('APP_ENC_KEY', " . var_export($encKey, true) . ");\n\n"
                         . "try { \$conex = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); } catch (PDOException \$e) { die('SQL Connection Error'); }\n";
                    if (@file_put_contents(CONFIG_FILE, $cfg) === false) {
                        throw new RuntimeException('No se pudo escribir config.php (revisa permisos).');
                    }
                    Schema::ensureDatabaseSchema($pdo);
                    $hash = password_hash($adminPass, PASSWORD_BCRYPT);
                    $pdo->prepare("INSERT INTO users (email, password, role, created_at) VALUES (?, ?, 'admin', NOW()) ON DUPLICATE KEY UPDATE password = VALUES(password), role = 'admin'")->execute([$adminEmail, $hash]);
                    $stU = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                    $stU->execute([$adminEmail]);
                    $uid = (int)$stU->fetchColumn();
                    if ($uid > 0) {
                        $pdo->prepare("INSERT INTO user_settings (user_id, theme, selected_model, lang, updated_at) VALUES (?, 'dark-blue', 'auto', ?, NOW()) ON DUPLICATE KEY UPDATE lang = VALUES(lang), updated_at = NOW()")
                            ->execute([$uid, $installLang]);
                    }
                    setcookie('devonmux_lang', $installLang, ['expires' => time() + 31536000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
                    session_regenerate_id(true);
                    $_SESSION['user'] = ['id' => $uid, 'email' => $adminEmail, 'role' => 'admin'];
                    header('Location: index.php?setup_step=2&lang=' . urlencode($installLang));
                    exit;
                } catch (Throwable $e) { $err = $e->getMessage(); }
            }
        }
        ?>
        <!DOCTYPE html>
        <html lang="<?= Security::e($L->code) ?>">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?= Security::e($empresa . ' — ' . $L->t('install.title')) ?></title>
            <link rel="icon" href="<?= Security::e($logotipo) ?>" type="image/png">
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
            <style>
                *{box-sizing:border-box}
                body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#080d1a 0%,#0f172a 55%,#0c4a6e 100%);color:#f1f5f9;font-family:system-ui,-apple-system,sans-serif;padding:20px}
                .card{background:#10182b;border:1px solid #233357;border-radius:18px;padding:28px;width:780px;max-width:100%;box-shadow:0 22px 54px rgba(0,0,0,.55)}
                .wizard-steps{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:18px}
                .w-step{background:#0b1222;border:1px solid #233357;border-radius:10px;padding:8px 10px;font-size:.76rem;color:#94a3b8;font-weight:700;text-align:center}
                .w-step.active{border-color:#38bdf8;color:#38bdf8;background:rgba(56,189,248,.12)}
                .top-row{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px;flex-wrap:wrap}
                .brand-row{display:flex;align-items:center;gap:12px}
                .brand-row img{width:44px;height:44px;border-radius:10px;object-fit:contain;background:#080d1a;padding:4px;border:1px solid #233357}
                .lang-btn{background:#16223d;border:1px solid #233357;color:#f1f5f9;padding:8px 13px;border-radius:10px;cursor:pointer;font-weight:700;font-size:.82rem;display:inline-flex;align-items:center;gap:7px}
                .lang-btn:hover{border-color:#38bdf8;color:#38bdf8}
                .hero-preview{display:grid;grid-template-columns:1.1fr .9fr;gap:18px;align-items:center;background:linear-gradient(135deg,rgba(56,189,248,.10),rgba(99,102,241,.08));border:1px solid rgba(56,189,248,.28);border-radius:14px;padding:18px;margin-bottom:18px}
                .hero-preview img{width:100%;border-radius:10px;border:1px solid #233357;object-fit:cover;max-height:185px}
                .pill{display:inline-block;padding:4px 10px;border-radius:999px;background:rgba(56,189,248,.15);color:#38bdf8;font-size:.76rem;font-weight:800;margin-bottom:8px}
                .steps-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin-bottom:20px}
                .step-card{background:#0b1222;border:1px solid #233357;border-radius:12px;padding:14px}
                .step-card h4{margin:0 0 6px;font-size:.9rem;color:#38bdf8;display:flex;align-items:center;gap:7px}
                .step-card p{margin:0;font-size:.8rem;color:#cbd5e1;line-height:1.45}
                .err{background:#ef4444;color:#fff;padding:10px 12px;border-radius:8px;margin-bottom:12px;font-size:.82rem}
                .info{background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.4);color:#a7f3d0;padding:10px 12px;border-radius:10px;margin-bottom:14px;font-size:.82rem;line-height:1.45}
                .warn{background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.4);color:#fde68a;padding:9px 12px;border-radius:10px;margin-bottom:12px;font-size:.79rem;line-height:1.4}
                .grid2{display:grid;grid-template-columns:2fr 1fr;gap:10px}
                .box{border:1px solid #233357;background:#0b1222;border-radius:10px;padding:12px;margin:10px 0 14px}
                label{display:block;font-size:.76rem;color:#94a3b8;font-weight:700;margin-bottom:3px}
                input[type=text],input[type=number],input[type=password],input[type=email]{width:100%;padding:9px 11px;margin-bottom:10px;background:#080d1a;border:1px solid #233357;color:#fff;border-radius:8px}
                .btn-main{width:100%;padding:13px;border:0;border-radius:10px;background:linear-gradient(135deg,#38bdf8,#3b82f6);color:#fff;font-weight:800;cursor:pointer;font-size:.95rem}
                .btn-sec{background:#16223d;border:1px solid #233357;color:#cbd5e1;padding:9px 14px;border-radius:9px;cursor:pointer;font-weight:700;font-size:.82rem;margin-bottom:14px}
                code{background:#16223d;padding:2px 5px;border-radius:4px;color:#7dd3fc}
                .lang-modal-bg{position:fixed;inset:0;background:rgba(4,8,18,.86);backdrop-filter:blur(6px);display:none;align-items:center;justify-content:center;z-index:9999;padding:18px}
                .lang-modal{background:#10182b;border:1px solid #38bdf8;border-radius:18px;padding:26px;width:440px;max-width:100%;text-align:center;box-shadow:0 24px 60px rgba(0,0,0,.65)}
                .lang-opts{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:18px}
                .lang-choice{padding:16px 12px;border-radius:12px;border:1px solid #233357;background:#0b1222;color:#f1f5f9;text-decoration:none;font-weight:800;font-size:1rem;display:flex;flex-direction:column;gap:4px;align-items:center;transition:all .15s}
                .lang-choice:hover,.lang-choice.active{border-color:#38bdf8;background:rgba(56,189,248,.16);color:#fff;transform:translateY(-2px)}
                @media(max-width:680px){.hero-preview,.grid2{grid-template-columns:1fr}}
            </style>
        </head>
        <body>
            <div id="lang-popup" class="lang-modal-bg" style="display:<?= $needsLangPopup ? 'flex' : 'none' ?>;">
                <div class="lang-modal">
                    <img src="<?= Security::e($logotipo) ?>" alt="Logo" style="width:52px;height:52px;object-fit:contain;margin-bottom:8px;" onerror="this.style.display='none'">
                    <h2 style="margin:0 0 6px;font-size:1.25rem;"><?= Security::e($L->t('install.choose_lang_title')) ?></h2>
                    <p style="margin:0;font-size:.84rem;color:#94a3b8;line-height:1.45;"><?= Security::e($L->t('install.choose_lang_sub')) ?></p>
                    <div class="lang-opts">
                        <?php foreach ($availLangs as $al): ?>
                            <a class="lang-choice <?= $al['code'] === $L->code ? 'active' : '' ?>" href="?lang=<?= urlencode($al['code']) ?>">
                                <span style="font-size:1.15rem;"><?= Security::e(strtoupper($al['code'])) ?></span>
                                <small style="color:#cbd5e1;font-weight:600;"><?= Security::e($al['name']) ?></small>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="wizard-steps">
                    <div class="w-step active">1. <?= Security::e($L->t('install.w_lang_db')) ?></div>
                    <div class="w-step">2. <?= Security::e($L->t('install.w_ai')) ?></div>
                    <div class="w-step">3. <?= Security::e($L->t('install.w_explore')) ?></div>
                    <div class="w-step">4. <?= Security::e($L->t('install.w_tour')) ?></div>
                </div>
                <div class="top-row">
                    <div class="brand-row">
                        <img src="<?= Security::e($logotipo) ?>" alt="DevonMux" onerror="this.style.display='none'">
                        <div>
                            <h2 style="margin:0;font-size:1.22rem;"><?= Security::e($empresa . ' — ' . $L->t('install.title')) ?></h2>
                            <small style="color:#94a3b8;">URL: <code><?= Security::e($curUrl) ?></code></small>
                        </div>
                    </div>
                    <button type="button" class="lang-btn" onclick="document.getElementById('lang-popup').style.display='flex'">
                        <i class="fa-solid fa-language"></i> <?= Security::e($L->t('install.change_lang')) ?> (<?= Security::e(strtoupper($L->code)) ?>)
                    </button>
                </div>

                <div id="install-welcome" style="display:<?= $showFormDirect ? 'none' : 'block' ?>;">
                    <div class="hero-preview">
                        <div>
                            <span class="pill"><i class="fa-solid fa-bolt"></i> <?= Security::e($L->t('install.welcome_badge')) ?></span>
                            <h3 style="margin:0 0 8px;font-size:1.25rem;line-height:1.25;"><?= Security::e($L->t('install.welcome_title')) ?></h3>
                            <p style="margin:0;font-size:.86rem;color:#cbd5e1;line-height:1.5;"><?= Security::e($L->t('install.welcome_desc')) ?></p>
                        </div>
                        <img src="assets/images/hero-devonmux.png" alt="DevonMux" onerror="this.style.display='none'">
                    </div>

                    <div class="steps-grid">
                        <div class="step-card">
                            <h4><i class="fa-solid fa-database"></i> <?= Security::e($L->t('install.step1_title')) ?></h4>
                            <p><?= Security::e($L->t('install.step1_desc')) ?></p>
                        </div>
                        <div class="step-card">
                            <h4><i class="fa-solid fa-user-shield"></i> <?= Security::e($L->t('install.step2_title')) ?></h4>
                            <p><?= Security::e($L->t('install.step2_desc')) ?></p>
                        </div>
                        <div class="step-card">
                            <h4><i class="fa-solid fa-user-tie"></i> <?= Security::e($L->t('install.step3_title')) ?></h4>
                            <p><?= Security::e($L->t('install.step3_desc')) ?></p>
                        </div>
                    </div>

                    <button type="button" class="btn-main" onclick="document.getElementById('install-welcome').style.display='none';document.getElementById('install-form-wrap').style.display='block';">
                        <i class="fa-solid fa-arrow-right"></i> <?= Security::e($L->t('install.continue_btn')) ?>
                    </button>
                </div>

                <div id="install-form-wrap" style="display:<?= $showFormDirect ? 'block' : 'none' ?>;">
                    <button type="button" class="btn-sec" onclick="document.getElementById('install-form-wrap').style.display='none';document.getElementById('install-welcome').style.display='block';">
                        <i class="fa-solid fa-arrow-left"></i> <?= Security::e($L->t('install.back_welcome')) ?>
                    </button>

                    <?php if ($local['detected']): ?>
                        <div class="info">
                            <strong>✅ <?= Security::e($local['stack']) ?></strong> ·
                            <?= $local['ini_path'] !== '' ? '<code>' . Security::e($local['ini_path']) . '</code> · ' : '' ?>
                            <?= Security::e($L->t('install.sql_port')) ?>: <strong><?= (int)$local['port'] ?></strong>
                        </div>
                        <?php if (!$local['bind_local']): ?>
                            <div class="warn">⚠️ <code>my.ini</code>: <code>bind-address="127.0.0.1"</code></div>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($err !== ''): ?><div class="err"><?= Security::e($err) ?></div><?php endif; ?>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="run_install" value="1">
                        <input type="hidden" name="install_lang" value="<?= Security::e($L->code) ?>">

                        <div class="grid2">
                            <div><label><?= Security::e($L->t('install.db_host')) ?></label><input type="text" name="db_host" value="<?= Security::e($local['detected'] ? '127.0.0.1' : 'localhost') ?>" required></div>
                            <div><label><?= Security::e($L->t('install.sql_port')) ?></label><input type="number" name="db_port" value="<?= (int)$local['port'] ?>" required></div>
                        </div>
                        <label><?= Security::e($L->t('install.db_name')) ?></label>
                        <input type="text" name="db_name" value="<?= Security::e($local['detected'] ? 'devonmux_db' : '') ?>" required>
                        <div class="grid2">
                            <div><label><?= Security::e($L->t('install.db_user')) ?></label><input type="text" name="db_user" value="<?= Security::e($local['detected'] ? $local['user'] : '') ?>" required></div>
                            <div><label><?= Security::e($L->t('install.db_pass')) ?></label><input type="password" name="db_pass" autocomplete="off" value="<?= Security::e($local['pass']) ?>" placeholder="<?= $local['root_nopass'] ? '(vacía)' : '' ?>"></div>
                        </div>

                        <div class="box">
                            <label style="display:flex;align-items:center;gap:8px;color:#f1f5f9;font-size:.82rem;margin-bottom:8px;cursor:pointer;">
                                <input type="checkbox" name="create_app_user" value="1" <?= $local['detected'] ? 'checked' : '' ?> onchange="document.getElementById('sec-app-u').style.display=this.checked?'block':'none'">
                                🔒 <?= Security::e($L->t('install.app_user_toggle')) ?>
                            </label>
                            <div id="sec-app-u" style="display:<?= $local['detected'] ? 'block' : 'none' ?>;">
                                <div class="grid2">
                                    <div><label><?= Security::e($L->t('install.app_user_name')) ?></label><input type="text" name="app_db_user" value="devonmux_app"></div>
                                    <div><label><?= Security::e($L->t('install.app_user_pass')) ?></label><input type="text" name="app_db_pass" value="<?= Security::e($suggestedAppPass) ?>"></div>
                                </div>
                            </div>

                            <?php if ($local['root_nopass']): ?>
                            <label style="display:flex;align-items:center;gap:8px;color:#fde68a;font-size:.82rem;margin:6px 0;cursor:pointer;">
                                <input type="checkbox" name="protect_root" value="1" onchange="document.getElementById('sec-root-p').style.display=this.checked?'block':'none'">
                                🛡️ <?= Security::e($L->t('install.protect_root')) ?>
                            </label>
                            <div id="sec-root-p" style="display:none;">
                                <input type="password" name="new_root_pass" autocomplete="new-password" placeholder="Min. 6">
                            </div>
                            <?php endif; ?>
                        </div>

                        <label><?= Security::e($L->t('install.admin_email')) ?></label>
                        <input type="email" name="admin_email" placeholder="admin@devonmux.local" required>
                        <label><?= Security::e($L->t('install.admin_pass')) ?></label>
                        <input type="password" name="admin_pass" autocomplete="new-password" minlength="6" required>
                        <button type="submit" class="btn-main"><?= Security::e($L->t('install.submit')) ?></button>
                    </form>
                </div>
            </div>
        </body>
        </html>
        <?php
    }

    public static function renderFullAuthScreen(string $empresa, string $logotipo, string $msg, string $status): void {
        global $L;
        ?>
        <!DOCTYPE html><html lang="<?= Security::e($L->code) ?>"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= Security::e($empresa) ?> | <?= Security::e($L->t('auth.login_title')) ?></title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
        <style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#080d1a 0%,#0f172a 55%,#0c4a6e 100%);color:#f1f5f9;font-family:system-ui,sans-serif;padding:16px}.auth-card{background:#10182b;border:1px solid #233357;border-radius:16px;padding:30px;width:370px;max-width:100%;box-shadow:0 20px 44px rgba(0,0,0,.5)}input{width:100%;padding:11px;margin:6px 0 14px;background:#080d1a;border:1px solid #233357;color:#fff;border-radius:8px;box-sizing:border-box;font-size:.9rem}button{width:100%;padding:12px;border:0;border-radius:10px;background:linear-gradient(135deg,#38bdf8,#3b82f6);color:#fff;font-weight:800;font-size:.92rem;cursor:pointer}.msg{padding:9px 12px;border-radius:8px;font-size:.82rem;margin-bottom:14px;background:#ef4444;color:#fff}</style></head>
        <body><div class="auth-card"><div style="text-align:center;margin-bottom:18px;"><img src="<?= Security::e($logotipo) ?>" alt="Logo" style="width:48px;height:48px;object-fit:contain;" onerror="this.style.display='none'">
        <h2 style="margin:8px 0 4px;"><?= Security::e($L->t('auth.login_title')) ?></h2><p style="font-size:.82rem;color:#94a3b8;margin:0;"><?= Security::e($L->t('auth.login_sub')) ?></p></div>
        <?php if ($msg !== ''): ?><div class="msg"><?= Security::e($msg) ?></div><?php endif; ?>
        <form method="POST"><input type="hidden" name="csrf_token" value="<?= Security::e($_SESSION['csrf_token']) ?>"><input type="hidden" name="auth_action" value="login">
        <input type="email" name="email" placeholder="<?= Security::e($L->t('auth.email')) ?>" required>
        <input type="password" name="password" placeholder="<?= Security::e($L->t('auth.password')) ?>" required>
        <button type="submit"><i class="fa-solid fa-right-to-bracket"></i> <?= Security::e($L->t('auth.submit')) ?></button></form>
        <div style="margin-top:16px;text-align:center;font-size:.8rem;"><a href="?lang=es" style="color:#38bdf8;text-decoration:none;margin-right:10px;">ES Español</a><a href="?lang=en" style="color:#38bdf8;text-decoration:none;">EN English</a></div></div></body></html>
        <?php
    }

    public static function renderSetupStep2(string $empresa, string $logotipo, AIConfigManager $aiManager, Lang $L): void {
        $catalog = $aiManager->getCatalog();
        $cloudProviders = ['gemini', 'openai', 'claude', 'xai'];
        $localPresets = [
            'ollama' => ['name' => 'Ollama (IA Local)', 'endpoint' => 'http://127.0.0.1:11434/v1', 'ctx' => 8192, 'url' => 'https://ollama.com/'],
            'lmstudio' => ['name' => 'LM Studio (IA Local)', 'endpoint' => 'http://127.0.0.1:1234/v1', 'ctx' => 8192, 'url' => 'https://lmstudio.ai/'],
            'llamacpp' => ['name' => 'llama.cpp Server (IA Local)', 'endpoint' => 'http://127.0.0.1:8080/v1', 'ctx' => 8192, 'url' => 'https://github.com/ggerganov/llama.cpp'],
            'jan' => ['name' => 'Jan Local AI (IA Local)', 'endpoint' => 'http://127.0.0.1:1337/v1', 'ctx' => 8192, 'url' => 'https://jan.ai/'],
            'vllm' => ['name' => 'vLLM Server (IA Local)', 'endpoint' => 'http://127.0.0.1:8000/v1', 'ctx' => 8192, 'url' => 'https://docs.vllm.ai/'],
            'custom_local' => ['name' => 'Otro servidor local OpenAI', 'endpoint' => 'http://127.0.0.1:1234/v1', 'ctx' => 4096, 'url' => 'http://127.0.0.1:1234/v1'],
        ];
        ?>
        <!DOCTYPE html>
        <html lang="<?= Security::e($L->code) ?>">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <meta name="csrf-token" content="<?= Security::e($_SESSION['csrf_token']) ?>">
            <title><?= Security::e($empresa . ' — ' . $L->t('setup2.title')) ?></title>
            <link rel="icon" href="<?= Security::e($logotipo) ?>" type="image/png">
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
            <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
            <style>
                *{box-sizing:border-box}
                body{margin:0;min-height:100vh;background:linear-gradient(135deg,#080d1a 0%,#0f172a 55%,#0c4a6e 100%);color:#f1f5f9;font-family:system-ui,-apple-system,sans-serif;padding:22px}
                .wrap{max-width:1060px;margin:0 auto}
                .card{background:#10182b;border:1px solid #233357;border-radius:16px;padding:22px;margin-bottom:18px;box-shadow:0 16px 40px rgba(0,0,0,.45)}
                .top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px}
                .brand{display:flex;align-items:center;gap:12px}
                .brand img{width:42px;height:42px;border-radius:10px;background:#080d1a;padding:4px;border:1px solid #233357;object-fit:contain}
                .tour-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;margin-top:12px}
                .tour-box{background:#0b1222;border:1px solid #233357;border-radius:12px;padding:14px}
                .tour-box h4{margin:0 0 6px;color:#38bdf8;font-size:.92rem;display:flex;align-items:center;gap:7px}
                .tour-box p{margin:0;color:#cbd5e1;font-size:.81rem;line-height:1.45}
                .split{display:grid;grid-template-columns:1fr 1fr;gap:16px}
                .prov-item{background:#0b1222;border:1px solid #233357;border-radius:12px;padding:14px;margin-bottom:12px}
                .lbl{display:block;font-size:.76rem;color:#94a3b8;font-weight:700;margin-bottom:4px}
                .inp{width:100%;padding:9px 10px;background:#080d1a;border:1px solid #233357;color:#fff;border-radius:8px;font-size:.85rem}
                .btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:9px 14px;border-radius:9px;border:1px solid #233357;background:#16223d;color:#f1f5f9;font-weight:700;font-size:.82rem;cursor:pointer;text-decoration:none}
                .btn:hover{border-color:#38bdf8;color:#38bdf8}
                .btn-primary{background:linear-gradient(135deg,#38bdf8,#3b82f6);border:0;color:#fff}
                .btn-success{background:linear-gradient(135deg,#10b981,#059669);border:0;color:#fff}
                .btn-danger{background:rgba(239,68,68,.16);border:1px solid rgba(239,68,68,.4);color:#f87171}
                .btn-sm{padding:6px 10px;font-size:.76rem}
                .pill{display:inline-block;padding:3px 9px;border-radius:999px;font-size:.72rem;font-weight:700;background:#1e3a8a;color:#93c5fd}
                .cascade-row{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:9px 12px;background:#0b1222;border:1px solid #233357;border-radius:9px;margin-bottom:8px}
                .modal-bg{position:fixed;inset:0;background:rgba(4,8,18,.84);backdrop-filter:blur(5px);display:none;align-items:center;justify-content:center;z-index:9999;padding:16px}
                .modal{background:#10182b;border:1px solid #38bdf8;border-radius:16px;padding:22px;width:540px;max-width:100%;max-height:86vh;display:flex;flex-direction:column;box-shadow:0 22px 54px rgba(0,0,0,.65)}
                .pick-list{overflow-y:auto;max-height:320px;border:1px solid #233357;border-radius:10px;background:#080d1a;margin:12px 0}
                .pick-item{display:flex;justify-content:space-between;align-items:center;padding:10px 12px;border-bottom:1px solid #233357;cursor:pointer;font-size:.84rem}
                .pick-item:hover{background:rgba(56,189,248,.14)}
                #s2-toast{position:fixed;bottom:18px;left:18px;z-index:10000;display:flex;flex-direction:column;gap:8px}
                .toast{padding:10px 15px;border-radius:10px;font-weight:700;font-size:.84rem;color:#fff}
                @media(max-width:860px){.split{grid-template-columns:1fr}}
            </style>
        </head>
        <body>
        <div class="wrap">
            <div class="card">
                <div class="top">
                    <div class="brand">
                        <img src="<?= Security::e($logotipo) ?>" alt="DevonMux" onerror="this.style.display='none'">
                        <div>
                            <span class="pill"><?= Security::e($L->t('setup2.badge')) ?></span>
                            <h1 style="margin:4px 0 0;font-size:1.35rem;"><?= Security::e($L->t('setup2.title')) ?></h1>
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <a class="btn btn-sm" href="?setup_step=2&lang=es">ES</a>
                        <a class="btn btn-sm" href="?setup_step=2&lang=en">EN</a>
                        <a class="btn" href="index.php?setup_step=3&lang=<?= Security::e(urlencode($L->code)) ?>"><?= Security::e($L->t('setup2.next_step_btn')) ?> <i class="fa-solid fa-arrow-right"></i></a>
                    </div>
                </div>
                <div class="tour-grid">
                    <div class="tour-box"><h4><i class="fa-solid fa-compass"></i> <?= Security::e($L->t('setup2.tour1_title')) ?></h4><p><?= Security::e($L->t('setup2.tour1_desc')) ?></p></div>
                    <div class="tour-box" style="border-color:rgba(16,185,129,.45);"><h4 style="color:#34d399;"><i class="fa-solid fa-microchip"></i> <?= Security::e($L->t('setup2.tour2_title')) ?></h4><p><?= Security::e($L->t('setup2.tour2_desc')) ?></p></div>
                    <div class="tour-box"><h4><i class="fa-solid fa-layer-group"></i> <?= Security::e($L->t('setup2.tour3_title')) ?></h4><p><?= Security::e($L->t('setup2.tour3_desc')) ?></p></div>
                </div>
            </div>

            <div class="split">
                <div>
                    <div class="card">
                        <h3 style="margin:0 0 12px;"><i class="fa-solid fa-laptop-code" style="color:#34d399"></i> <?= Security::e($L->t('setup2.local_title')) ?></h3>
                        <p style="font-size:.8rem;color:#94a3b8;margin:0 0 12px;"><?= Security::e($L->t('setup2.local_hint')) ?></p>
                        <label class="lbl"><?= Security::e($L->t('setup2.local_select_lbl')) ?></label>
                        <select id="s2-local-preset" class="inp" style="margin-bottom:10px;">
                            <?php foreach ($localPresets as $lk => $lv): ?>
                                <option value="<?= Security::e($lk) ?>"><?= Security::e($lv['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div style="display:grid;grid-template-columns:2fr 1fr;gap:8px;margin-bottom:8px;">
                            <div><label class="lbl"><?= Security::e($L->t('set.local_endpoint')) ?></label><input type="text" id="s2-local-ep" class="inp" value="http://127.0.0.1:11434/v1"></div>
                            <div><label class="lbl"><?= Security::e($L->t('set.max_tokens')) ?></label><input type="number" id="s2-local-ctx" class="inp" value="8192" min="1024" max="128000"></div>
                        </div>
                        <label class="lbl"><?= Security::e($L->t('setup2.local_key_opt')) ?></label>
                        <input type="password" id="s2-local-key" class="inp" autocomplete="new-password" placeholder="Optional..." style="margin-bottom:10px;">
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <a id="s2-local-web" href="https://ollama.com/" target="_blank" rel="noopener" class="btn"><i class="fa-solid fa-arrow-up-right-from-square"></i> <?= Security::e($L->t('setup2.open_web')) ?></a>
                            <button type="button" id="s2-local-add" class="btn btn-success" style="flex:1;"><i class="fa-solid fa-plug-circle-plus"></i> <?= Security::e($L->t('setup2.add_fetch_btn')) ?></button>
                        </div>
                        <div id="s2-local-status" style="margin-top:8px;font-size:.78rem;color:#34d399;"></div>
                    </div>

                    <div class="card">
                        <h3 style="margin:0 0 12px;"><i class="fa-solid fa-cloud" style="color:#38bdf8"></i> <?= Security::e($L->t('setup2.cloud_title')) ?></h3>
                        <?php foreach ($cloudProviders as $pk): $pv = $catalog['providers'][$pk] ?? null; if (!$pv) continue; ?>
                            <div class="prov-item">
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;gap:8px;">
                                    <strong><?= Security::e($pv['name']) ?></strong>
                                    <a href="<?= Security::e($pv['api_url']) ?>" target="_blank" rel="noopener" class="btn btn-sm"><i class="fa-solid fa-key"></i> <?= Security::e($L->t('setup2.get_key_btn')) ?></a>
                                </div>
                                <div style="display:flex;gap:8px;">
                                    <input type="password" id="s2-key-<?= Security::e($pk) ?>" class="inp" autocomplete="new-password" data-lpignore="true" placeholder="<?= Security::e($L->t('set.key_ph')) ?>">
                                    <button type="button" class="btn btn-primary btn-sm js-s2-sync" data-prov="<?= Security::e($pk) ?>" style="white-space:nowrap;">
                                        <i class="fa-solid fa-cloud-arrow-down"></i> <?= Security::e($L->t('setup2.save_fetch_btn')) ?>
                                    </button>
                                </div>
                                <div id="s2-st-<?= Security::e($pk) ?>" style="margin-top:6px;font-size:.76rem;color:#94a3b8;"></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div>
                    <div class="card">
                        <h3 style="margin:0 0 8px;"><i class="fa-solid fa-list-ol" style="color:#fbbf24"></i> <?= Security::e($L->t('setup2.picker_title')) ?></h3>
                        <p style="font-size:.8rem;color:#94a3b8;margin:0 0 12px;"><?= Security::e($L->t('setup2.picker_desc')) ?></p>
                        <label class="lbl"><?= Security::e($L->t('setup2.pool_select_lbl')) ?></label>
                        <div style="display:flex;gap:8px;margin-bottom:12px;">
                            <select id="s2-pool-select" class="inp"><option value=""><?= Security::e($L->t('setup2.pool_empty')) ?></option></select>
                            <button type="button" id="s2-add-one" class="btn"><i class="fa-solid fa-plus"></i></button>
                        </div>
                        <button type="button" id="s2-open-popup" class="btn btn-primary" style="width:100%;margin-bottom:16px;"><i class="fa-solid fa-wand-magic-sparkles"></i> <?= Security::e($L->t('setup2.open_popup_btn')) ?></button>
                        <h4 style="margin:0 0 8px;font-size:.9rem;"><?= Security::e($L->t('setup2.cascade_title')) ?></h4>
                        <div id="s2-cascade-list" style="min-height:110px;border:1px dashed #233357;border-radius:10px;padding:10px;margin-bottom:14px;">
                            <div style="color:#94a3b8;font-size:.8rem;text-align:center;padding:24px 8px;"><?= Security::e($L->t('setup2.cascade_empty')) ?></div>
                        </div>
                        <button type="button" id="s2-finish" class="btn btn-success" style="width:100%;padding:12px;font-size:.92rem;"><i class="fa-solid fa-arrow-right"></i> <?= Security::e($L->t('setup2.save_continue_btn')) ?></button>
                    </div>
                </div>
            </div>
        </div>

        <div id="s2-pick-modal" class="modal-bg">
            <div class="modal">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <h3 id="s2-modal-title" style="margin:0;font-size:1.08rem;"></h3>
                    <button type="button" class="btn btn-sm" id="s2-modal-cancel"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <p id="s2-modal-sub" style="margin:6px 0 0;font-size:.82rem;color:#94a3b8;"></p>
                <div id="s2-modal-list" class="pick-list"></div>
                <div style="display:flex;justify-content:flex-end;gap:8px;">
                    <button type="button" class="btn" id="s2-modal-exit"><i class="fa-solid fa-door-open"></i> <?= Security::e($L->t('setup2.popup_exit')) ?></button>
                </div>
            </div>
        </div>
        <div id="s2-toast"></div>
        <script>
        const PRESETS = <?= json_encode($localPresets, JSON_UNESCAPED_UNICODE) ?>;
        const S2T = <?= json_encode(['loading'=>$L->t('msg.loading'),'pool_empty'=>$L->t('setup2.pool_empty'),'cascade_empty'=>$L->t('setup2.cascade_empty'),'popup_step'=>$L->t('setup2.popup_step'),'popup_sub'=>$L->t('setup2.popup_sub'),'popup_done'=>$L->t('setup2.popup_done'),'need_model'=>$L->t('setup2.need_model'),'saved_ok'=>$L->t('msg.saved')], JSON_UNESCAPED_UNICODE) ?>;
        $.ajaxSetup({ headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').getAttribute('content') } });
        function s2Toast(msg, ok = true) { const $el = $('<div class="toast"></div>').css('background', ok ? '#10b981' : '#ef4444').text(msg); $('#s2-toast').append($el); setTimeout(() => $el.fadeOut(250, () => $el.remove()), 3600); }
        let poolModels = [], cascadeModels = [];
        function renderPoolAndCascade() {
            const $sel = $('#s2-pool-select').empty();
            if (!poolModels.length) $sel.append($('<option value=""></option>').text(S2T.pool_empty));
            else poolModels.forEach((m, idx) => $sel.append($('<option></option>').val(idx).text('[' + m.provider.toUpperCase() + '] ' + m.name + ' (' + m.type + ')')));
            const $cas = $('#s2-cascade-list').empty();
            if (!cascadeModels.length) { $cas.html('<div style="color:#94a3b8;font-size:.8rem;text-align:center;padding:24px 8px;">' + S2T.cascade_empty + '</div>'); return; }
            cascadeModels.forEach((m, i) => {
                const $row = $('<div class="cascade-row"></div>');
                $row.append($('<div></div>').append($('<span class="pill" style="margin-right:8px;"></span>').text('#' + (i + 1))).append($('<strong></strong>').text('[' + m.provider.toUpperCase() + '] ' + m.name + ' ')).append($('<small style="color:#94a3b8;"></small>').text(m.model_id)));
                const $acts = $('<div style="display:flex;gap:5px;"></div>');
                if (i > 0) $acts.append($('<button type="button" class="btn btn-sm"><i class="fa-solid fa-arrow-up"></i></button>').on('click', () => { [cascadeModels[i-1], cascadeModels[i]] = [cascadeModels[i], cascadeModels[i-1]]; renderPoolAndCascade(); }));
                if (i < cascadeModels.length - 1) $acts.append($('<button type="button" class="btn btn-sm"><i class="fa-solid fa-arrow-down"></i></button>').on('click', () => { [cascadeModels[i+1], cascadeModels[i]] = [cascadeModels[i], cascadeModels[i+1]]; renderPoolAndCascade(); }));
                $acts.append($('<button type="button" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i></button>').on('click', () => { poolModels.push(cascadeModels.splice(i, 1)[0]); renderPoolAndCascade(); }));
                $row.append($acts); $cas.append($row);
            });
        }
        function addModelsToPool(provider, models) {
            (models || []).forEach(m => {
                const mId = m.id || m.model_id;
                if (!poolModels.some(x => x.provider === provider && x.model_id === mId) && !cascadeModels.some(x => x.provider === provider && x.model_id === mId)) {
                    poolModels.push({ provider, model_id: mId, name: m.name || mId, type: m.type || 'chat' });
                }
            });
            renderPoolAndCascade();
        }
        function openIterativePopup() {
            if (!poolModels.length) { $('#s2-pick-modal').hide(); return s2Toast(S2T.popup_done); }
            const nextNum = cascadeModels.length + 1;
            $('#s2-modal-title').text(S2T.popup_step.replace('{num}', nextNum));
            $('#s2-modal-sub').text(S2T.popup_sub.replace('{left}', poolModels.length));
            const $list = $('#s2-modal-list').empty();
            poolModels.forEach((m, idx) => {
                const $it = $('<div class="pick-item"></div>');
                $it.append($('<span></span>').append($('<span class="pill" style="margin-right:8px;"></span>').text(m.provider.toUpperCase())).append($('<strong></strong>').text(m.name)));
                $it.append($('<small style="color:#38bdf8;"></small>').text('#' + nextNum + ' →'));
                $it.on('click', () => {
                    cascadeModels.push(poolModels.splice(idx, 1)[0]);
                    renderPoolAndCascade();
                    if (poolModels.length) openIterativePopup();
                    else { $('#s2-pick-modal').hide(); s2Toast(S2T.popup_done); }
                });
                $list.append($it);
            });
            $('#s2-pick-modal').css('display', 'flex');
        }
        $('#s2-local-preset').on('change', function() { const p = PRESETS[this.value]; if (!p) return; $('#s2-local-ep').val(p.endpoint); $('#s2-local-ctx').val(p.ctx); $('#s2-local-web').attr('href', p.url); });
        $('#s2-local-add').on('click', function() {
            const prov = $('#s2-local-preset').val(), preset = PRESETS[prov] || {};
            $('#s2-local-status').text(S2T.loading);
            $.post('index.php?action=sync_models', { provider: prov, is_local: 1, init_inactive: 1, provider_name: preset.name || prov, api_url: preset.url || '', endpoint: $('#s2-local-ep').val().trim(), ctx_tokens: $('#s2-local-ctx').val().trim(), api_key: $('#s2-local-key').val().trim() }, res => {
                if (!res.success) { $('#s2-local-status').text(''); return s2Toast(res.error, false); }
                $('#s2-local-status').text(res.message); addModelsToPool(prov, res.models); s2Toast(res.message);
                if (poolModels.length) openIterativePopup();
            }).fail(() => { $('#s2-local-status').text(''); s2Toast('Error de conexión', false); });
        });
        $('.js-s2-sync').on('click', function() {
            const prov = $(this).data('prov'), key = $('#s2-key-' + prov).val().trim();
            if (!key) return s2Toast('Introduce la API Key primero.', false);
            $('#s2-st-' + prov).text(S2T.loading);
            $.post('index.php?action=sync_models', { provider: prov, api_key: key, init_inactive: 1 }, res => {
                if (!res.success) { $('#s2-st-' + prov).text(res.error).css('color', '#f87171'); return s2Toast(res.error, false); }
                $('#s2-st-' + prov).text(res.message).css('color', '#34d399'); addModelsToPool(prov, res.models); s2Toast(res.message);
                if (poolModels.length) openIterativePopup();
            }).fail(() => { $('#s2-st-' + prov).text('Error HTTP').css('color', '#f87171'); });
        });
        $('#s2-add-one').on('click', () => { const idx = $('#s2-pool-select').val(); if (idx === '' || idx === null) return; const p = poolModels.splice(parseInt(idx, 10), 1)[0]; if (p) { cascadeModels.push(p); renderPoolAndCascade(); } });
        $('#s2-open-popup').on('click', () => { if (!poolModels.length) return s2Toast(S2T.need_model, false); openIterativePopup(); });
        $('#s2-modal-cancel, #s2-modal-exit').on('click', () => $('#s2-pick-modal').hide());
        const NEXT_STEP_URL = 'index.php?setup_step=3&lang=<?= Security::e(urlencode($L->code)) ?>';
        $('#s2-finish').on('click', () => {
            if (!cascadeModels.length) { window.location.href = NEXT_STEP_URL; return; }
            const payload = cascadeModels.map((m, i) => ({ provider: m.provider, model_id: m.model_id, priority: i + 1, is_active: 1 }));
            $.post('index.php?action=save_models_priority', { models_json: JSON.stringify(payload), exclusive_cascade: 1 }, res => {
                if (!res.success) return s2Toast(res.error, false);
                s2Toast(S2T.saved_ok); window.location.href = NEXT_STEP_URL;
            });
        });
        </script>
        </body>
        </html>
        <?php
    }

    public static function renderSetupStep3(string $empresa, string $logotipo, Lang $L): void {
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $isLocalEnv = str_contains($host, '127.0.0.1') || str_contains($host, 'localhost') || PHP_OS_FAMILY === 'Windows';
        $rootDisplay = PROJECTS_ROOT;
        $tourUrl = 'index.php?guided_tour=1&lang=' . urlencode($L->code);
        ?>
        <!DOCTYPE html>
        <html lang="<?= Security::e($L->code) ?>">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <meta name="csrf-token" content="<?= Security::e($_SESSION['csrf_token']) ?>">
            <title><?= Security::e($empresa . ' — ' . $L->t('setup3.title')) ?></title>
            <link rel="icon" href="<?= Security::e($logotipo) ?>" type="image/png">
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
            <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
            <style>
                *{box-sizing:border-box}
                body{margin:0;min-height:100vh;background:linear-gradient(135deg,#080d1a 0%,#0f172a 55%,#0c4a6e 100%);color:#f1f5f9;font-family:system-ui,-apple-system,sans-serif;padding:22px}
                .wrap{max-width:980px;margin:0 auto}
                .card{background:#10182b;border:1px solid #233357;border-radius:16px;padding:22px;margin-bottom:18px;box-shadow:0 16px 40px rgba(0,0,0,.45)}
                .top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}
                .brand{display:flex;align-items:center;gap:12px}
                .brand img{width:42px;height:42px;border-radius:10px;background:#080d1a;padding:4px;border:1px solid #233357;object-fit:contain}
                .pill{display:inline-block;padding:3px 9px;border-radius:999px;font-size:.72rem;font-weight:700;background:#1e3a8a;color:#93c5fd}
                .env-banner{background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.35);border-radius:12px;padding:12px 15px;font-size:.84rem;color:#a7f3d0;margin-bottom:14px}
                .split{display:grid;grid-template-columns:1.1fr .9fr;gap:16px}
                .lbl{display:block;font-size:.76rem;color:#94a3b8;font-weight:700;margin-bottom:4px}
                .inp{width:100%;padding:9px 10px;background:#080d1a;border:1px solid #233357;color:#fff;border-radius:8px;font-size:.85rem}
                .btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:9px 14px;border-radius:9px;border:1px solid #233357;background:#16223d;color:#f1f5f9;font-weight:700;font-size:.82rem;cursor:pointer;text-decoration:none}
                .btn:hover{border-color:#38bdf8;color:#38bdf8}
                .btn-primary{background:linear-gradient(135deg,#38bdf8,#3b82f6);border:0;color:#fff}
                .btn-success{background:linear-gradient(135deg,#10b981,#059669);border:0;color:#fff}
                .btn-sm{padding:6px 10px;font-size:.76rem}
                .dir-list{max-height:240px;overflow-y:auto;border:1px solid #233357;border-radius:10px;background:#080d1a;margin:10px 0}
                .dir-row{display:flex;justify-content:space-between;align-items:center;padding:8px 12px;border-bottom:1px solid #16223d;cursor:pointer;font-size:.83rem}
                .dir-row:hover{background:rgba(56,189,248,.14)}
                .box{background:#0b1222;border:1px solid #233357;border-radius:12px;padding:14px;margin-bottom:12px}
                .track{height:10px;background:#080d1a;border-radius:999px;overflow:hidden;margin-top:8px}
                .fill{height:100%;width:0%;background:linear-gradient(135deg,#38bdf8,#3b82f6);transition:width .25s}
                @media(max-width:820px){.split{grid-template-columns:1fr}}
            </style>
        </head>
        <body>
        <div class="wrap">
            <div class="card">
                <div class="top">
                    <div class="brand">
                        <img src="<?= Security::e($logotipo) ?>" alt="DevonMux" onerror="this.style.display='none'">
                        <div>
                            <span class="pill"><?= Security::e($L->t('setup3.badge')) ?></span>
                            <h1 style="margin:4px 0 0;font-size:1.35rem;"><?= Security::e($L->t('setup3.title')) ?></h1>
                        </div>
                    </div>
                    <a class="btn" href="<?= Security::e($tourUrl) ?>"><?= Security::e($L->t('setup3.skip_btn')) ?> <i class="fa-solid fa-arrow-right"></i></a>
                </div>
                <div class="env-banner">
                    <i class="fa-solid <?= $isLocalEnv ? 'fa-desktop' : 'fa-server' ?>"></i>
                    <strong><?= Security::e($isLocalEnv ? $L->t('setup3.env_local') : $L->t('setup3.env_server')) ?></strong> —
                    <?= Security::e($L->t('auto.root_info')) ?> <code><?= Security::e($rootDisplay) ?></code>
                </div>
                <div class="split">
                    <div class="box" style="margin:0;">
                        <h3 style="margin:0 0 8px;font-size:1rem;"><i class="fa-solid fa-folder-tree" style="color:#38bdf8"></i> <?= Security::e($L->t('setup3.pick_title')) ?></h3>
                        <p style="font-size:.8rem;color:#94a3b8;margin:0 0 10px;"><?= Security::e($L->t('setup3.pick_desc')) ?></p>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px;" id="s3-drives"></div>
                        <div style="display:flex;gap:6px;">
                            <button type="button" class="btn btn-sm" id="s3-up"><i class="fa-solid fa-level-up-alt"></i> <?= Security::e($L->t('folder.up')) ?></button>
                            <button type="button" class="btn btn-sm btn-primary" id="s3-use-webroot"><i class="fa-solid fa-house-laptop"></i> <?= Security::e($L->t('setup3.use_webroot')) ?></button>
                            <input type="text" id="s3-cur-path" class="inp" readonly>
                        </div>
                        <div id="s3-dirs" class="dir-list"></div>
                    </div>
                    <div>
                        <div class="box">
                            <h3 style="margin:0 0 10px;font-size:1rem;"><i class="fa-solid fa-sliders" style="color:#34d399"></i> <?= Security::e($L->t('setup3.opts_title')) ?></h3>
                            <label class="lbl"><?= Security::e($L->t('folder.perm_label')) ?></label>
                            <label style="display:flex;gap:8px;align-items:center;font-size:.82rem;margin:6px 0;cursor:pointer;"><input type="radio" name="s3_ro" value="1" checked> <?= Security::e($L->t('folder.perm_ro')) ?></label>
                            <label style="display:flex;gap:8px;align-items:center;font-size:.82rem;margin:6px 0 12px;cursor:pointer;"><input type="radio" name="s3_ro" value="0"> <?= Security::e($L->t('folder.perm_rw')) ?></label>
                            <label class="lbl"><?= Security::e($L->t('folder.split_label')) ?></label>
                            <label style="display:flex;gap:8px;align-items:center;font-size:.82rem;margin:6px 0;cursor:pointer;"><input type="radio" name="s3_split" value="1" checked> <?= Security::e($L->t('folder.split_yes')) ?></label>
                            <label style="display:flex;gap:8px;align-items:center;font-size:.82rem;margin:6px 0 12px;cursor:pointer;"><input type="radio" name="s3_split" value="0"> <?= Security::e($L->t('folder.split_no')) ?></label>
                            <label class="lbl"><?= Security::e($L->t('setup3.scan_mode_lbl')) ?></label>
                            <label style="display:flex;gap:8px;align-items:center;font-size:.82rem;margin:6px 0;cursor:pointer;"><input type="radio" name="s3_scan" value="files" checked> <?= Security::e($L->t('setup3.scan_files_only')) ?></label>
                            <label style="display:flex;gap:8px;align-items:center;font-size:.82rem;margin:6px 0 14px;cursor:pointer;"><input type="radio" name="s3_scan" value="full"> <?= Security::e($L->t('setup3.scan_full')) ?></label>
                            <button type="button" id="s3-start" class="btn btn-success" style="width:100%;padding:12px;"><i class="fa-solid fa-magnifying-glass-chart"></i> <?= Security::e($L->t('setup3.start_btn')) ?></button>
                        </div>
                        <div id="s3-progress" class="box" style="display:none;border-color:#38bdf8;">
                            <div style="display:flex;justify-content:space-between;font-size:.82rem;font-weight:700;"><span id="s3-prog-lbl"><i class="fa-solid fa-spinner fa-spin"></i> <?= Security::e($L->t('auto.progress_title')) ?></span><span id="s3-prog-pct">0%</span></div>
                            <div class="track"><div id="s3-prog-fill" class="fill"></div></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <script>
        const WEBROOT_PATH = <?= json_encode(PROJECTS_ROOT) ?>;
        const TOUR_URL = <?= json_encode($tourUrl) ?>;
        const S3_T = <?= json_encode(['sub' => $L->t('folder.sub_count'), 'empty' => $L->t('folder.no_subs'), 'prog' => $L->t('auto.progress_item')], JSON_UNESCAPED_UNICODE) ?>;
        $.ajaxSetup({ headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').getAttribute('content') } });
        let curDir = '', parentDir = '';
        function loadDir(p) {
            $('#s3-dirs').html('<div style="padding:14px;text-align:center;"><i class="fa-solid fa-spinner fa-spin"></i></div>');
            $.getJSON('index.php?action=browse_server_dirs&path=' + encodeURIComponent(p || ''), res => {
                if (!res.success) return alert(res.error);
                curDir = res.current; parentDir = res.parent;
                $('#s3-cur-path').val(curDir);
                $('#s3-up').prop('disabled', !parentDir);
                $('#s3-drives').html((res.drives || []).map(d => $('<button type="button" class="btn btn-sm"></button>').text(d).attr('data-d', d).prop('outerHTML')).join(''));
                const $list = $('#s3-dirs').empty();
                (res.dirs || []).forEach(d => {
                    const $row = $('<div class="dir-row"></div>');
                    $row.append($('<span></span>').append('<i class="fa-solid fa-folder" style="color:#fbbf24;margin-right:7px;"></i>').append($('<strong></strong>').text(d.name)));
                    $row.append($('<small style="color:#94a3b8;"></small>').text(d.sub_count + ' ' + S3_T.sub));
                    $row.on('click', () => loadDir(d.path));
                    $list.append($row);
                });
                if (!(res.dirs || []).length) $list.html('<div style="padding:12px;color:#94a3b8;font-size:.8rem;">' + S3_T.empty + '</div>');
            });
        }
        $('#s3-drives').on('click', 'button', function() { loadDir($(this).data('d')); });
        $('#s3-up').on('click', () => { if (parentDir) loadDir(parentDir); });
        $('#s3-use-webroot').on('click', () => loadDir(WEBROOT_PATH));
        $('#s3-start').on('click', async function() {
            $(this).prop('disabled', true);
            const ro = $('input[name="s3_ro"]:checked').val(), split = $('input[name="s3_split"]:checked').val(), scanMode = $('input[name="s3_scan"]:checked').val();
            const res = await $.post('index.php?action=register_folder', { folder_path: curDir, read_only: ro, split_subfolders: split });
            if (!res.success) { $(this).prop('disabled', false); return alert(res.error); }
            const added = res.added || [];
            if (added.length) {
                $('#s3-progress').show();
                const ep = scanMode === 'full' ? 'index.php?action=autoexplore_project' : 'index.php?action=index_project_files_only';
                for (let i = 0; i < added.length; i++) {
                    const pct = Math.round(((i + 1) / added.length) * 100);
                    $('#s3-prog-lbl').text(S3_T.prog.replace('{cur}', i + 1).replace('{total}', added.length).replace('{name}', added[i]));
                    $('#s3-prog-pct').text(pct + '%'); $('#s3-prog-fill').css('width', pct + '%');
                    try { await $.post(ep, { project: added[i] }); } catch (e) {}
                }
            }
            window.location.href = TOUR_URL;
        });
        loadDir(WEBROOT_PATH);
        </script>
        </body>
        </html>
        <?php
    }
}

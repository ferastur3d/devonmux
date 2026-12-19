<?php
declare(strict_types=1);
$cssVer = @filemtime(ADMIN_PATH . '/assets/css/app.css') ?: 1;
$jsVer  = @filemtime(ADMIN_PATH . '/assets/js/app.js') ?: 1;
$providerKeys = array_keys($catalog['providers'] ?? []);
?>
<!DOCTYPE html>
<html lang="<?= Security::e($L->code) ?>" data-theme="<?= Security::e($theme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Security::e($_SESSION['csrf_token']) ?>">
    <title><?= Security::e(__('app.title')) ?></title>
    <link rel="icon" href="<?= Security::e($logotipo) ?>" type="image/png">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/codemirror.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/theme/dracula.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/theme/eclipse.min.css">
    <link rel="stylesheet" href="assets/css/app.css?v=<?= (int)$cssVer ?>">

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/codemirror.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/xml/xml.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/javascript/javascript.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/css/css.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/htmlmixed/htmlmixed.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/clike/clike.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/php/php.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/sql/sql.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/addon/edit/matchbrackets.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/addon/search/searchcursor.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/addon/selection/active-line.min.js"></script>
</head>
<body>

<header class="topbar">
    <a href="index.php" class="brand" title="<?= Security::e(__('app.subtitle')) ?>">
        <img src="<?= Security::e($logotipo) ?>" alt="Logo" onerror="this.style.display='none'">
        <span><?= Security::e(__('app.title')) ?></span>
    </a>

    <nav class="nav-bar">
        <button class="nav-btn active" data-view="dashboard" title="<?= Security::e(__('nav.dashboard_tip')) ?>">
            <i class="fa-solid fa-house"></i> <span><?= Security::e(__('nav.dashboard')) ?></span>
        </button>
        <button class="nav-btn" data-view="projects" title="<?= Security::e(__('nav.projects_tip')) ?>">
            <i class="fa-solid fa-cubes"></i> <span><?= Security::e(__('nav.projects')) ?></span>
        </button>
        <button class="nav-btn" data-view="auditor" title="<?= Security::e(__('nav.auditor_tip')) ?>">
            <i class="fa-solid fa-shield-halved"></i> <span><?= Security::e(__('nav.auditor')) ?></span>
        </button>
        <button class="nav-btn" data-view="ide" title="<?= Security::e(__('nav.ide_tip')) ?>">
            <i class="fa-solid fa-code"></i> <span><?= Security::e(__('nav.ide')) ?></span>
        </button>
        <button class="nav-btn" data-view="agents" title="<?= Security::e(__('nav.agents_tip')) ?>">
            <i class="fa-solid fa-robot"></i> <span><?= Security::e(__('nav.agents')) ?></span>
        </button>
        <button class="nav-btn" data-view="settings" title="<?= Security::e(__('nav.settings_tip')) ?>">
            <i class="fa-solid fa-sliders"></i> <span><?= Security::e(__('nav.settings')) ?></span>
        </button>
    </nav>

    <div style="display:flex; gap:8px; align-items:center;">
        <button type="button" id="topbar-voice-btn" class="btn btn-sm" onclick="VoiceCopilot.toggle()" title="<?= Security::e(__('nav.voice_tip')) ?>">
            <i class="fa-solid fa-microphone"></i> <span><?= Security::e(__('nav.voice')) ?></span>
        </button>
        <button type="button" class="btn btn-sm" onclick="App.openSectionHelp()" title="<?= Security::e(__('nav.help_tip')) ?>">
            <i class="fa-solid fa-circle-question"></i> <span><?= Security::e(__('nav.help')) ?></span>
        </button>
        <select id="top-lang-switch" class="inp" style="width:auto; padding:6px 10px;" title="<?= Security::e(__('nav.lang_tip')) ?>" onchange="window.location.href='?lang='+encodeURIComponent(this.value)">
            <?php foreach ($availLangs as $al): ?>
                <option value="<?= Security::e($al['code']) ?>" <?= $al['code'] === $L->code ? 'selected' : '' ?>><?= Security::e($al['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <a href="logout.php" class="btn btn-danger" title="<?= Security::e(__('nav.logout_tip')) ?>">
            <i class="fa-solid fa-right-from-bracket"></i> <span><?= Security::e(__('nav.logout')) ?></span>
        </a>
    </div>
</header>

<main class="main-wrap" id="main-wrap">

    <!-- 1. DASHBOARD -->
    <section id="view-dashboard" class="view-pane active">
        <div class="hero-box">
            <div>
                <h1><i class="fa-solid fa-shield-virus"></i> <?= Security::e(__('dash.hero_title')) ?></h1>
                <p><?= Security::e(__('dash.hero_desc')) ?></p>
                <small style="color:#94a3b8; display:block; margin-top:6px;"><i class="fa-solid fa-folder-tree"></i> <?= Security::e(__('auto.root_info')) ?> <code><?= Security::e(PROJECTS_ROOT) ?></code></small>
            </div>
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <?php if ($isAdmin): ?>
                <button class="btn btn-success" onclick="App.modalAddFolder()" title="<?= Security::e(__('folder.add_tip')) ?>">
                    <i class="fa-solid fa-folder-plus"></i> <?= Security::e(__('folder.add_btn')) ?>
                </button>
                <button class="btn btn-warning" id="btn-autoexplore-all" title="<?= Security::e(__('auto.scan_all_tip')) ?>">
                    <i class="fa-solid fa-magnifying-glass-chart"></i> <?= Security::e(__('auto.scan_all_btn')) ?>
                </button>
                <?php endif; ?>
                <button class="btn btn-primary" onclick="App.goView('ide')" title="<?= Security::e(__('nav.ide_tip')) ?>">
                    <i class="fa-solid fa-code"></i> <?= Security::e(__('nav.ide')) ?>
                </button>
            </div>
        </div>

        <div id="autoexplore-progress" class="progress-bar-wrap">
            <div style="display:flex; justify-content:space-between; align-items:center; font-size:0.86rem; font-weight:700;">
                <span id="autoexplore-label"><i class="fa-solid fa-spinner fa-spin"></i> <?= Security::e(__('auto.progress_title')) ?></span>
                <span id="autoexplore-pct">0%</span>
            </div>
            <div class="progress-track"><div id="autoexplore-fill" class="progress-fill"></div></div>
        </div>

        <div class="kpi-grid">
            <div class="kpi-card" title="<?= Security::e(__('dash.kpi_apps_tip')) ?>">
                <div class="kpi-icon" style="background:linear-gradient(135deg,#38bdf8,#2563eb);"><i class="fa-solid fa-layer-group"></i></div>
                <div><div class="kpi-val" id="kpi-apps"><?= count($projects) ?></div><div class="kpi-lbl"><?= Security::e(__('dash.kpi_apps')) ?></div></div>
            </div>
            <div class="kpi-card" title="<?= Security::e(__('dash.kpi_files_tip')) ?>">
                <div class="kpi-icon" style="background:linear-gradient(135deg,#8b5cf6,#6366f1);"><i class="fa-solid fa-file-code"></i></div>
                <div><div class="kpi-val" id="kpi-files"><?= $totalFilesReg ?></div><div class="kpi-lbl"><?= Security::e(__('dash.kpi_files')) ?></div></div>
            </div>
            <div class="kpi-card" title="<?= Security::e(__('dash.kpi_critical_tip')) ?>">
                <div class="kpi-icon" style="background:linear-gradient(135deg,#ef4444,#b91c1c);"><i class="fa-solid fa-triangle-exclamation"></i></div>
                <div><div class="kpi-val" id="kpi-risks"><?= $openRisksTotal ?></div><div class="kpi-lbl"><?= Security::e(__('dash.kpi_critical')) ?></div></div>
            </div>
            <div class="kpi-card" title="<?= Security::e(__('dash.kpi_tasks_tip')) ?>">
                <div class="kpi-icon" style="background:linear-gradient(135deg,#f59e0b,#d97706);"><i class="fa-solid fa-list-check"></i></div>
                <div><div class="kpi-val" id="kpi-tasks"><?= $pendTasksTotal ?></div><div class="kpi-lbl"><?= Security::e(__('dash.kpi_tasks')) ?></div></div>
            </div>
            <div class="kpi-card" title="<?= Security::e(__('dash.kpi_models_tip')) ?>">
                <div class="kpi-icon" style="background:linear-gradient(135deg,#10b981,#059669);"><i class="fa-solid fa-microchip"></i></div>
                <div><div class="kpi-val"><?= $activeModelsTotal ?></div><div class="kpi-lbl"><?= Security::e(__('dash.kpi_models')) ?></div></div>
            </div>
        </div>

        <div class="panel-card">
            <h3 style="margin-bottom:14px;"><i class="fa-solid fa-cubes" style="color:var(--primary)"></i> <?= Security::e(__('dash.apps_table_title')) ?> (<?= count($projects) ?>)</h3>
            <?php if (empty($projects)): ?>
                <div id="dash-projects-wrap">
                    <div style="padding:24px; border:2px dashed var(--primary); border-radius:12px; text-align:center;">
                        <h3 style="margin-bottom:8px;"><i class="fa-solid fa-folder-open" style="color:var(--primary)"></i> <?= Security::e(__('folder.empty_title')) ?></h3>
                        <p style="color:var(--text-dim); margin-bottom:14px;"><?= Security::e(__('folder.empty_desc')) ?></p>
                        <?php if ($isAdmin): ?>
                        <button class="btn btn-primary" onclick="App.modalAddFolder()"><i class="fa-solid fa-folder-plus"></i> <?= Security::e(__('folder.empty_cta')) ?></button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
                <div id="dash-projects-wrap"></div>
            <?php endif; ?>
        </div>
    </section>

    <!-- 2. APLICACIONES + FICHA CON SOLAPAS -->
    <section id="view-projects" class="view-pane">
        <div id="projects-list-panel">
            <div class="hero-box" style="padding:18px 24px;">
                <div>
                    <h1><i class="fa-solid fa-cubes"></i> <?= Security::e(__('proj.title')) ?></h1>
                    <p><?= Security::e(__('proj.subtitle')) ?></p>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <?php if ($isAdmin): ?>
                    <button class="btn btn-success" onclick="App.modalAddFolder()"><i class="fa-solid fa-folder-plus"></i> <?= Security::e(__('folder.add_btn_short')) ?></button>
                    <?php endif; ?>
                    <button class="btn btn-warning" onclick="App.runAutoExploreAll()" title="<?= Security::e(__('auto.scan_all_tip')) ?>">
                        <i class="fa-solid fa-magnifying-glass-chart"></i> <?= Security::e(__('auto.scan_all_btn')) ?>
                    </button>
                </div>
            </div>
            <div class="panel-card" id="apps-table-wrap"></div>
        </div>

        <div id="project-ficha-panel" style="display:none;">
            <div class="hero-box" style="padding:18px 24px;">
                <div>
                    <div style="margin-bottom:8px;">
                        <button class="btn btn-sm" onclick="App.closeFicha()" title="<?= Security::e(__('ficha.back_tip')) ?>">
                            <i class="fa-solid fa-arrow-left"></i> <?= Security::e(__('ficha.back')) ?>
                        </button>
                    </div>
                    <h1><i class="fa-solid fa-folder-open"></i> <?= Security::e(__('ficha.title_prefix')) ?> <span id="ficha-title-name"></span></h1>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button class="btn btn-success" id="btn-ficha-audit" title="<?= Security::e(__('ficha.audit_tip')) ?>"><i class="fa-solid fa-shield-halved"></i> <?= Security::e(__('ficha.audit_btn')) ?></button>
                    <button class="btn btn-warning" id="btn-ficha-report" title="<?= Security::e(__('ficha.report_tip')) ?>"><i class="fa-solid fa-file-pdf"></i> <?= Security::e(__('ficha.report_btn')) ?></button>
                    <button class="btn btn-primary" id="btn-ficha-ide" title="<?= Security::e(__('ficha.ide_tip')) ?>"><i class="fa-solid fa-code"></i> <?= Security::e(__('ficha.ide_btn')) ?></button>
                </div>
            </div>

            <div class="panel-card">
                <div style="display:grid; grid-template-columns: 2fr 1fr; gap:14px; align-items:end;">
                    <div>
                        <label class="lbl"><?= Security::e(__('ficha.purpose_label')) ?></label>
                        <textarea id="ficha-purpose" class="inp" rows="2" placeholder="<?= Security::e(__('ficha.purpose_ph')) ?>"></textarea>
                    </div>
                    <div>
                        <label class="lbl"><?= Security::e(__('ficha.status_label')) ?></label>
                        <select id="ficha-status" class="inp">
                            <option value="sin_terminar"><?= Security::e(__('proj.status_unfinished')) ?></option>
                            <option value="con_errores"><?= Security::e(__('proj.status_errors')) ?></option>
                            <option value="avanzado"><?= Security::e(__('proj.status_advanced')) ?></option>
                            <option value="testeando"><?= Security::e(__('proj.status_testing')) ?></option>
                            <option value="terminado"><?= Security::e(__('proj.status_done')) ?></option>
                        </select>
                    </div>
                </div>
                <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:10px;">
                    <button class="btn" id="btn-ficha-autofill" title="<?= Security::e(__('ficha.autofill_tip')) ?>"><i class="fa-solid fa-wand-magic-sparkles"></i> <?= Security::e(__('ficha.autofill_btn')) ?></button>
                    <button class="btn btn-primary" id="btn-ficha-save" title="<?= Security::e(__('ficha.save_tip')) ?>"><i class="fa-solid fa-floppy-disk"></i> <?= Security::e(__('ficha.save_btn')) ?></button>
                </div>
            </div>

            <div class="folder-tabs" id="ficha-folder-tabs">
                <button class="folder-tab active" data-tab="findings" title="<?= Security::e(__('tab.findings_tip')) ?>"><i class="fa-solid fa-bug"></i> <span><?= Security::e(__('tab.findings')) ?></span> <span class="tab-badge" id="badge-findings">0</span></button>
                <button class="folder-tab" data-tab="tasks" title="<?= Security::e(__('tab.tasks_tip')) ?>"><i class="fa-solid fa-list-check"></i> <span><?= Security::e(__('tab.tasks')) ?></span> <span class="tab-badge" id="badge-tasks">0</span></button>
                <button class="folder-tab" data-tab="reports" title="<?= Security::e(__('tab.reports_tip')) ?>"><i class="fa-solid fa-file-contract"></i> <span><?= Security::e(__('tab.reports')) ?></span> <span class="tab-badge" id="badge-reports">0</span></button>
                <button class="folder-tab" data-tab="files" title="<?= Security::e(__('tab.files_tip')) ?>"><i class="fa-solid fa-file-code"></i> <span><?= Security::e(__('tab.files')) ?></span> <span class="tab-badge" id="badge-files">0</span></button>
                <button class="folder-tab" data-tab="changelog" title="<?= Security::e(__('tab.changelog_tip')) ?>"><i class="fa-solid fa-clock-rotate-left"></i> <span><?= Security::e(__('tab.changelog')) ?></span> <span class="tab-badge" id="badge-changelog">0</span></button>
                <button class="folder-tab" data-tab="chats" title="<?= Security::e(__('tab.chats_tip')) ?>"><i class="fa-solid fa-comments"></i> <span><?= Security::e(__('tab.chats')) ?></span> <span class="tab-badge" id="badge-chats">0</span></button>
            </div>

            <div class="folder-body">
                <div class="tab-list-header">
                    <h3 id="ficha-tab-title"></h3>
                    <button class="btn btn-primary" id="ficha-tab-new-btn"></button>
                </div>
                <div id="ficha-tab-content"></div>
            </div>
        </div>
    </section>

    <!-- 3. AUDITORÍA GLOBAL -->
    <section id="view-auditor" class="view-pane">
        <div class="hero-box">
            <div>
                <h1><i class="fa-solid fa-shield-halved"></i> <?= Security::e(__('audit.title')) ?></h1>
                <p><?= Security::e(__('audit.subtitle')) ?></p>
            </div>
        </div>
        <div class="panel-card">
            <div style="display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end;">
                <div style="flex:1; min-width:240px;">
                    <label class="lbl"><?= Security::e(__('audit.select_app')) ?></label>
                    <select id="audit-project-select" class="inp">
                        <?php foreach ($projects as $p): ?>
                            <option value="<?= Security::e($p['name']) ?>" <?= $p['name'] === $activeProject ? 'selected' : '' ?>><?= Security::e($p['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-success" id="btn-run-global-audit" title="<?= Security::e(__('audit.run_tip')) ?>"><i class="fa-solid fa-radar"></i> <?= Security::e(__('audit.run_btn')) ?></button>
                <button class="btn btn-primary" id="btn-run-deep-ai-audit" title="<?= Security::e(__('audit.deep_ai_tip')) ?>"><i class="fa-solid fa-wand-magic-sparkles"></i> <?= Security::e(__('audit.deep_ai_btn')) ?></button>
                <button class="btn btn-warning" id="btn-export-global-report" title="<?= Security::e(__('ficha.report_tip')) ?>"><i class="fa-solid fa-file-export"></i> <?= Security::e(__('audit.export_btn')) ?></button>
            </div>
        </div>
        <div class="panel-card"><div id="global-audit-table-wrap"></div></div>
    </section>

    <!-- 4. EDITOR IDE -->
    <section id="view-ide" class="view-pane">
        <div class="ide-shell">
            <aside class="ide-col-proj">
                <div class="ide-head">
                    <span><i class="fa-solid fa-cubes"></i> <?= Security::e(__('ide.projects_title')) ?> (<?= count($projects) ?>)</span>
                    <?php if ($isAdmin): ?>
                    <button class="btn btn-warning btn-sm" onclick="App.runAutoExploreAll()" title="<?= Security::e(__('auto.scan_all_tip')) ?>"><i class="fa-solid fa-rotate"></i></button>
                    <?php endif; ?>
                </div>
                <div style="padding:6px;"><input type="text" id="ide-filter-proj" class="inp" style="padding:5px 8px; font-size:0.78rem;" placeholder="<?= Security::e(__('ide.search_proj')) ?>"></div>
                <div class="ide-scroll" id="ide-proj-list">
                    <?php foreach ($projects as $p): ?>
                        <div class="ide-item js-ide-proj <?= $p['name'] === $activeProject ? 'active' : '' ?>" data-project="<?= Security::e($p['name']) ?>">
                            <span><i class="fa-regular fa-folder"></i> <?= Security::e($p['label']) ?></span>
                            <?php if ($p['risks'] > 0): ?><span class="pill sev-critical"><?= (int)$p['risks'] ?></span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </aside>

            <aside class="ide-col-files">
                <div class="ide-head">
                    <span id="ide-active-proj-label" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:120px;"><?= Security::e($projects[$activeProject]['label'] ?? $activeProject) ?></span>
                    <div style="display:flex; gap:4px;">
                        <button class="btn btn-sm ide-write-btn" onclick="IDE.promptNewFolder()" title="<?= Security::e(__('ide.new_folder_tip')) ?>">
                            <i class="fa-solid fa-folder-plus"></i> <?= Security::e(__('ide.new_folder')) ?>
                        </button>
                        <button class="btn btn-danger btn-sm ide-write-btn" id="ide-del-folder-btn" onclick="IDE.promptDeleteSelectedFolder()" title="<?= Security::e(__('folder.delete_tip')) ?>" disabled>
                            <i class="fa-solid fa-folder-minus"></i>
                        </button>
                        <button class="btn btn-primary btn-sm ide-write-btn" onclick="IDE.promptNewFile()" title="<?= Security::e(__('ide.new_file_tip')) ?>">
                            <i class="fa-solid fa-file-circle-plus"></i> <?= Security::e(__('ide.new_file')) ?>
                        </button>
                    </div>
                </div>
                <div style="padding:6px;"><input type="text" id="ide-filter-file" class="inp" style="padding:5px 8px; font-size:0.78rem;" placeholder="<?= Security::e(__('ide.search_file')) ?>"></div>
                <div class="ide-scroll" id="ide-file-list"></div>
            </aside>

            <div class="ide-col-editor">
                <div id="ide-ghost-banner" style="display:none; background:#3b0764; color:#f8fafc; padding:8px 14px; justify-content:space-between; align-items:center; font-size:0.8rem;">
                    <span><i class="fa-solid fa-ghost"></i> <?= Security::e(__('ide.ghost_banner')) ?></span>
                    <div style="display:flex; gap:6px;">
                        <button class="btn btn-sm" onclick="IDE.previewActiveGhost()"><i class="fa-solid fa-eye"></i> <?= Security::e(__('btn.preview')) ?></button>
                        <button class="btn btn-primary btn-sm ide-write-btn" onclick="IDE.materializeActiveGhost()"><i class="fa-solid fa-file-export"></i> <?= Security::e(__('btn.materialize')) ?></button>
                    </div>
                </div>

                <div class="editor-toolbar">
                    <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                        <span style="font-size:0.82rem; color:var(--text-dim);"><?= Security::e(__('ide.active_file')) ?> <strong id="ide-current-file" style="color:var(--text)"><?= Security::e($activeFile) ?></strong></span>
                        <button type="button" class="btn btn-sm" onclick="IDE.copyActiveFilePath()" title="<?= Security::e(__('ide.copy_path_tip')) ?>"><i class="fa-solid fa-copy"></i></button>
                        <span id="ide-readonly-badge" class="pill sev-critical" style="display:none;"><i class="fa-solid fa-lock"></i> <?= Security::e(__('folder.readonly_badge')) ?></span>
                        <span id="ide-dirty-badge" class="pill sev-medium" style="display:none;"><?= Security::e(__('ide.dirty')) ?></span>
                        <button class="btn btn-sm ide-write-btn" onclick="IDE.renameActive()" title="<?= Security::e(__('ide.rename_tip')) ?>"><i class="fa-solid fa-i-cursor"></i> <?= Security::e(__('ide.rename')) ?></button>
                        <button class="btn btn-danger btn-sm ide-write-btn" onclick="IDE.deleteActive()" title="<?= Security::e(__('btn.delete_tip')) ?>"><i class="fa-solid fa-trash"></i></button>
                        <?php if (count($projects) > 1): ?>
                            <select id="ide-ficha-proj-select" class="inp" style="width:auto; max-width:160px; padding:4px 8px; font-size:0.78rem;" title="<?= Security::e(__('ide.open_ficha_tip')) ?>">
                                <?php foreach ($projects as $p): ?>
                                    <option value="<?= Security::e($p['name']) ?>" <?= $p['name'] === $activeProject ? 'selected' : '' ?>><?= Security::e($p['label']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm" onclick="IDE.openSelectedFicha()" title="<?= Security::e(__('ide.open_ficha_tip')) ?>"><i class="fa-solid fa-folder-open"></i> <?= Security::e(__('ide.open_ficha')) ?></button>
                    </div>
                    <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                        <span class="ide-goto-inline">
                            <input type="number" id="ide-goto-input" class="inp inp-xs" style="width:68px; min-width:68px;" min="1" placeholder="<?= Security::e(__('ide.goto_line_ph')) ?>">
                            <button type="button" id="ide-goto-btn" class="btn btn-sm"><i class="fa-solid fa-arrow-turn-down"></i> <?= Security::e(__('ide.goto_line_btn')) ?></button>
                            <button type="button" id="ide-wrap-btn" class="btn btn-sm toggle-btn active" title="<?= Security::e(__('ide.wrap_toggle')) ?>"><i class="fa-solid fa-align-left"></i> Wrap</button>
                        </span>
                        <select id="ide-model-select" class="inp" style="width:auto; padding:5px 8px; font-size:0.78rem;">
                            <option value="auto">Auto (Cascade)</option>
                            <?php foreach ($chatModels as $cm): ?>
                                <option value="<?= Security::e($cm['model_id']) ?>" <?= $cm['model_id'] === $selectedModel ? 'selected' : '' ?>>
                                    #<?= (int)$cm['priority'] ?> [<?= Security::e(strtoupper($cm['provider'])) ?>] <?= Security::e($cm['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" id="ide-save-note" class="inp" style="width:125px; padding:5px 8px; font-size:0.78rem;" placeholder="<?= Security::e(__('ide.note_ph')) ?>">
                        <button class="btn btn-primary btn-sm ide-write-btn" onclick="IDE.saveActive()" title="<?= Security::e(__('ide.save_tip')) ?>"><i class="fa-solid fa-floppy-disk"></i> <?= Security::e(__('btn.save')) ?></button>
                    </div>
                </div>

                <!-- BARRA DE BÚSQUEDA Y REEMPLAZO DEL IDE -->
                <div class="editor-searchbar" id="ide-search-bar">
                    <div class="search-group">
                        <i class="fa-solid fa-magnifying-glass" style="color:var(--text-dim); font-size:0.78rem;"></i>
                        <input type="text" id="ide-find-input" class="inp inp-xs" placeholder="<?= Security::e(__('ide.find_ph')) ?>">
                        <button type="button" id="ide-find-case" class="btn btn-sm toggle-btn" title="<?= Security::e(__('ide.match_case')) ?>">Aa</button>
                        <button type="button" id="ide-find-regex" class="btn btn-sm toggle-btn" title="<?= Security::e(__('ide.regex')) ?>">.*</button>
                        <span id="ide-find-count" class="match-counter">0/0</span>
                        <button type="button" id="ide-find-prev" class="btn btn-sm" title="<?= Security::e(__('ide.find_prev')) ?>"><i class="fa-solid fa-chevron-up"></i></button>
                        <button type="button" id="ide-find-next" class="btn btn-sm" title="<?= Security::e(__('ide.find_next')) ?>"><i class="fa-solid fa-chevron-down"></i></button>
                    </div>
                    <div class="search-group">
                        <input type="text" id="ide-replace-input" class="inp inp-xs ide-write-btn" placeholder="<?= Security::e(__('ide.replace_ph')) ?>">
                        <button type="button" id="ide-replace-one" class="btn btn-sm ide-write-btn"><?= Security::e(__('ide.replace_one')) ?></button>
                        <button type="button" id="ide-replace-all" class="btn btn-sm ide-write-btn"><?= Security::e(__('ide.replace_all')) ?></button>
                    </div>
                </div>

                <div id="ide-code-wrap" class="cm-box"><textarea id="ide-textarea"></textarea></div>

                <div id="ide-image-wrap" style="display:none; flex:1; flex-direction:column; overflow:auto; padding:16px; gap:12px;">
                    <div style="background:#040711; border-radius:10px; padding:16px; text-align:center; max-height:48vh;">
                        <img id="ide-img-preview" src="" alt="Preview" style="max-width:100%; max-height:44vh; object-fit:contain;">
                    </div>
                    <div class="panel-card" style="margin:0;">
                        <label class="lbl"><?= Security::e(__('ide.img_desc_title')) ?></label>
                        <div style="display:flex; gap:8px; margin-bottom:10px;">
                            <input type="text" id="ide-img-desc" class="inp" placeholder="<?= Security::e(__('ide.img_desc_ph')) ?>">
                            <button class="btn btn-primary ide-write-btn" onclick="IDE.saveImageDesc()"><i class="fa-solid fa-floppy-disk"></i> <?= Security::e(__('btn.save')) ?></button>
                        </div>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <select id="ide-img-model" class="inp" style="width:auto;">
                                <option value="auto">Auto (Image Cascade)</option>
                                <?php foreach ($imgModels as $im): ?>
                                    <option value="<?= Security::e($im['model_id']) ?>">#<?= (int)$im['priority'] ?> [<?= Security::e(strtoupper($im['provider'])) ?>] <?= Security::e($im['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" id="ide-img-prompt" class="inp" style="flex:1;" placeholder="<?= Security::e(__('ide.img_ai_ph')) ?>">
                            <button class="btn btn-success ide-write-btn" onclick="IDE.editImageAI()"><i class="fa-solid fa-wand-magic-sparkles"></i> <?= Security::e(__('ide.img_ai_btn')) ?></button>
                        </div>
                    </div>
                </div>

                <div id="ide-pdf-wrap" style="display:none; flex:1;"><iframe id="ide-pdf-frame" src="" style="width:100%; height:100%; border:none;"></iframe></div>
            </div>
        </div>
    </section>

    <!-- 5. AGENTES Y HABILIDADES -->
    <section id="view-agents" class="view-pane">
        <div class="hero-box" style="padding:18px 24px;">
            <div>
                <h1><i class="fa-solid fa-robot"></i> <?= Security::e(__('agents.title')) ?></h1>
                <p><?= Security::e(__('agents.subtitle')) ?></p>
            </div>
        </div>
        <div class="folder-tabs" id="agents-folder-tabs">
            <button class="folder-tab active" data-atab="agents"><i class="fa-solid fa-brain"></i> <span><?= Security::e(__('agents.tab_agents')) ?></span> <span class="tab-badge" id="badge-agents"><?= count($agentsList) ?></span></button>
            <button class="folder-tab" data-atab="skills"><i class="fa-solid fa-graduation-cap"></i> <span><?= Security::e(__('agents.tab_skills')) ?></span> <span class="tab-badge" id="badge-skills"><?= count($skillsList) ?></span></button>
        </div>
        <div class="folder-body">
            <div class="tab-list-header">
                <h3 id="agents-tab-title"><?= Security::e(__('agents.list_title')) ?></h3>
                <?php if ($isAdmin): ?>
                <button class="btn btn-primary" id="agents-tab-new-btn"><i class="fa-solid fa-plus"></i> <?= Security::e(__('agents.new_btn')) ?></button>
                <?php endif; ?>
            </div>
            <div id="agents-tab-content"></div>
        </div>
    </section>

    <!-- 6. AJUSTES -->
    <section id="view-settings" class="view-pane">
        <div class="hero-box" style="padding:18px 24px;">
            <div>
                <h1><i class="fa-solid fa-sliders"></i> <?= Security::e(__('set.title')) ?></h1>
                <p><?= Security::e(__('set.subtitle')) ?></p>
            </div>
        </div>

        <div class="folder-tabs" id="settings-folder-tabs">
            <?php if ($isAdmin): ?>
                <button class="folder-tab active" data-stab="keys"><i class="fa-solid fa-key"></i> <?= Security::e(__('set.tab_keys')) ?></button>
                <button class="folder-tab" data-stab="models"><i class="fa-solid fa-network-wired"></i> <?= Security::e(__('set.tab_models')) ?></button>
                <button class="folder-tab" data-stab="users"><i class="fa-solid fa-users-gear"></i> <?= Security::e(__('set.tab_users')) ?> <span class="tab-badge" id="badge-users">0</span></button>
            <?php endif; ?>
            <button class="folder-tab" data-stab="api"><i class="fa-solid fa-plug"></i> <?= Security::e(__('set.tab_api')) ?></button>
            <button class="folder-tab <?= !$isAdmin ? 'active' : '' ?>" data-stab="langs"><i class="fa-solid fa-language"></i> <?= Security::e(__('set.tab_langs')) ?></button>
            <button class="folder-tab" data-stab="system"><i class="fa-solid fa-shield-cat"></i> <?= Security::e(__('set.tab_system')) ?></button>
        </div>

        <div class="folder-body">
            <?php if ($isAdmin): ?>
            <div id="stab-keys" class="stab-pane">
                <p style="font-size:0.85rem; color:var(--text-dim); margin-bottom:14px;"><?= Security::e(__('set.keys_hint')) ?></p>
                <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(310px,1fr)); gap:14px;">
                    <?php foreach (($catalog['providers'] ?? []) as $pk => $pv): ?>
                        <?php $hasDef = !empty($pv['system_keys']['default']); $hasImg = !empty($pv['system_keys']['image']); $isLoc = !empty($pv['is_local']); ?>
                        <div class="panel-card" style="margin:0;" id="prov-card-<?= Security::e($pk) ?>">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; gap:6px;">
                                <strong><?= Security::e($pv['name']) ?></strong>
                                <div style="display:flex; gap:6px;">
                                    <button type="button" class="btn btn-primary btn-sm" onclick="App.syncProvider('<?= Security::e($pk) ?>')"><i class="fa-solid fa-rotate"></i> <?= Security::e(__('btn.sync')) ?></button>
                                    <a class="btn btn-sm" href="<?= Security::e($pv['api_url']) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                                </div>
                            </div>
                            <?php if (isset($pv['endpoint'])): ?>
                                <div style="display:grid; grid-template-columns:2fr 1fr; gap:6px; margin-bottom:8px;">
                                    <div><label class="lbl"><?= Security::e(__('set.local_endpoint')) ?></label><input type="text" id="endpoint_<?= Security::e($pk) ?>" class="inp" value="<?= Security::e($pv['endpoint']) ?>"></div>
                                    <div><label class="lbl"><?= Security::e(__('set.max_tokens')) ?></label><input type="number" id="ctx_<?= Security::e($pk) ?>" class="inp" value="<?= (int)($pv['ctx_tokens'] ?? 4096) ?>" min="1024" max="128000"></div>
                                </div>
                            <?php endif; ?>
                            <div id="key-status-<?= Security::e($pk) ?>" style="display:<?= $hasDef ? 'flex' : 'none' ?>; justify-content:space-between; align-items:center; background:var(--bg); border:1px solid var(--border); padding:7px 10px; border-radius:8px; margin-bottom:8px;">
                                <span class="pill st-fixed"><i class="fa-solid fa-circle-check"></i> <?= Security::e(__('set.key_active')) ?></span>
                                <div style="display:flex; gap:5px;">
                                    <button type="button" class="btn btn-sm" onclick="App.toggleKeyEdit('<?= Security::e($pk) ?>')"><i class="fa-solid fa-pen"></i></button>
                                    <button type="button" class="btn btn-danger btn-sm" onclick="App.deleteProviderKey('<?= Security::e($pk) ?>')"><i class="fa-solid fa-trash"></i></button>
                                </div>
                            </div>
                            <div id="key-edit-<?= Security::e($pk) ?>" style="display:<?= $hasDef ? 'none' : 'block' ?>; margin-bottom:8px;">
                                <input type="password" id="key_<?= Security::e($pk) ?>_default" class="inp" autocomplete="new-password" data-lpignore="true" placeholder="<?= $isLoc ? 'API Key (optional)' : Security::e(__('set.key_ph')) ?>">
                            </div>
                            <?php if (array_key_exists('image', $pv['system_keys'] ?? [])): ?>
                                <div style="display:flex; gap:6px; align-items:center;">
                                    <input type="password" id="key_<?= Security::e($pk) ?>_image" class="inp" autocomplete="new-password" data-lpignore="true" placeholder="<?= $hasImg ? Security::e(__('set.key_saved')) : Security::e(__('set.key_img_ph')) ?>">
                                    <?php if ($hasImg): ?><span class="pill st-fixed"><i class="fa-solid fa-image"></i> OK</span><?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button class="btn btn-primary" style="margin-top:16px;" onclick="App.saveKeys()"><i class="fa-solid fa-floppy-disk"></i> <?= Security::e(__('set.save_keys')) ?></button>
            </div>

            <div id="stab-models" class="stab-pane" style="display:none;">
                <p style="font-size:0.85rem; color:var(--text-dim); margin-bottom:12px;"><?= Security::e(__('set.models_hint')) ?></p>
                <div id="models-cascade-list" style="max-height:420px; overflow-y:auto; border:1px solid var(--border); border-radius:10px; padding:8px;">
                    <?php $allVisibleModels = array_merge($allChatMods, $allImgMods); ?>
                    <?php if (empty($allVisibleModels)): ?>
                        <div style="padding:16px; color:var(--text-dim); text-align:center;"><?= Security::e(__('set.no_models_hint')) ?></div>
                    <?php else: ?>
                        <?php foreach ($allVisibleModels as $m): ?>
                            <div class="model-prio-row" data-provider="<?= Security::e($m['provider']) ?>" data-model="<?= Security::e($m['model_id']) ?>" style="display:flex; justify-content:space-between; align-items:center; padding:8px; border-bottom:1px solid var(--border);">
                                <label style="display:flex; align-items:center; gap:10px; cursor:pointer;">
                                    <input type="checkbox" class="m-active" <?= $m['is_active'] ? 'checked' : '' ?>>
                                    <span class="pill st-open"><?= Security::e(strtoupper($m['provider'])) ?></span>
                                    <span class="pill sev-low"><?= Security::e($m['type']) ?></span>
                                    <strong><?= Security::e($m['name']) ?></strong>
                                    <small style="color:var(--text-dim);"><?= Security::e($m['model_id']) ?></small>
                                </label>
                                <div style="display:flex; align-items:center; gap:6px;">
                                    <small style="color:var(--text-dim)"><?= Security::e(__('set.order_lbl')) ?>:</small>
                                    <input type="number" class="inp m-prio" value="<?= (int)$m['priority'] ?>" min="1" max="99" style="width:74px; text-align:center;">
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:14px;">
                    <button class="btn btn-primary" onclick="App.saveModelsPrio()"><i class="fa-solid fa-floppy-disk"></i> <?= Security::e(__('set.save_models')) ?></button>
                    <button class="btn btn-success" onclick="App.refreshAllModels()"><i class="fa-solid fa-arrows-rotate"></i> <?= Security::e(__('set.refresh_all_models')) ?></button>
                </div>
            </div>

            <div id="stab-users" class="stab-pane" style="display:none;">
                <div class="tab-list-header">
                    <h3><i class="fa-solid fa-users-gear" style="color:var(--primary)"></i> <?= Security::e(__('set.users_title')) ?></h3>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <button class="btn btn-warning" onclick="App.generateRootPortal(false)" title="<?= Security::e(__('set.gen_portal_tip')) ?>"><i class="fa-solid fa-door-open"></i> <?= Security::e(__('set.gen_portal')) ?></button>
                        <button class="btn btn-primary" onclick="App.modalUser(null)"><i class="fa-solid fa-user-plus"></i> <?= Security::e(__('set.new_user')) ?></button>
                    </div>
                </div>
                <div id="users-access-wrap"></div>
            </div>
            <?php endif; ?>

            <div id="stab-api" class="stab-pane" style="display:none;">
                <h3 style="margin-bottom:6px;"><i class="fa-solid fa-plug" style="color:var(--primary)"></i> <?= Security::e(__('set.api_title')) ?></h3>
                <p style="font-size:0.84rem; color:var(--text-dim); margin-bottom:12px;"><?= Security::e(__('set.api_desc')) ?></p>
                <div style="background:var(--bg); border:1px solid var(--border); border-radius:10px; padding:10px 12px; margin-bottom:12px; font-size:0.8rem;">
                    <strong><?= Security::e(__('set.api_endpoint_lbl')) ?></strong>
                    <code id="api-bridge-url"></code>
                    <button type="button" class="btn btn-sm" style="margin-left:8px;" onclick="App.copyExternalAiPrompt()"><i class="fa-solid fa-copy"></i> <?= Security::e(__('set.api_copy_prompt')) ?></button>
                </div>
                <div style="display:flex; gap:8px; margin-bottom:12px;">
                    <input type="text" id="api-token-name" class="inp" placeholder="<?= Security::e(__('set.api_name_ph')) ?>">
                    <button type="button" class="btn btn-primary" onclick="App.createApiToken()" style="white-space:nowrap;"><i class="fa-solid fa-key"></i> <?= Security::e(__('set.api_create_btn')) ?></button>
                </div>
                <div id="api-token-revealed" style="display:none; background:rgba(16,185,129,0.14); border:1px solid var(--success); padding:10px 12px; border-radius:10px; margin-bottom:12px; font-size:0.82rem;"></div>
                <div id="api-tokens-list"></div>
            </div>

            <div id="stab-langs" class="stab-pane" style="<?= !$isAdmin ? '' : 'display:none;' ?>">
                <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:16px;">
                    <div class="panel-card" style="margin:0;">
                        <label class="lbl"><?= Security::e(__('set.lang_current')) ?></label>
                        <select id="settings-lang-select" class="inp" onchange="window.location.href='?lang='+encodeURIComponent(this.value)">
                            <?php foreach ($availLangs as $al): ?>
                                <option value="<?= Security::e($al['code']) ?>" <?= $al['code'] === $L->code ? 'selected' : '' ?>><?= Security::e($al['name']) ?> (<?= Security::e($al['code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($isAdmin): ?>
                    <div class="panel-card" style="margin:0;">
                        <label class="lbl"><?= Security::e(__('set.lang_upload')) ?></label>
                        <input type="file" id="lang-pack-file" class="inp" accept=".json,application/json" style="margin-bottom:10px;">
                        <button class="btn btn-primary" onclick="App.uploadLangPack()"><i class="fa-solid fa-upload"></i> <?= Security::e(__('set.lang_upload_btn')) ?></button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div id="stab-system" class="stab-pane" style="display:none;">
                <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:16px;">
                    <div class="panel-card" style="margin:0;">
                        <label class="lbl"><?= Security::e(__('set.theme_label')) ?></label>
                        <div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:8px;">
                            <button class="btn" onclick="App.setTheme('dark-blue')"><i class="fa-solid fa-circle" style="color:#38bdf8"></i> Cyber Blue</button>
                            <button class="btn" onclick="App.setTheme('dark-emerald')"><i class="fa-solid fa-circle" style="color:#34d399"></i> Emerald</button>
                            <button class="btn" onclick="App.setTheme('dark-violet')"><i class="fa-solid fa-circle" style="color:#c084fc"></i> Violet</button>
                            <button class="btn" onclick="App.setTheme('dark-amber')"><i class="fa-solid fa-circle" style="color:#fbbf24"></i> Amber</button>
                            <button class="btn" onclick="App.setTheme('light')"><i class="fa-solid fa-sun" style="color:#f59e0b"></i> Light</button>
                        </div>
                    </div>
                    <div class="panel-card" style="margin:0;">
                        <label class="lbl"><?= Security::e(__('set.security_check')) ?></label>
                        <ul style="list-style:none; font-size:0.84rem; display:flex; flex-direction:column; gap:6px; margin-top:8px;">
                            <li>WebRoot: <code><?= Security::e(PROJECTS_ROOT) ?></code></li>
                            <li>Panel: <code><?= Security::e(ADMIN_PATH) ?></code></li>
                            <li>PHP: <strong><?= Security::e(PHP_VERSION) ?></strong> | TOKEN_PARSE: <span class="pill <?= defined('TOKEN_PARSE') ? 'st-fixed' : 'sev-medium' ?>"><?= defined('TOKEN_PARSE') ? 'OK' : 'N/A' ?></span></li>
                            <li><code>config/.htaccess</code>: <span class="pill <?= is_file(ADMIN_PATH.'/config/.htaccess') ? 'st-fixed' : 'sev-critical' ?>"><?= is_file(ADMIN_PATH.'/config/.htaccess') ? 'OK' : 'Missing' ?></span></li>
                            <li><code>_backups/.htaccess</code>: <span class="pill <?= is_file(BACKUPS_DIR.'/.htaccess') ? 'st-fixed' : 'sev-critical' ?>"><?= is_file(BACKUPS_DIR.'/.htaccess') ? 'OK' : 'Missing' ?></span></li>
                            <li>Backups (.bak): <strong><?= $backupsCount ?></strong></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>

</main>

<button class="ai-fab" onclick="Copilot.toggle()" title="<?= Security::e(__('ide.copilot_title')) ?>"><i class="fa-solid fa-robot"></i></button>
<div class="ai-dock" id="ai-dock">
    <div style="padding:10px 14px; background:var(--grad-hero); color:#fff; display:flex; justify-content:space-between; align-items:center;">
        <strong><i class="fa-solid fa-wand-magic-sparkles"></i> <?= Security::e(__('ide.copilot_title')) ?></strong>
        <div style="display:flex; gap:6px;">
            <button class="btn btn-sm" id="copilot-voice-toggle" onclick="VoiceCopilot.toggle()" title="<?= Security::e(__('voice.btn_start')) ?>"><i class="fa-solid fa-microphone"></i></button>
            <button class="btn btn-sm" id="copilot-voice-stop-tts" onclick="VoiceCopilot.interruptAI(true)" title="<?= Security::e(__('voice.mute_ai')) ?>" style="display:none;"><i class="fa-solid fa-volume-xmark"></i></button>
            <button class="btn btn-sm" onclick="$('#copilot-trace').toggle()" title="Trace"><i class="fa-solid fa-terminal"></i></button>
            <button class="btn btn-sm" onclick="Copilot.toggle()"><i class="fa-solid fa-xmark"></i></button>
        </div>
    </div>
    <div id="voice-status-bar" class="voice-status-bar" style="display:none;">
        <span id="voice-status-text"><i class="fa-solid fa-wave-square"></i> <?= Security::e(__('voice.status_idle')) ?></span>
        <label style="display:flex; align-items:center; gap:5px; font-size:0.72rem; cursor:pointer;"><input type="checkbox" id="voice-bargein-chk" checked> <?= Security::e(__('voice.barge_in')) ?></label>
    </div>
    <div id="copilot-trace" class="copilot-trace"></div>
    <div style="padding:8px 12px; background:var(--surface-2); border-bottom:1px solid var(--border); display:flex; gap:8px; align-items:center;">
        <span style="font-size:0.74rem; color:var(--text-dim);"><?= Security::e(__('ide.copilot_skill')) ?></span>
        <select id="copilot-skill-select" class="inp" style="padding:4px 8px; font-size:0.78rem;">
            <option value="0"><?= Security::e(__('ide.copilot_none_skill')) ?></option>
            <?php foreach ($skillsList as $sk): ?>
                <option value="<?= (int)$sk['id'] ?>"><?= Security::e($sk['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="chat-stream" id="copilot-stream"></div>
    <div style="padding:10px; background:var(--surface-2); border-top:1px solid var(--border); display:flex; gap:6px;">
        <button class="btn" id="copilot-mic-btn" onclick="VoiceCopilot.toggle()" title="<?= Security::e(__('voice.btn_start')) ?>"><i class="fa-solid fa-microphone"></i></button>
        <input type="text" id="copilot-input" class="inp" placeholder="<?= Security::e(__('ide.copilot_ph')) ?>" onkeydown="if(event.key==='Enter') Copilot.send()">
        <button class="btn btn-primary" id="copilot-send-btn" onclick="Copilot.send()" title="<?= Security::e(__('ide.copilot_send_tip')) ?>"><i class="fa-solid fa-paper-plane"></i></button>
    </div>
</div>

<div id="tour-backdrop" class="tour-backdrop" style="display:none;">
    <div id="tour-card" class="tour-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
            <span class="pill sev-low" id="tour-step-badge">1 / 7</span>
            <button type="button" class="btn btn-sm" onclick="GuidedTour.stop()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <h3 id="tour-title" style="margin-bottom:8px;"></h3>
        <p id="tour-desc" style="font-size:0.86rem; color:var(--text-dim); line-height:1.5; margin-bottom:14px;"></p>
        <div id="tour-voice-cta" style="margin-bottom:12px; display:none;">
            <button type="button" class="btn btn-success" style="width:100%;" onclick="GuidedTour.activateVoiceWelcome()"><i class="fa-solid fa-microphone-lines"></i> <?= Security::e(__('tour.voice_offer')) ?></button>
        </div>
        <div style="display:flex; justify-content:space-between; gap:8px;">
            <button type="button" class="btn btn-sm" id="tour-prev" onclick="GuidedTour.prev()"><?= Security::e(__('tour.prev')) ?></button>
            <div style="display:flex; gap:6px;">
                <button type="button" class="btn btn-sm" onclick="GuidedTour.stop()"><?= Security::e(__('tour.skip')) ?></button>
                <button type="button" class="btn btn-primary btn-sm" id="tour-next" onclick="GuidedTour.next()"><?= Security::e(__('tour.next')) ?></button>
            </div>
        </div>
    </div>
</div>

<div id="modal-box" class="modal">
    <div class="modal-card" id="modal-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; border-bottom:1px solid var(--border); padding-bottom:8px;">
            <h3 id="modal-title"></h3>
            <button class="btn btn-sm" onclick="closeModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="modal-body"></div>
    </div>
</div>

<div id="toast-shelf"></div>

<script>
window.DICT = <?= json_encode($L->all(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
window.CSRF = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
window.HOST_PROJECTS = <?= json_encode(array_values($projects), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
window.NEEDS_AUTOEXPLORE = <?= $needsInitialAutoExplore ? 'true' : 'false' ?>;
window.IS_ADMIN = <?= $isAdmin ? 'true' : 'false' ?>;
window.ACTIVE_PROJECT_INIT = <?= json_encode($activeProject) ?>;
window.ACTIVE_FILE_INIT = <?= json_encode($activeFile) ?>;
window.PROVIDER_KEYS = <?= json_encode($providerKeys) ?>;
window.START_GUIDED_TOUR = <?= !empty($startGuidedTour) ? 'true' : 'false' ?>;
window.LANG_CODE = <?= json_encode($L->code) ?>;
</script>
<script src="assets/js/app.js?v=<?= (int)$jsVer ?>"></script>
</body>
</html>

$.ajaxSetup({ headers: { 'X-CSRF-Token': window.CSRF } });
$(document).ajaxError(function(_ev, xhr, settings) {
    if (settings && settings.url && settings.url.indexOf('action=chat_ai') !== -1) return;
    let msg = t('msg.error_generic');
    if (xhr && xhr.responseJSON && xhr.responseJSON.error) msg = xhr.responseJSON.error;
    toast(msg, 'error');
});

function t(key, vars) {
    let s = (window.DICT && window.DICT[key]) || key;
    if (vars) Object.keys(vars).forEach(k => { s = s.replace('{' + k + '}', vars[k]); });
    return s;
}
function esc(str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}
function toast(msg, type = 'success') {
    const el = $('<div class="toast ' + type + '"></div>').text(msg);
    $('#toast-shelf').append(el);
    setTimeout(() => el.fadeOut(250, () => el.remove()), 3500);
}
function statusLabel(st) {
    const map = {
        sin_terminar: t('proj.status_unfinished'),
        con_errores: t('proj.status_errors'),
        avanzado: t('proj.status_advanced'),
        testeando: t('proj.status_testing'),
        terminado: t('proj.status_done')
    };
    return map[st] || st;
}
function dtLangConfig() {
    return {
        search: t('dt.search'), lengthMenu: t('dt.lengthMenu'), info: t('dt.info'),
        infoEmpty: t('dt.infoEmpty'), infoFiltered: t('dt.infoFiltered'),
        zeroRecords: t('dt.zeroRecords'), emptyTable: t('dt.emptyTable'),
        paginate: { first: t('dt.first'), last: t('dt.last'), next: t('dt.next'), previous: t('dt.previous') }
    };
}
function closeModal() {
    $('#modal-box').hide();
    $('#modal-card').removeClass('modal-wide');
}
function dmModal(title, bodyHtml, onOk) {
    $('#modal-card').removeClass('modal-wide');
    $('#modal-title').text(title);
    $('#modal-body').html(
        bodyHtml +
        '<div style="display:flex;gap:8px;justify-content:flex-end;margin-top:14px">' +
        '<button type="button" class="btn" id="dm-cancel">' + esc(t('btn.cancel')) + '</button>' +
        '<button type="button" class="btn btn-primary" id="dm-ok">' + esc(t('btn.confirm')) + '</button></div>'
    );
    $('#modal-box').css('display', 'flex');
    $('#dm-cancel').off('click').on('click', () => closeModal());
    $('#dm-ok').off('click').on('click', () => onOk());
}
function dmPrompt(title, label, initial, cb) {
    dmModal(title, '<label class="lbl">' + esc(label) + '</label><input id="dm-input" class="inp" value="' + esc(initial || '') + '">', () => {
        const v = $('#dm-input').val().trim();
        closeModal();
        if (v) cb(v);
    });
    setTimeout(() => {
        const $in = $('#dm-input').focus();
        $in.off('keydown').on('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('#dm-ok').click(); } });
    }, 40);
}
function dmConfirm(title, msg, cb) {
    dmModal(title, '<p style="font-size:0.9rem;line-height:1.45;">' + esc(msg) + '</p>', () => {
        closeModal();
        cb();
    });
}

const App = {
    currentFichaProject: window.ACTIVE_PROJECT_INIT || '',
    currentFichaTab: 'findings',
    currentAgentsTab: 'agents',
    projectsList: window.HOST_PROJECTS || [],

    init() {
        $('.nav-btn').on('click', function() { App.goView($(this).data('view')); });
        App.renderProjectsTables(App.projectsList);

        $(document).on('click', '.js-open-ficha', function() { App.goView('projects'); App.openFicha($(this).data('project')); });
        $(document).on('click', '.js-quick-audit', function() {
            const p = $(this).data('project');
            App.goView('auditor');
            $('#audit-project-select').val(p);
            App.runGlobalAudit();
        });
        $(document).on('click', '.js-open-ide', function() {
            IDE.switchProject($(this).data('project'));
            App.goView('ide');
        });

        $('#btn-autoexplore-all').on('click', () => App.runAutoExploreAll());
        $('#ficha-folder-tabs .folder-tab').on('click', function() {
            $('#ficha-folder-tabs .folder-tab').removeClass('active');
            $(this).addClass('active');
            App.loadFichaTab($(this).data('tab'));
        });

        $('#btn-ficha-save').on('click', () => App.saveFichaMeta());
        $('#btn-ficha-autofill').on('click', () => App.autofillFicha());
        $('#btn-ficha-audit').on('click', () => App.runAuditOnFicha());
        $('#btn-ficha-report').on('click', () => window.open('index.php?action=export_report&project=' + encodeURIComponent(App.currentFichaProject), '_blank'));
        $('#btn-ficha-ide').on('click', () => { IDE.switchProject(App.currentFichaProject); App.goView('ide'); });

        $('#btn-run-global-audit').on('click', () => App.runGlobalAudit());
        $('#btn-run-deep-ai-audit').on('click', () => App.runDeepAIAudit());
        $('#btn-export-global-report').on('click', () => window.open('index.php?action=export_report&project=' + encodeURIComponent($('#audit-project-select').val()), '_blank'));

        $('#agents-folder-tabs .folder-tab').on('click', function() {
            $('#agents-folder-tabs .folder-tab').removeClass('active');
            $(this).addClass('active');
            App.loadAgentsTab($(this).data('atab'));
        });

        $('#settings-folder-tabs .folder-tab').on('click', function() {
            const st = $(this).data('stab');
            $('#settings-folder-tabs .folder-tab').removeClass('active');
            $(this).addClass('active');
            $('.stab-pane').hide();
            $('#stab-' + st).show();
            if (st === 'users') App.loadUsersTab();
            if (st === 'api') App.loadApiTokensTab();
        });

        IDE.init();

        if (window.START_GUIDED_TOUR) {
            setTimeout(() => GuidedTour.start(), 350);
        } else if (!App.projectsList.length && window.IS_ADMIN) {
            App.modalAddFolder();
        } else if (window.NEEDS_AUTOEXPLORE) {
            App.runAutoExploreAll();
        }
    },

    modalAddFolder() {
        $('#modal-card').removeClass('modal-wide');
        $('#modal-title').html('<i class="fa-solid fa-folder-plus" style="color:var(--primary)"></i> ' + esc(t('folder.modal_title')));
        $('#modal-body').html(
            '<div style="margin-bottom:10px;">' +
            '  <label class="lbl">' + esc(t('folder.cur_path')) + '</label>' +
            '  <div style="display:flex; gap:6px; margin-bottom:6px;" id="srv-drives"></div>' +
            '  <div style="display:flex; gap:6px;">' +
            '    <button type="button" class="btn btn-sm" id="srv-up-btn"><i class="fa-solid fa-level-up-alt"></i> ' + esc(t('folder.up')) + '</button>' +
            '    <input type="text" id="srv-cur-path" class="inp" readonly>' +
            '  </div>' +
            '</div>' +
            '<div id="srv-dir-list" style="max-height:200px; overflow-y:auto; border:1px solid var(--border); border-radius:8px; margin-bottom:12px; background:var(--bg);"></div>' +
            '<div style="border:1px solid var(--border); border-radius:10px; padding:12px; background:var(--surface-2); margin-bottom:12px;">' +
            '  <label class="lbl">' + esc(t('folder.perm_label')) + '</label>' +
            '  <label style="display:flex; gap:8px; align-items:center; font-size:0.84rem; margin:6px 0; cursor:pointer;"><input type="radio" name="fld_ro" value="1" checked> ' + esc(t('folder.perm_ro')) + '</label>' +
            '  <label style="display:flex; gap:8px; align-items:center; font-size:0.84rem; margin:6px 0; cursor:pointer;"><input type="radio" name="fld_ro" value="0"> ' + esc(t('folder.perm_rw')) + '</label>' +
            '  <label class="lbl" style="margin-top:10px;">' + esc(t('folder.split_label')) + '</label>' +
            '  <label style="display:flex; gap:8px; align-items:center; font-size:0.84rem; margin:6px 0; cursor:pointer;"><input type="radio" name="fld_split" value="1" checked> ' + esc(t('folder.split_yes')) + '</label>' +
            '  <label style="display:flex; gap:8px; align-items:center; font-size:0.84rem; margin:6px 0; cursor:pointer;"><input type="radio" name="fld_split" value="0"> ' + esc(t('folder.split_no')) + '</label>' +
            '</div>' +
            '<div style="display:flex; justify-content:flex-end; gap:8px;">' +
            '  <button type="button" class="btn" onclick="closeModal()">' + esc(t('btn.cancel')) + '</button>' +
            '  <button type="button" class="btn btn-primary" id="srv-confirm-add"><i class="fa-solid fa-check"></i> ' + esc(t('folder.confirm_add')) + '</button>' +
            '</div>'
        );

        let curDir = '', parentDir = '';
        const loadDir = (p) => {
            $('#srv-dir-list').html('<div style="padding:14px; text-align:center;"><i class="fa-solid fa-spinner fa-spin"></i></div>');
            $.getJSON('index.php?action=browse_server_dirs&path=' + encodeURIComponent(p || ''), res => {
                if (!res.success) return toast(res.error, 'error');
                curDir = res.current; parentDir = res.parent;
                $('#srv-cur-path').val(curDir);
                $('#srv-up-btn').prop('disabled', !parentDir);
                $('#srv-drives').html((res.drives || []).map(dr => '<button type="button" class="btn btn-sm js-drv" data-d="' + esc(dr) + '">' + esc(dr) + '</button>').join(''));
                let dh = '';
                (res.dirs || []).forEach(d => {
                    dh += '<div class="ide-item js-sdir" data-p="' + esc(d.path) + '"><span><i class="fa-solid fa-folder" style="color:var(--warning); margin-right:6px;"></i><strong>' + esc(d.name) + '</strong></span><small style="color:var(--text-dim)">' + esc(d.sub_count) + ' ' + esc(t('folder.sub_count')) + '</small></div>';
                });
                $('#srv-dir-list').html(dh || '<div style="padding:12px; color:var(--text-dim); font-size:0.8rem;">' + esc(t('folder.no_subs')) + '</div>');
            });
        };

        $('#modal-body').off('.srvb').on('click.srvb', '.js-drv', function() { loadDir($(this).data('d')); })
            .on('click.srvb', '.js-sdir', function() { loadDir($(this).data('p')); })
            .on('click.srvb', '#srv-up-btn', () => { if (parentDir) loadDir(parentDir); })
            .on('click.srvb', '#srv-confirm-add', async () => {
                const ro = $('input[name="fld_ro"]:checked').val();
                const sp = $('input[name="fld_split"]:checked').val();
                const res = await $.post('index.php?action=register_folder', { folder_path: curDir, read_only: ro, split_subfolders: sp });
                if (!res.success) return toast(res.error, 'error');
                closeModal();
                toast(res.message);
                const added = res.added || [];
                if (added.length) {
                    $('#autoexplore-progress').show();
                    for (let i = 0; i < added.length; i++) {
                        const pct = Math.round(((i + 1) / added.length) * 100);
                        $('#autoexplore-label').html('<i class="fa-solid fa-spinner fa-spin"></i> ' + esc(t('auto.progress_item', { cur: i + 1, total: added.length, name: added[i] })));
                        $('#autoexplore-pct').text(pct + '%');
                        $('#autoexplore-fill').css('width', pct + '%');
                        try { await $.post('index.php?action=autoexplore_project', { project: added[i] }); } catch (e) {}
                    }
                    setTimeout(() => $('#autoexplore-progress').fadeOut(350), 900);
                }
                App.refreshDashboard();
                setTimeout(() => location.reload(), 900);
            });

        loadDir('');
        $('#modal-box').css('display', 'flex');
    },

    renderProjectsTables(list) {
        if (!list.length) return;
        const build = (tableId) => {
            let h = '<table id="' + tableId + '" class="display" style="width:100%"><thead><tr>' +
                '<th>' + esc(t('proj.col_name')) + '</th>' +
                '<th>' + esc(t('proj.col_status')) + '</th>' +
                '<th>' + esc(t('proj.col_score')) + '</th>' +
                '<th>' + esc(t('proj.col_files')) + '</th>' +
                '<th>' + esc(t('proj.col_risks')) + '</th>' +
                '<th>' + esc(t('proj.col_tasks')) + '</th>' +
                '<th>' + esc(t('proj.col_updated')) + '</th>' +
                '<th>' + esc(t('proj.col_actions')) + '</th>' +
                '</tr></thead><tbody>';
            list.forEach(p => {
                const sc = (p.score !== null && p.score !== undefined) ? p.score + '/100' : '-';
                const scCls = p.score === null ? 'st-ignored' : (p.score >= 80 ? 'st-fixed' : (p.score >= 50 ? 'sev-medium' : 'sev-critical'));
                h += '<tr>' +
                    '<td><strong><i class="fa-regular fa-folder-open" style="color:var(--primary)"></i> ' + esc(p.label || p.name) + '</strong> ' + (p.read_only ? '<span class="pill sev-critical" title="' + esc(t('folder.readonly_badge')) + '"><i class="fa-solid fa-lock"></i> RO</span>' : '<span class="pill st-fixed" title="' + esc(t('folder.rw_badge')) + '">RW</span>') + '<br><small style="color:var(--text-dim)">' + esc(p.folder_path || '') + '</small></td>' +
                    '<td><span class="pill st-open">' + esc(statusLabel(p.meta_status)) + '</span></td>' +
                    '<td><span class="pill ' + scCls + '">' + esc(sc) + '</span></td>' +
                    '<td><strong>' + esc(p.files_count) + '</strong></td>' +
                    '<td><span class="pill ' + (p.risks > 0 ? 'sev-critical' : 'st-fixed') + '">' + esc(p.risks) + '</span></td>' +
                    '<td><span class="pill ' + (p.tasks > 0 ? 'st-pending' : 'st-fixed') + '">' + esc(p.tasks) + '</span></td>' +
                    '<td>' + esc(p.date) + '</td>' +
                    '<td style="display:flex; gap:5px; flex-wrap:wrap;">' +
                        '<button class="btn btn-primary btn-sm js-open-ficha" data-project="' + esc(p.name) + '" title="' + esc(t('proj.btn_record_tip')) + '"><i class="fa-solid fa-folder-tree"></i> ' + esc(t('proj.btn_record')) + '</button>' +
                        '<button class="btn btn-success btn-sm js-quick-audit" data-project="' + esc(p.name) + '" title="' + esc(t('proj.btn_audit_tip')) + '"><i class="fa-solid fa-shield-halved"></i></button>' +
                        '<button class="btn btn-sm js-open-ide" data-project="' + esc(p.name) + '" title="' + esc(t('proj.btn_ide_tip')) + '"><i class="fa-solid fa-code"></i></button>' +
                        (p.web_url ? '<a class="btn btn-sm" target="_blank" rel="noopener" href="' + esc(p.web_url) + '" title="' + esc(t('proj.btn_web_tip')) + '"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>' : '') +
                        (window.IS_ADMIN ? '<button class="btn btn-danger btn-sm js-unreg-proj" data-project="' + esc(p.name) + '" title="' + esc(t('folder.unreg_tip')) + '"><i class="fa-solid fa-unlink"></i></button>' : '') +
                    '</td></tr>';
            });
            h += '</tbody></table>';
            return h;
        };

        if ($('#dash-projects-wrap').length) {
            $('#dash-projects-wrap').html(build('dt-dash-projects'));
            $('#dt-dash-projects').DataTable({ pageLength: 10, language: dtLangConfig() });
        }
        $('#apps-table-wrap').html(build('dt-projects'));
        $('#dt-projects').DataTable({ pageLength: 15, language: dtLangConfig() });
        $(document).off('click.unreg').on('click.unreg', '.js-unreg-proj', function() {
            const p = $(this).data('project');
            dmConfirm(t('btn.confirm'), t('folder.unreg_confirm', { name: p }), () => {
                $.post('index.php?action=unregister_project', { project: p }, res => {
                    if (res.success) { toast(res.message); setTimeout(() => location.reload(), 600); }
                });
            });
        });
    },

    refreshDashboard() {
        $.getJSON('index.php?action=get_dashboard', res => {
            if (!res.success) return;
            $('#kpi-apps').text(res.kpis.apps);
            $('#kpi-files').text(res.kpis.files);
            $('#kpi-risks').text(res.kpis.risks);
            $('#kpi-tasks').text(res.kpis.tasks);
            App.projectsList = res.projects || [];
            App.renderProjectsTables(App.projectsList);
        });
    },

    async runAutoExploreAll() {
        if (!App.projectsList.length) return toast(t('auto.empty_hint'), 'error');
        try { await $.post('index.php?action=autoexplore_reset', {}); } catch (e) {}
        const total = App.projectsList.length;
        let totalFiles = 0;
        $('#autoexplore-progress').show();

        for (let i = 0; i < total; i++) {
            const p = App.projectsList[i];
            const pct = Math.round(((i + 1) / total) * 100);
            $('#autoexplore-label').html('<i class="fa-solid fa-spinner fa-spin"></i> ' + esc(t('auto.progress_item', { cur: i + 1, total, name: p.label || p.name })));
            $('#autoexplore-pct').text(pct + '%');
            $('#autoexplore-fill').css('width', pct + '%');
            try {
                const res = await $.post('index.php?action=autoexplore_project', { project: p.name });
                if (res && res.success) totalFiles += (res.files_indexed || 0);
            } catch (e) {}
        }

        setTimeout(() => $('#autoexplore-progress').fadeOut(350), 900);
        toast(t('auto.done', { apps: total, files: totalFiles }));
        App.refreshDashboard();
        if (IDE.project) IDE.refreshFiles();
    },

    goView(viewId) {
        $('.nav-btn').removeClass('active');
        $('.nav-btn[data-view="' + viewId + '"]').addClass('active');
        $('.view-pane').removeClass('active');
        $('#view-' + viewId).addClass('active');
        window.scrollTo({ top: 0, behavior: 'auto' });
        if (viewId === 'dashboard') App.refreshDashboard();
        if (viewId === 'ide' && IDE.editor) setTimeout(() => IDE.editor.refresh(), 80);
        if (viewId === 'agents') App.loadAgentsTab(App.currentAgentsTab);
        if (viewId === 'auditor' && !$('#global-audit-table-wrap').html()) App.runGlobalAudit();
    },

    openFicha(projectName) {
        App.currentFichaProject = projectName;
        if (!IDE.isDirty && IDE.project !== projectName) {
            IDE.switchProject(projectName);
        }
        $('#projects-list-panel').hide();
        $('#project-ficha-panel').show();
        const found = App.projectsList.find(x => x.name === projectName);
        $('#ficha-title-name').text(found ? (found.label || found.name) : projectName);

        $.getJSON('index.php?action=get_project_ficha&project=' + encodeURIComponent(projectName), res => {
            if (!res.success) return toast(res.error, 'error');
            $('#ficha-purpose').val(res.meta.purpose || '');
            $('#ficha-status').val(res.meta.status || 'sin_terminar');
            App.updateFichaBadges(res.counts);
            $('#ficha-folder-tabs .folder-tab').removeClass('active').first().addClass('active');
            App.loadFichaTab('findings');
        });
    },

    closeFicha() {
        $('#project-ficha-panel').hide();
        $('#projects-list-panel').show();
        App.refreshDashboard();
    },

    updateFichaBadges(counts) {
        if (!counts) return;
        $('#badge-findings').text(counts.findings ?? 0);
        $('#badge-tasks').text(counts.tasks ?? 0);
        $('#badge-reports').text(counts.reports ?? 0);
        $('#badge-files').text(counts.files ?? 0);
        $('#badge-changelog').text(counts.changelog ?? 0);
        $('#badge-chats').text(counts.chats ?? 0);
    },

    loadFichaTab(tab) {
        App.currentFichaTab = tab;
        const proj = App.currentFichaProject;
        $('#ficha-tab-content').html('<div style="padding:24px; text-align:center; color:var(--text-dim);"><i class="fa-solid fa-spinner fa-spin"></i> ' + esc(t('msg.loading')) + '</div>');

        const headers = {
            findings:  { title: t('list.findings_title'),  btn: t('list.findings_new'),  tip: t('list.findings_new_tip'),  fn: () => App.modalNewFinding(proj) },
            tasks:     { title: t('list.tasks_title'),     btn: t('list.tasks_new'),     tip: t('list.tasks_new_tip'),     fn: () => App.modalTask(proj, null) },
            reports:   { title: t('list.reports_title'),   btn: t('list.reports_new'),   tip: t('list.reports_new_tip'),   fn: () => App.modalExecAgent(proj, null) },
            files:     { title: t('list.files_title'),     btn: t('list.files_new'),     tip: t('list.files_new_tip'),     fn: () => App.modalNewFile(proj) },
            changelog: { title: t('list.changelog_title'), btn: t('list.changelog_new'), tip: t('list.changelog_new_tip'), fn: () => App.modalNewNote(proj) },
            chats:     { title: t('list.chats_title'),     btn: t('list.chats_new'),     tip: t('list.chats_new_tip'),     fn: () => { IDE.switchProject(proj); App.goView('ide'); Copilot.open(); } }
        };
        const cfg = headers[tab];
        $('#ficha-tab-title').html('<i class="fa-solid fa-table-list" style="color:var(--primary)"></i> ' + esc(cfg.title));
        $('#ficha-tab-new-btn').html('<i class="fa-solid fa-plus"></i> ' + esc(cfg.btn)).attr('title', cfg.tip).off('click').on('click', cfg.fn);

        $.getJSON('index.php?action=get_tab_data&project=' + encodeURIComponent(proj) + '&tab=' + encodeURIComponent(tab), res => {
            if (!res.success) return toast(res.error, 'error');
            App.updateFichaBadges(res.counts);
            App.renderTabTable(tab, res.rows, proj, '#ficha-tab-content', 'dt-ficha-' + tab);
        });
    },

    renderTabTable(tab, rows, proj, containerSel, tableId) {
        let html = '';

        if (tab === 'files') {
            html += '<div class="explorer-grep-box">' +
                '<div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">' +
                '<input type="text" id="exp-grep-input" class="inp" style="flex:1; min-width:220px;" placeholder="' + esc(t('explorer.search_in_files_ph')) + '">' +
                '<label style="display:flex; align-items:center; gap:5px; font-size:0.8rem; cursor:pointer;"><input type="checkbox" id="exp-grep-case"> Aa</label>' +
                '<button type="button" class="btn btn-primary" id="exp-grep-btn"><i class="fa-solid fa-magnifying-glass"></i> ' + esc(t('explorer.search_in_files_btn')) + '</button>' +
                '</div>' +
                '<div id="exp-grep-results" class="grep-results"></div>' +
                '</div>';
        }

        html += '<table id="' + tableId + '" class="display" style="width:100%"><thead><tr>';

        if (tab === 'findings') {
            html += '<th>' + esc(t('col.severity')) + '</th><th>' + esc(t('col.urgency')) + '</th><th>' + esc(t('col.ftype')) + '</th><th>' + esc(t('col.title')) + '</th><th>' + esc(t('col.file')) + '</th><th>' + esc(t('col.status')) + '</th><th>' + esc(t('col.actions')) + '</th></tr></thead><tbody>';
            rows.forEach(r => {
                const urg = r.urgency || 'media', ftp = r.finding_type || 'vulnerabilidad';
                html += '<tr>' +
                    '<td><span class="pill sev-' + esc(r.severity) + '">' + esc(t('sev.' + r.severity)) + '</span></td>' +
                    '<td><span class="pill urg-' + esc(urg) + '">' + esc(t('urg.' + urg)) + '</span></td>' +
                    '<td>' + esc(t('ftype.' + ftp)) + '</td>' +
                    '<td><strong>' + esc(r.title) + '</strong><br><small style="color:var(--text-dim)">' + esc(r.description) + '</small>' + (r.code_snippet ? '<br><code style="font-size:0.72rem; color:var(--primary)">' + esc(r.code_snippet) + '</code>' : '') + '</td>' +
                    '<td>' + esc(r.file_path) + ':' + esc(r.line_number) + '</td>' +
                    '<td><span class="pill st-' + esc(r.status) + '">' + esc(t('status.' + r.status)) + '</span></td>' +
                    '<td style="display:flex; gap:4px; flex-wrap:wrap;">' +
                        (r.file_path && r.file_path !== '/' ? '<button class="btn btn-primary btn-sm js-fix-finding" data-project="' + esc(proj) + '" data-file="' + esc(r.file_path) + '" data-line="' + esc(r.line_number) + '" data-title="' + esc(r.title) + '" title="' + esc(t('btn.fix_ai_tip')) + '"><i class="fa-solid fa-wand-magic-sparkles"></i></button>' : '') +
                        '<button class="btn btn-success btn-sm js-find-status" data-id="' + esc(r.id) + '" data-status="fixed" title="' + esc(t('btn.mark_fixed_tip')) + '"><i class="fa-solid fa-check"></i></button>' +
                        '<button class="btn btn-sm js-find-status" data-id="' + esc(r.id) + '" data-status="ignored" title="' + esc(t('btn.mark_ignored_tip')) + '"><i class="fa-solid fa-eye-slash"></i></button>' +
                        '<button class="btn btn-warning btn-sm js-find-to-task" data-project="' + esc(proj) + '" data-id="' + esc(r.id) + '" data-title="' + esc(r.title) + '" data-desc="' + esc(r.description + ' (' + r.file_path + ':' + r.line_number + ')') + '" title="' + esc(t('btn.to_task_tip')) + '"><i class="fa-solid fa-list-check"></i></button>' +
                        '<button class="btn btn-danger btn-sm js-find-del" data-id="' + esc(r.id) + '" title="' + esc(t('btn.delete_tip')) + '"><i class="fa-solid fa-trash"></i></button>' +
                    '</td></tr>';
            });
        } else if (tab === 'tasks') {
            html += '<th>' + esc(t('col.priority')) + '</th><th>' + esc(t('col.type')) + '</th><th>' + esc(t('col.title')) + '</th><th>' + esc(t('col.due')) + '</th><th>' + esc(t('col.status')) + '</th><th>' + esc(t('col.actions')) + '</th></tr></thead><tbody>';
            rows.forEach(r => {
                html += '<tr>' +
                    '<td><span class="pill sev-' + esc(r.priority === 'high' ? 'critical' : (r.priority === 'medium' ? 'medium' : 'low')) + '">' + esc(t('prio.' + r.priority)) + '</span></td>' +
                    '<td>' + esc(t('task.' + r.task_type)) + '</td>' +
                    '<td><strong>' + esc(r.title) + '</strong><br><small style="color:var(--text-dim)">' + esc(r.description) + '</small></td>' +
                    '<td>' + esc(r.due_date || '-') + '</td>' +
                    '<td><span class="pill st-' + esc(r.status) + '">' + esc(t('status.' + r.status)) + '</span></td>' +
                    '<td style="display:flex; gap:5px; flex-wrap:wrap;">' +
                        '<button class="btn btn-primary btn-sm js-task-exec-ai" data-id="' + esc(r.id) + '" data-project="' + esc(proj) + '" title="' + esc(t('btn.exec_task_ai_tip')) + '"><i class="fa-solid fa-robot"></i> ' + esc(t('btn.exec_task_ai')) + '</button>' +
                        '<button class="btn btn-success btn-sm js-task-done" data-id="' + esc(r.id) + '" title="' + esc(t('btn.done_tip')) + '"><i class="fa-solid fa-check"></i></button>' +
                        '<button class="btn btn-sm js-task-edit" data-task="' + esc(JSON.stringify(r)) + '" title="' + esc(t('btn.edit_tip')) + '"><i class="fa-solid fa-pen"></i></button>' +
                        '<button class="btn btn-danger btn-sm js-task-del" data-id="' + esc(r.id) + '" title="' + esc(t('btn.delete_tip')) + '"><i class="fa-solid fa-trash"></i></button>' +
                    '</td></tr>';
            });
        } else if (tab === 'reports') {
            html += '<th>' + esc(t('col.date')) + '</th><th>' + esc(t('col.agent')) + '</th><th>' + esc(t('col.score')) + '</th><th>' + esc(t('col.summary')) + '</th><th>' + esc(t('col.actions')) + '</th></tr></thead><tbody>';
            rows.forEach(r => {
                const scCls = r.score >= 80 ? 'st-fixed' : (r.score >= 50 ? 'sev-medium' : 'sev-critical');
                html += '<tr><td>' + esc(r.created_at) + '</td><td><strong>' + esc(r.agent_name) + '</strong></td><td><span class="pill ' + scCls + '">' + esc(r.score) + '/100</span></td><td>' + esc(r.summary) + '</td><td><button class="btn btn-primary btn-sm js-view-rep" data-rep="' + esc(JSON.stringify(r)) + '" title="' + esc(t('btn.view_report_tip')) + '"><i class="fa-solid fa-eye"></i> ' + esc(t('btn.view_report')) + '</button></td></tr>';
            });
        } else if (tab === 'files') {
            html += '<th>' + esc(t('col.file')) + '</th><th>' + esc(t('col.lines')) + '</th><th>' + esc(t('col.size')) + '</th><th>' + esc(t('col.syntax')) + '</th><th>' + esc(t('col.actions')) + '</th></tr></thead><tbody>';
            rows.forEach(r => {
                const isG = (r.is_ghost === 1 || r.is_ghost === true || r.is_ghost === '1');
                const synOk = (r.syntax_ok === undefined || r.syntax_ok === 1 || r.syntax_ok === '1');
                html += '<tr>' +
                    '<td><i class="fa-solid ' + (isG ? 'fa-ghost' : 'fa-file-code') + '" style="color:' + (isG ? '#c084fc' : 'var(--primary)') + '"></i> <strong>' + esc(r.path) + '</strong>' + (r.issues_count > 0 ? ' <span class="pill sev-high">' + esc(r.issues_count) + '</span>' : '') + '</td>' +
                    '<td>' + esc(r.line_count ?? '-') + '</td><td>' + esc(r.size_kb) + ' KB</td>' +
                    '<td><span class="pill ' + (synOk ? 'st-fixed' : 'sev-critical') + '">' + (synOk ? 'OK' : 'Error') + '</span></td>' +
                    '<td style="display:flex; gap:5px; flex-wrap:wrap;">' +
                        (!isG && r.is_text !== false ? '<button class="btn btn-sm js-file-view" data-project="' + esc(proj) + '" data-file="' + esc(r.path) + '" title="' + esc(t('explorer.view_file_tip')) + '"><i class="fa-solid fa-magnifying-glass"></i> ' + esc(t('explorer.view_file')) + '</button>' : '') +
                        '<button class="btn btn-primary btn-sm js-file-ide" data-project="' + esc(proj) + '" data-file="' + esc(r.path) + '" data-ghost="' + (isG ? '1' : '0') + '" title="' + esc(t('btn.open_ide_tip')) + '"><i class="fa-solid fa-code"></i> ' + esc(t('btn.open_ide')) + '</button>' +
                        (isG ? '<button class="btn btn-success btn-sm js-file-materialize" data-project="' + esc(proj) + '" data-file="' + esc(r.path) + '" title="' + esc(t('btn.materialize_tip')) + '"><i class="fa-solid fa-file-export"></i></button>' : '') +
                        '<button class="btn btn-danger btn-sm js-file-del" data-project="' + esc(proj) + '" data-file="' + esc(r.path) + '" data-ghost="' + (isG ? '1' : '0') + '" title="' + esc(t('btn.delete_tip')) + '"><i class="fa-solid fa-trash"></i></button>' +
                    '</td></tr>';
            });
        } else if (tab === 'changelog') {
            html += '<th>' + esc(t('col.date')) + '</th><th>' + esc(t('col.action')) + '</th><th>' + esc(t('col.file')) + '</th><th>' + esc(t('col.detail')) + '</th><th>' + esc(t('col.user')) + '</th><th>' + esc(t('col.actions')) + '</th></tr></thead><tbody>';
            rows.forEach(r => {
                html += '<tr><td>' + esc(r.created_at) + '</td><td><span class="pill sev-low">' + esc(r.action_type) + '</span></td><td>' + esc(r.file_path) + '</td><td>' + esc(r.description) + (r.backup_path ? '<br><small style="color:var(--primary)">' + esc(r.backup_path) + '</small>' : '') + '</td><td>' + esc(r.user_email || '-') + '</td><td>' + (r.backup_path ? '<button class="btn btn-warning btn-sm js-restore-bak" data-id="' + esc(r.id) + '" title="' + esc(t('btn.restore_tip')) + '"><i class="fa-solid fa-rotate-left"></i> ' + esc(t('btn.restore')) + '</button>' : '-') + '</td></tr>';
            });
        } else if (tab === 'chats') {
            html += '<th>' + esc(t('col.date')) + '</th><th>' + esc(t('col.file')) + '</th><th>' + esc(t('col.sender')) + '</th><th>' + esc(t('col.message')) + '</th></tr></thead><tbody>';
            rows.forEach(r => {
                html += '<tr><td>' + esc(r.created_at) + '</td><td>' + esc(r.file_context || '-') + '</td><td><span class="pill ' + (r.sender === 'user' ? 'sev-low' : 'st-fixed') + '">' + esc(r.sender) + '</span></td><td>' + esc(String(r.message || '').substring(0, 220)) + (String(r.message || '').length > 220 ? '...' : '') + '</td></tr>';
            });
        }

        html += '</tbody></table>';
        $(containerSel).html(html);
        $('#' + tableId).DataTable({ pageLength: 10, order: [], language: dtLangConfig() });

        if (tab === 'files') {
            const doGrep = () => {
                const q = $('#exp-grep-input').val().trim();
                if (q.length < 2) return;
                const cs = $('#exp-grep-case').is(':checked') ? 1 : 0;
                $('#exp-grep-results').show().html('<div style="padding:10px;color:var(--text-dim);"><i class="fa-solid fa-spinner fa-spin"></i> ' + esc(t('msg.loading')) + '</div>');
                $.post('index.php?action=search_project_text', { project: proj, query: q, case_sensitive: cs }, res => {
                    if (!res.success) return $('#exp-grep-results').html('<div style="color:var(--danger);padding:6px;">' + esc(res.error) + '</div>');
                    const ms = res.matches || [];
                    if (!ms.length) return $('#exp-grep-results').html('<div style="color:var(--text-dim);padding:6px;">' + esc(t('explorer.no_matches')) + '</div>');
                    let rh = '<div style="font-size:0.78rem;color:var(--primary);font-weight:700;margin-bottom:6px;">' + esc(t('explorer.search_results', { count: ms.length })) + '</div>';
                    ms.forEach(m => {
                        rh += '<div class="grep-row">' +
                            '<div style="min-width:0;flex:1;"><strong>' + esc(m.file) + ':' + esc(m.line) + '</strong><br><code style="color:var(--text-dim);font-size:0.75rem;">' + esc(m.snippet) + '</code></div>' +
                            '<div style="display:flex;gap:4px;flex-shrink:0;">' +
                            '<button class="btn btn-sm js-grep-view" data-project="' + esc(proj) + '" data-file="' + esc(m.file) + '" data-line="' + esc(m.line) + '" data-q="' + esc(q) + '"><i class="fa-solid fa-eye"></i></button>' +
                            '<button class="btn btn-primary btn-sm js-grep-ide" data-project="' + esc(proj) + '" data-file="' + esc(m.file) + '" data-line="' + esc(m.line) + '"><i class="fa-solid fa-code"></i></button>' +
                            '</div></div>';
                    });
                    $('#exp-grep-results').html(rh);
                });
            };
            $('#exp-grep-btn').on('click', doGrep);
            $('#exp-grep-input').on('keydown', e => { if (e.key === 'Enter') doGrep(); });
        }

        App.bindTabRowActions();
    },

    openTextViewer(proj, file, targetLine = 1, initialQuery = '') {
        $.post('index.php?action=view_file_text', { project: proj, file }, res => {
            if (!res.success) return toast(res.error, 'error');
            const lines = String(res.content || '').replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n');
            $('#modal-card').addClass('modal-wide');
            $('#modal-title').html('<i class="fa-solid fa-file-lines" style="color:var(--primary)"></i> ' + esc(res.path));
            $('#modal-body').html(
                '<div class="tv-toolbar">' +
                '  <input type="text" id="tv-find-input" class="inp" style="flex:1;min-width:180px;" placeholder="' + esc(t('explorer.word_search_ph')) + '" value="' + esc(initialQuery) + '">' +
                '  <button type="button" id="tv-case-btn" class="btn btn-sm toggle-btn" title="' + esc(t('ide.match_case')) + '">Aa</button>' +
                '  <span id="tv-find-count" class="match-counter">0/0</span>' +
                '  <button type="button" id="tv-prev-btn" class="btn btn-sm"><i class="fa-solid fa-chevron-up"></i></button>' +
                '  <button type="button" id="tv-next-btn" class="btn btn-sm"><i class="fa-solid fa-chevron-down"></i></button>' +
                '  <input type="number" id="tv-line-input" class="inp" style="width:86px;" min="1" max="' + lines.length + '" value="' + esc(targetLine) + '" placeholder="' + esc(t('ide.goto_line_ph')) + '">' +
                '  <button type="button" id="tv-line-btn" class="btn btn-sm"><i class="fa-solid fa-arrow-turn-down"></i> ' + esc(t('ide.goto_line_btn')) + '</button>' +
                '  <button type="button" id="tv-open-ide-btn" class="btn btn-primary btn-sm"><i class="fa-solid fa-code"></i> ' + esc(t('btn.open_ide')) + '</button>' +
                '</div>' +
                '<div id="tv-code-lines" class="tv-code"></div>'
            );

            let hitIdx = -1;
            const renderLines = (q) => {
                const cs = $('#tv-case-btn').hasClass('active');
                const safeRe = q ? new RegExp(q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), cs ? 'g' : 'gi') : null;
                let h = '';
                lines.forEach((ln, idx) => {
                    const num = idx + 1;
                    let txtHtml = esc(ln);
                    if (safeRe) {
                        txtHtml = esc(ln).replace(new RegExp(esc(q).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), cs ? 'g' : 'gi'), m => '<mark class="tv-hit">' + m + '</mark>');
                    }
                    h += '<div class="tv-line' + (num === parseInt(targetLine, 10) ? ' target' : '') + '" data-ln="' + num + '"><span class="tv-ln">' + num + '</span><span class="tv-txt">' + (txtHtml || ' ') + '</span></div>';
                });
                $('#tv-code-lines').html(h);
                const $hits = $('#tv-code-lines mark.tv-hit');
                hitIdx = $hits.length ? 0 : -1;
                updateHit();
            };

            const updateHit = () => {
                const $hits = $('#tv-code-lines mark.tv-hit');
                $hits.removeClass('active');
                if (!$hits.length) { $('#tv-find-count').text('0/0'); return; }
                if (hitIdx < 0) hitIdx = $hits.length - 1;
                if (hitIdx >= $hits.length) hitIdx = 0;
                const $cur = $hits.eq(hitIdx).addClass('active');
                $('#tv-find-count').text((hitIdx + 1) + '/' + $hits.length);
                $cur[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
            };

            const jumpToLine = (lnNum) => {
                const $row = $('#tv-code-lines .tv-line[data-ln="' + lnNum + '"]');
                if ($row.length) {
                    $('#tv-code-lines .tv-line').removeClass('target');
                    $row.addClass('target')[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
                }
            };

            $('#tv-find-input').on('input', function() { renderLines(this.value.trim()); });
            $('#tv-case-btn').on('click', function() { $(this).toggleClass('active'); renderLines($('#tv-find-input').val().trim()); });
            $('#tv-next-btn').on('click', () => { hitIdx++; updateHit(); });
            $('#tv-prev-btn').on('click', () => { hitIdx--; updateHit(); });
            $('#tv-line-btn').on('click', () => jumpToLine(parseInt($('#tv-line-input').val(), 10) || 1));
            $('#tv-open-ide-btn').on('click', () => {
                const ln = parseInt($('#tv-line-input').val(), 10) || 1;
                closeModal();
                App.goView('ide');
                IDE.switchProject(proj, () => IDE.loadFile(file, () => IDE.gotoLine(ln)));
            });

            renderLines(initialQuery.trim());
            if (!initialQuery && targetLine > 1) setTimeout(() => jumpToLine(targetLine), 60);
            $('#modal-box').css('display', 'flex');
        });
    },

    bindTabRowActions() {
        const $wrap = $('#main-wrap');
        $wrap.off('.tabact');
        $wrap.on('click.tabact', '.js-file-view', function() {
            App.openTextViewer($(this).data('project'), $(this).data('file'), 1, '');
        });
        $wrap.on('click.tabact', '.js-grep-view', function() {
            App.openTextViewer($(this).data('project'), $(this).data('file'), $(this).data('line'), $(this).data('q'));
        });
        $wrap.on('click.tabact', '.js-grep-ide', function() {
            const proj = $(this).data('project'), file = $(this).data('file'), line = parseInt($(this).data('line'), 10) || 1;
            App.goView('ide');
            IDE.switchProject(proj, () => IDE.loadFile(file, () => IDE.gotoLine(line)));
        });
        $wrap.on('click.tabact', '.js-fix-finding', function() {
            const proj = $(this).data('project'), file = $(this).data('file'), line = parseInt($(this).data('line'), 10) || 1, title = $(this).data('title');
            App.goView('ide');
            IDE.switchProject(proj, () => {
                IDE.loadFile(file, () => {
                    if (line > 0) IDE.gotoLine(line);
                    Copilot.open();
                    $('#copilot-input').val('Line ' + line + ': ' + title + '. Analyze and generate a <<<PATCH>>> fix.');
                });
            });
        });
        $wrap.on('click.tabact', '.js-find-status', function() {
            $.post('index.php?action=update_finding_status', { id: $(this).data('id'), status: $(this).data('status') }, res => {
                if (res.success) { toast(res.message); $('#project-ficha-panel').is(':visible') ? App.loadFichaTab('findings') : App.runGlobalAudit(); }
                else toast(res.error, 'error');
            });
        });
        $wrap.on('click.tabact', '.js-find-del', function() {
            const id = $(this).data('id');
            dmConfirm(t('btn.confirm'), t('modal.confirm_delete'), () => {
                $.post('index.php?action=delete_finding', { id }, res => {
                    if (res.success) { toast(res.message); $('#project-ficha-panel').is(':visible') ? App.loadFichaTab('findings') : App.runGlobalAudit(); }
                    else toast(res.error, 'error');
                });
            });
        });
        $wrap.on('click.tabact', '.js-find-to-task', function() {
            App.modalTask($(this).data('project'), { id: 0, finding_id: $(this).data('id'), title: $(this).data('title'), description: $(this).data('desc'), task_type: 'fix', priority: 'high', status: 'pending' });
        });
        $wrap.on('click.tabact', '.js-task-done', function() {
            $.post('index.php?action=update_task_status', { id: $(this).data('id'), status: 'done' }, res => { if (res.success) { toast(res.message); App.loadFichaTab('tasks'); } else toast(res.error, 'error'); });
        });
        $wrap.on('click.tabact', '.js-task-edit', function() { App.modalTask(App.currentFichaProject, JSON.parse($(this).attr('data-task'))); });
        $wrap.on('click.tabact', '.js-task-exec-ai', function() { App.executeTaskWithAI($(this).data('project'), $(this).data('id'), $(this)); });
        $wrap.on('click.tabact', '.js-task-del', function() {
            const id = $(this).data('id');
            dmConfirm(t('btn.confirm'), t('modal.confirm_delete'), () => {
                $.post('index.php?action=delete_task', { id }, res => { if (res.success) { toast(res.message); App.loadFichaTab('tasks'); } else toast(res.error, 'error'); });
            });
        });
        $wrap.on('click.tabact', '.js-view-rep', function() {
            const r = JSON.parse($(this).attr('data-rep'));
            $('#modal-card').removeClass('modal-wide');
            $('#modal-title').text(r.title || 'Report');
            $('#modal-body').html(r.report_body || '<p>' + esc(r.summary) + '</p>');
            $('#modal-box').css('display', 'flex');
        });
        $wrap.on('click.tabact', '.js-file-ide', function() {
            const proj = $(this).data('project'), file = $(this).data('file'), isG = $(this).data('ghost') == 1;
            App.goView('ide');
            IDE.switchProject(proj, () => isG ? IDE.loadGhost(file) : IDE.loadFile(file));
        });
        $wrap.on('click.tabact', '.js-file-materialize', function() {
            const proj = $(this).data('project'), file = $(this).data('file');
            dmConfirm(t('btn.confirm'), t('modal.confirm_materialize'), () => {
                $.post('index.php?action=materialize_ghost', { project: proj, file }, res => {
                    if (res.success) { toast(res.message); App.loadFichaTab('files'); } else toast(res.error, 'error');
                });
            });
        });
        $wrap.on('click.tabact', '.js-file-del', function() {
            const proj = $(this).data('project'), file = $(this).data('file');
            const act = $(this).data('ghost') == 1 ? 'delete_ghost_file' : 'delete_file';
            dmConfirm(t('btn.confirm'), t('modal.confirm_delete'), () => {
                $.post('index.php?action=' + act, { project: proj, file }, res => {
                    if (res.success) { toast(res.message); App.loadFichaTab('files'); } else toast(res.error, 'error');
                });
            });
        });
        $wrap.on('click.tabact', '.js-restore-bak', function() {
            const id = $(this).data('id');
            dmConfirm(t('btn.confirm'), t('modal.confirm_restore'), () => {
                $.post('index.php?action=restore_backup', { id }, res => {
                    if (res.success) { toast(res.message); App.loadFichaTab('changelog'); } else toast(res.error, 'error');
                });
            });
        });
    },

    saveFichaMeta() {
        $.post('index.php?action=save_project_meta', { project: App.currentFichaProject, purpose: $('#ficha-purpose').val(), status: $('#ficha-status').val() }, res => {
            if (res.success) toast(res.message); else toast(res.error, 'error');
        });
    },
    autofillFicha() {
        toast(t('msg.loading'));
        $.post('index.php?action=autofill_project_meta', { project: App.currentFichaProject }, res => {
            if (res.success && res.meta) { $('#ficha-purpose').val(res.meta.purpose || ''); $('#ficha-status').val(res.meta.status || 'sin_terminar'); toast(t('msg.saved')); }
            else toast(res.error || t('msg.error_generic'), 'error');
        });
    },
    runAuditOnFicha() {
        toast(t('msg.loading'));
        $.post('index.php?action=run_audit', { project: App.currentFichaProject }, res => {
            if (res.success) {
                toast(t('audit.completed', { count: res.detected_now }));
                App.updateFichaBadges(res.counts);
                $('#ficha-folder-tabs .folder-tab').removeClass('active').first().addClass('active');
                App.renderTabTable('findings', res.rows, App.currentFichaProject, '#ficha-tab-content', 'dt-ficha-findings');
            } else toast(res.error, 'error');
        });
    },
    runGlobalAudit() {
        const proj = $('#audit-project-select').val();
        if (!proj) return;
        $('#global-audit-table-wrap').html('<div style="padding:20px; text-align:center;"><i class="fa-solid fa-spinner fa-spin"></i> ' + esc(t('msg.loading')) + '</div>');
        $.post('index.php?action=run_audit', { project: proj }, res => {
            if (res.success) { toast(t('audit.completed', { count: res.detected_now })); App.renderTabTable('findings', res.rows, proj, '#global-audit-table-wrap', 'dt-global-audit'); }
            else toast(res.error, 'error');
        });
    },
    runDeepAIAudit() {
        const proj = $('#audit-project-select').val();
        if (!proj) return;
        IDE.switchProject(proj, () => {
            App.goView('ide');
            Copilot.open();
            Copilot.send('Perform a deep security and bug audit on this project. Classify errors by urgency/criticality and propose <<<PATCH>>> fixes.');
        });
    },

    executeTaskWithAI(proj, taskId, $btn) {
        if (!proj || !taskId) return;
        if ($btn) $btn.prop('disabled', true);
        toast(t('task.ai_running'));
        $.ajax({
            url: 'index.php?action=execute_task_ai',
            method: 'POST',
            dataType: 'json',
            timeout: 260000,
            data: { project: proj, id: taskId }
        })
        .done(res => {
            if ($btn) $btn.prop('disabled', false);
            if (!res || !res.success) return toast((res && res.error) || t('msg.error_generic'), 'error');
            if (res.counts) App.updateFichaBadges(res.counts);
            if ($('#project-ficha-panel').is(':visible') && App.currentFichaTab === 'tasks') App.loadFichaTab('tasks');
            if (IDE.project === proj) IDE.refreshFiles();
            const files = res.applied_files || [];
            let listHtml = '';
            if (files.length) {
                listHtml = '<ul style="margin:10px 0 0 18px;font-size:0.84rem;">' + files.map(f => '<li><strong>' + esc(f.file) + '</strong> (' + esc(f.edits) + ' patch) · <small style="color:var(--primary)">Backup: ' + esc(f.backup) + '</small></li>').join('') + '</ul>';
            } else {
                listHtml = '<p style="color:var(--text-dim);margin-top:8px;">' + esc(t('task.ai_no_changes')) + '</p>';
            }
            $('#modal-card').removeClass('modal-wide');
            $('#modal-title').html('<i class="fa-solid fa-robot" style="color:var(--primary)"></i> ' + esc(t('task.ai_result_title')));
            $('#modal-body').html('<p style="font-size:0.78rem;color:var(--primary);margin-bottom:6px;">' + esc(res.used_model || '') + '</p><p style="font-size:0.9rem;line-height:1.45;">' + esc(res.summary || '') + '</p>' + listHtml + '<div style="display:flex;justify-content:flex-end;margin-top:14px;"><button class="btn btn-primary" onclick="closeModal()">OK</button></div>');
            $('#modal-box').css('display', 'flex');
        })
        .fail((xhr) => {
            if ($btn) $btn.prop('disabled', false);
            toast((xhr.responseJSON && xhr.responseJSON.error) || t('msg.error_generic'), 'error');
        });
    },

    modalExecAgent(fixedProj, fixedAgent) {
        $.getJSON('index.php?action=get_agents_and_skills', res => {
            if (!res.success) return;
            const agOpts = res.agents.map(a => '<option value="' + esc(a.id) + '"' + (fixedAgent && fixedAgent.id == a.id ? ' selected' : '') + '>' + esc(a.name) + '</option>').join('');
            const prOpts = App.projectsList.map(p => '<option value="' + esc(p.name) + '"' + (fixedProj === p.name ? ' selected' : '') + '>' + esc(p.label || p.name) + '</option>').join('');
            $('#modal-card').removeClass('modal-wide');
            $('#modal-title').text(t('agents.exec_modal_title'));
            $('#modal-body').html(
                '<form id="frm-exec-agent">' +
                (fixedProj ? '<input type="hidden" name="project" value="' + esc(fixedProj) + '"><p style="font-size:0.82rem; color:var(--primary); margin-bottom:10px;"><i class="fa-solid fa-link"></i> ' + esc(t('modal.linked_app')) + ' <strong>' + esc(fixedProj) + '</strong></p>'
                           : '<label class="lbl">' + esc(t('agents.exec_project')) + '</label><select name="project" class="inp" style="margin-bottom:10px;">' + prOpts + '</select>') +
                '<label class="lbl">' + esc(t('col.agent')) + '</label><select name="agent_id" class="inp" style="margin-bottom:10px;">' + agOpts + '</select>' +
                '<label class="lbl">' + esc(t('agents.exec_mode')) + '</label><select name="mode" class="inp" style="margin-bottom:14px;"><option value="local">' + esc(t('agents.exec_mode_local')) + '</option><option value="ai">' + esc(t('agents.exec_mode_ai')) + '</option></select>' +
                '<div style="display:flex; justify-content:flex-end; gap:8px;"><button type="button" class="btn" onclick="closeModal()">' + esc(t('btn.cancel')) + '</button><button type="submit" class="btn btn-success"><i class="fa-solid fa-play"></i> ' + esc(t('agents.exec_btn')) + '</button></div>' +
                '</form>'
            );
            $('#frm-exec-agent').on('submit', function(e) {
                e.preventDefault();
                toast(t('msg.loading'));
                const projTarget = $(this).find('[name="project"]').val();
                $.post('index.php?action=execute_agent_project', $(this).serialize(), r => {
                    closeModal();
                    if (r.success) {
                        toast(r.ai_warning ? r.message + ' (' + r.ai_warning + ')' : r.message);
                        if ($('#project-ficha-panel').is(':visible')) App.loadFichaTab(App.currentFichaTab);
                        else if (projTarget) { App.goView('projects'); App.openFicha(projTarget); }
                    } else toast(r.error, 'error');
                });
            });
            $('#modal-box').css('display', 'flex');
        });
    },

    modalNewFinding(proj) {
        $('#modal-card').removeClass('modal-wide');
        $('#modal-title').text(t('modal.new_finding'));
        $('#modal-body').html(
            '<form id="frm-finding"><input type="hidden" name="project" value="' + esc(proj) + '">' +
            '<p style="font-size:0.8rem; color:var(--primary); margin-bottom:10px;"><i class="fa-solid fa-link"></i> ' + esc(t('modal.linked_app')) + ' <strong>' + esc(proj) + '</strong></p>' +
            '<label class="lbl">' + esc(t('col.title')) + '</label><input name="title" class="inp" required style="margin-bottom:10px;">' +
            '<div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; margin-bottom:10px;">' +
            '  <div><label class="lbl">' + esc(t('col.severity')) + '</label><select name="severity" class="inp"><option value="critical">' + esc(t('sev.critical')) + '</option><option value="high">' + esc(t('sev.high')) + '</option><option value="medium" selected>' + esc(t('sev.medium')) + '</option><option value="low">' + esc(t('sev.low')) + '</option></select></div>' +
            '  <div><label class="lbl">' + esc(t('col.urgency')) + '</label><select name="urgency" class="inp"><option value="inmediata">' + esc(t('urg.inmediata')) + '</option><option value="alta">' + esc(t('urg.alta')) + '</option><option value="media" selected>' + esc(t('urg.media')) + '</option><option value="baja">' + esc(t('urg.baja')) + '</option></select></div>' +
            '  <div><label class="lbl">' + esc(t('col.ftype')) + '</label><select name="finding_type" class="inp"><option value="error">' + esc(t('ftype.error')) + '</option><option value="vulnerabilidad">' + esc(t('ftype.vulnerabilidad')) + '</option><option value="mejora">' + esc(t('ftype.mejora')) + '</option></select></div>' +
            '</div>' +
            '<div style="display:grid; grid-template-columns:2fr 1fr; gap:8px; margin-bottom:10px;">' +
            '  <div><label class="lbl">' + esc(t('col.file')) + '</label><input name="file_path" class="inp" placeholder="' + esc(t('modal.file_ph')) + '"></div>' +
            '  <div><label class="lbl">' + esc(t('col.line')) + '</label><input type="number" name="line_number" class="inp" value="1" min="0"></div>' +
            '</div>' +
            '<label class="lbl">' + esc(t('col.detail')) + '</label><textarea name="description" class="inp" rows="3" style="margin-bottom:12px;"></textarea>' +
            '<div style="display:flex; justify-content:flex-end; gap:8px;"><button type="button" class="btn" onclick="closeModal()">' + esc(t('btn.cancel')) + '</button><button type="submit" class="btn btn-primary">' + esc(t('btn.save')) + '</button></div>' +
            '</form>'
        );
        $('#frm-finding').on('submit', function(e) {
            e.preventDefault();
            $.post('index.php?action=save_finding', $(this).serialize(), res => {
                if (res.success) { closeModal(); toast(res.message); App.loadFichaTab('findings'); } else toast(res.error, 'error');
            });
        });
        $('#modal-box').css('display', 'flex');
    },

    modalTask(proj, task) {
        const d = task || { id: 0, title: '', description: '', task_type: 'improve', priority: 'medium', status: 'pending', due_date: '', finding_id: '' };
        $('#modal-card').removeClass('modal-wide');
        $('#modal-title').text(t('modal.new_task'));
        $('#modal-body').html(
            '<form id="frm-task"><input type="hidden" name="project" value="' + esc(proj) + '"><input type="hidden" name="id" value="' + esc(d.id) + '"><input type="hidden" name="finding_id" value="' + esc(d.finding_id || '') + '">' +
            '<p style="font-size:0.8rem; color:var(--primary); margin-bottom:10px;"><i class="fa-solid fa-link"></i> ' + esc(t('modal.linked_app')) + ' <strong>' + esc(proj) + '</strong></p>' +
            '<label class="lbl">' + esc(t('col.title')) + '</label><input name="title" class="inp" required value="' + esc(d.title) + '" style="margin-bottom:10px;">' +
            '<label class="lbl">' + esc(t('col.detail')) + '</label><textarea name="description" class="inp" rows="3" style="margin-bottom:10px;">' + esc(d.description) + '</textarea>' +
            '<div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; margin-bottom:10px;">' +
            '  <div><label class="lbl">' + esc(t('col.type')) + '</label><select name="task_type" class="inp"><option value="fix"' + (d.task_type==='fix'?' selected':'') + '>' + esc(t('task.fix')) + '</option><option value="improve"' + (d.task_type==='improve'?' selected':'') + '>' + esc(t('task.improve')) + '</option><option value="feature"' + (d.task_type==='feature'?' selected':'') + '>' + esc(t('task.feature')) + '</option></select></div>' +
            '  <div><label class="lbl">' + esc(t('col.priority')) + '</label><select name="priority" class="inp"><option value="high"' + (d.priority==='high'?' selected':'') + '>' + esc(t('prio.high')) + '</option><option value="medium"' + (d.priority==='medium'?' selected':'') + '>' + esc(t('prio.medium')) + '</option><option value="low"' + (d.priority==='low'?' selected':'') + '>' + esc(t('prio.low')) + '</option></select></div>' +
            '  <div><label class="lbl">' + esc(t('col.status')) + '</label><select name="status" class="inp"><option value="pending"' + (d.status==='pending'?' selected':'') + '>' + esc(t('status.pending')) + '</option><option value="in_progress"' + (d.status==='in_progress'?' selected':'') + '>' + esc(t('status.in_progress')) + '</option><option value="done"' + (d.status==='done'?' selected':'') + '>' + esc(t('status.done')) + '</option></select></div>' +
            '</div>' +
            '<label class="lbl">' + esc(t('col.due')) + '</label><input type="datetime-local" name="due_date" class="inp" value="' + esc(d.due_date ? d.due_date.replace(' ', 'T').substring(0,16) : '') + '" style="margin-bottom:12px;">' +
            '<div style="display:flex; justify-content:flex-end; gap:8px;"><button type="button" class="btn" onclick="closeModal()">' + esc(t('btn.cancel')) + '</button><button type="submit" class="btn btn-primary">' + esc(t('btn.save')) + '</button></div>' +
            '</form>'
        );
        $('#frm-task').on('submit', function(e) {
            e.preventDefault();
            $.post('index.php?action=save_task', $(this).serialize(), res => {
                if (res.success) {
                    closeModal(); toast(res.message);
                    if (res.counts) App.updateFichaBadges(res.counts);
                    if ($('#project-ficha-panel').is(':visible') && App.currentFichaTab === 'tasks') App.loadFichaTab('tasks');
                } else toast(res.error, 'error');
            });
        });
        $('#modal-box').css('display', 'flex');
    },

    modalNewFile(proj) {
        dmPrompt(t('list.files_new') + ' (' + proj + ')', t('modal.prompt_new_file'), '', name => {
            $.post('index.php?action=create_file', { project: proj, filename: name }, res => {
                if (res.success) { toast(res.message); App.loadFichaTab('files'); } else toast(res.error, 'error');
            });
        });
    },

    modalNewNote(proj) {
        $('#modal-card').removeClass('modal-wide');
        $('#modal-title').text(t('modal.new_note'));
        $('#modal-body').html(
            '<form id="frm-note"><input type="hidden" name="project" value="' + esc(proj) + '">' +
            '<p style="font-size:0.8rem; color:var(--primary); margin-bottom:10px;"><i class="fa-solid fa-link"></i> ' + esc(t('modal.linked_app')) + ' <strong>' + esc(proj) + '</strong></p>' +
            '<label class="lbl">' + esc(t('col.file')) + '</label><input name="file_path" class="inp" placeholder="' + esc(t('modal.file_ph')) + '" style="margin-bottom:10px;">' +
            '<label class="lbl">' + esc(t('col.detail')) + '</label><textarea name="description" class="inp" rows="3" required style="margin-bottom:12px;"></textarea>' +
            '<div style="display:flex; justify-content:flex-end; gap:8px;"><button type="button" class="btn" onclick="closeModal()">' + esc(t('btn.cancel')) + '</button><button type="submit" class="btn btn-primary">' + esc(t('btn.save')) + '</button></div>' +
            '</form>'
        );
        $('#frm-note').on('submit', function(e) {
            e.preventDefault();
            $.post('index.php?action=add_changelog_note', $(this).serialize(), res => {
                if (res.success) { closeModal(); toast(res.message); App.loadFichaTab('changelog'); } else toast(res.error, 'error');
            });
        });
        $('#modal-box').css('display', 'flex');
    },

    loadAgentsTab(atab) {
        App.currentAgentsTab = atab;
        $('#agents-tab-content').html('<div style="padding:20px; text-align:center;"><i class="fa-solid fa-spinner fa-spin"></i></div>');
        $.getJSON('index.php?action=get_agents_and_skills', res => {
            if (!res.success) return;
            $('#badge-agents').text(res.agents.length);
            $('#badge-skills').text(res.skills.length);

            if (atab === 'agents') {
                $('#agents-tab-title').html('<i class="fa-solid fa-brain" style="color:var(--primary)"></i> ' + esc(t('agents.list_title')));
                $('#agents-tab-new-btn').html('<i class="fa-solid fa-plus"></i> ' + esc(t('agents.new_btn'))).off('click').on('click', () => App.modalAgent(null));
                let h = '<table id="dt-agents" class="display"><thead><tr><th>' + esc(t('agents.name')) + '</th><th>' + esc(t('agents.desc')) + '</th><th>' + esc(t('agents.scope')) + '</th><th>' + esc(t('agents.model')) + '</th><th>' + esc(t('col.actions')) + '</th></tr></thead><tbody>';
                res.agents.forEach(a => {
                    h += '<tr><td><strong>' + esc(a.name) + '</strong></td><td>' + esc(a.description) + '</td><td>' + esc(a.target_type) + '</td><td>' + esc(a.model_id) + '</td><td style="display:flex; gap:5px;">' +
                        '<button class="btn btn-success btn-sm js-ag-run" data-ag="' + esc(JSON.stringify(a)) + '"><i class="fa-solid fa-play"></i> ' + esc(t('btn.run')) + '</button>' +
                        (window.IS_ADMIN ? '<button class="btn btn-sm js-ag-edit" data-ag="' + esc(JSON.stringify(a)) + '"><i class="fa-solid fa-pen"></i></button><button class="btn btn-danger btn-sm js-ag-del" data-id="' + esc(a.id) + '"><i class="fa-solid fa-trash"></i></button>' : '') +
                    '</td></tr>';
                });
                h += '</tbody></table>';
                $('#agents-tab-content').html(h);
                $('#dt-agents').DataTable({ pageLength: 10, language: dtLangConfig() });
                $('#agents-tab-content').off('click').on('click', '.js-ag-edit', function() {
                    App.modalAgent(JSON.parse($(this).attr('data-ag')));
                }).on('click', '.js-ag-del', function() {
                    const id = $(this).data('id');
                    dmConfirm(t('btn.confirm'), t('modal.confirm_delete'), () => {
                        $.post('index.php?action=delete_agent', { id }, r => { if (r.success) { toast(r.message); App.loadAgentsTab('agents'); } else toast(r.error, 'error'); });
                    });
                }).on('click', '.js-ag-run', function() {
                    App.modalExecAgent(null, JSON.parse($(this).attr('data-ag')));
                });
            } else {
                $('#agents-tab-title').html('<i class="fa-solid fa-graduation-cap" style="color:var(--primary)"></i> ' + esc(t('agents.skills_list_title')));
                $('#agents-tab-new-btn').html('<i class="fa-solid fa-plus"></i> ' + esc(t('agents.new_skill_btn'))).off('click').on('click', () => App.modalSkill(null));
                let h = '<table id="dt-skills" class="display"><thead><tr><th>' + esc(t('agents.name')) + '</th><th>' + esc(t('agents.desc')) + '</th><th>' + esc(t('agents.skill_refs')) + '</th><th>' + esc(t('col.actions')) + '</th></tr></thead><tbody>';
                res.skills.forEach(s => {
                    h += '<tr><td><strong>' + esc(s.name) + '</strong></td><td>' + esc(s.description) + '</td><td>' + esc(s.reference_files || '-') + '</td><td style="display:flex; gap:5px;">' +
                        (window.IS_ADMIN ? '<button class="btn btn-sm js-sk-edit" data-sk="' + esc(JSON.stringify(s)) + '"><i class="fa-solid fa-pen"></i></button><button class="btn btn-danger btn-sm js-sk-del" data-id="' + esc(s.id) + '"><i class="fa-solid fa-trash"></i></button>' : '-') +
                    '</td></tr>';
                });
                h += '</tbody></table>';
                $('#agents-tab-content').html(h);
                $('#dt-skills').DataTable({ pageLength: 10, language: dtLangConfig() });
                $('#agents-tab-content').off('click').on('click', '.js-sk-edit', function() {
                    App.modalSkill(JSON.parse($(this).attr('data-sk')));
                }).on('click', '.js-sk-del', function() {
                    const id = $(this).data('id');
                    dmConfirm(t('btn.confirm'), t('modal.confirm_delete'), () => {
                        $.post('index.php?action=delete_skill', { id }, r => { if (r.success) { toast(r.message); App.loadAgentsTab('skills'); } else toast(r.error, 'error'); });
                    });
                });
            }
        });
    },

    modalAgent(ag) {
        const d = ag || { id: 0, name: '', description: '', target_type: 'project', model_id: 'auto', steps: '[{"title":"Step 1","prompt":""}]' };
        let steps = []; try { steps = JSON.parse(d.steps || '[]'); } catch (e) {}
        if (!steps.length) steps = [{ title: 'Step 1', prompt: '' }];
        $('#modal-card').removeClass('modal-wide');
        $('#modal-title').text(t('agents.tab_agents'));
        $('#modal-body').html(
            '<form id="frm-agent"><input type="hidden" name="agent_id" value="' + esc(d.id) + '">' +
            '<label class="lbl">' + esc(t('agents.name')) + '</label><input name="name" class="inp" required value="' + esc(d.name) + '" style="margin-bottom:8px;">' +
            '<label class="lbl">' + esc(t('agents.desc')) + '</label><input name="description" class="inp" value="' + esc(d.description) + '" style="margin-bottom:8px;">' +
            '<div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:10px;">' +
            '  <div><label class="lbl">' + esc(t('agents.scope')) + '</label><select name="target_type" class="inp"><option value="file"' + (d.target_type==='file'?' selected':'') + '>' + esc(t('agents.scope_file')) + '</option><option value="project"' + (d.target_type==='project'?' selected':'') + '>' + esc(t('agents.scope_project')) + '</option></select></div>' +
            '  <div><label class="lbl">' + esc(t('agents.model')) + '</label><input name="model_id" class="inp" value="' + esc(d.model_id || 'auto') + '"></div>' +
            '</div>' +
            '<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;"><strong style="font-size:0.82rem;">' + esc(t('agents.steps')) + '</strong><button type="button" class="btn btn-sm" id="btn-add-ag-step"><i class="fa-solid fa-plus"></i> ' + esc(t('agents.add_step')) + '</button></div>' +
            '<div id="ag-steps-wrap" style="max-height:220px; overflow-y:auto; margin-bottom:12px;"></div>' +
            '<div style="display:flex; justify-content:flex-end; gap:8px;"><button type="button" class="btn" onclick="closeModal()">' + esc(t('btn.cancel')) + '</button><button type="submit" class="btn btn-primary">' + esc(t('btn.save')) + '</button></div>' +
            '</form>'
        );
        const addRow = (st) => {
            $('#ag-steps-wrap').append(
                '<div class="ag-step-row" style="border:1px solid var(--border); padding:8px; border-radius:8px; margin-bottom:6px;">' +
                '<div style="display:flex; gap:6px; margin-bottom:4px;"><input type="text" class="inp st-title" placeholder="' + esc(t('agents.step_title_ph')) + '" value="' + esc(st.title || '') + '"><button type="button" class="btn btn-danger btn-sm" onclick="this.closest(\'.ag-step-row\').remove()"><i class="fa-solid fa-xmark"></i></button></div>' +
                '<textarea class="inp st-prompt" rows="2" placeholder="' + esc(t('agents.step_prompt_ph')) + '">' + esc(st.prompt || '') + '</textarea>' +
                '</div>'
            );
        };
        steps.forEach(addRow);
        $('#btn-add-ag-step').on('click', () => addRow({ title: '', prompt: '' }));
        $('#frm-agent').on('submit', function(e) {
            e.preventDefault();
            const arr = [];
            $('.ag-step-row').each(function() {
                const tt = $(this).find('.st-title').val().trim(), pp = $(this).find('.st-prompt').val().trim();
                if (tt || pp) arr.push({ title: tt || 'Step', prompt: pp });
            });
            $.post('index.php?action=save_agent', $(this).serialize() + '&steps=' + encodeURIComponent(JSON.stringify(arr)), res => {
                if (res.success) { closeModal(); toast(res.message); App.loadAgentsTab('agents'); } else toast(res.error, 'error');
            });
        });
        $('#modal-box').css('display', 'flex');
    },

    modalSkill(sk) {
        const d = sk || { id: 0, name: '', description: '', reference_files: '', instructions: '' };
        $('#modal-card').removeClass('modal-wide');
        $('#modal-title').text(t('agents.tab_skills'));
        $('#modal-body').html(
            '<form id="frm-skill"><input type="hidden" name="skill_id" value="' + esc(d.id) + '">' +
            '<label class="lbl">' + esc(t('agents.name')) + '</label><input name="name" class="inp" required value="' + esc(d.name) + '" style="margin-bottom:8px;">' +
            '<label class="lbl">' + esc(t('agents.desc')) + '</label><input name="description" class="inp" value="' + esc(d.description) + '" style="margin-bottom:8px;">' +
            '<label class="lbl">' + esc(t('agents.skill_refs')) + '</label><input name="reference_files" class="inp" value="' + esc(d.reference_files) + '" style="margin-bottom:8px;">' +
            '<label class="lbl">' + esc(t('agents.skill_inst')) + '</label><textarea name="instructions" class="inp" rows="5" required style="margin-bottom:12px;">' + esc(d.instructions) + '</textarea>' +
            '<div style="display:flex; justify-content:flex-end; gap:8px;"><button type="button" class="btn" onclick="closeModal()">' + esc(t('btn.cancel')) + '</button><button type="submit" class="btn btn-primary">' + esc(t('btn.save')) + '</button></div>' +
            '</form>'
        );
        $('#frm-skill').on('submit', function(e) {
            e.preventDefault();
            $.post('index.php?action=save_skill', $(this).serialize(), res => {
                if (res.success) { closeModal(); toast(res.message); App.loadAgentsTab('skills'); } else toast(res.error, 'error');
            });
        });
        $('#modal-box').css('display', 'flex');
    },

    loadUsersTab() {
        $('#users-access-wrap').html('<div style="padding:18px; text-align:center;"><i class="fa-solid fa-spinner fa-spin"></i></div>');
        $.getJSON('index.php?action=get_users_access', res => {
            if (!res.success) return;
            App._usersCache = res;
            $('#badge-users').text(res.users.length);
            let h = '<table id="dt-users" class="display"><thead><tr><th>Email</th><th>' + esc(t('set.user_role_lbl')) + '</th><th>' + esc(t('set.user_access_lbl')) + '</th><th>' + esc(t('col.actions')) + '</th></tr></thead><tbody>';
            res.users.forEach(u => {
                const folders = u.role === 'admin' ? '<span class="pill st-fixed">' + esc(t('set.user_all_folders')) + '</span>' : (u.access || []).map(a => '<span class="pill sev-low">' + esc(a.project_name) + (a.can_edit_code == 1 ? ' [Edit]' : ' [Read]') + '</span>').join(' ');
                h += '<tr><td><strong>' + esc(u.email) + '</strong></td><td><span class="pill st-open">' + esc(u.role) + '</span></td><td>' + (folders || '-') + '</td><td style="display:flex; gap:5px;">' +
                    '<button class="btn btn-sm js-u-edit" data-u="' + esc(JSON.stringify(u)) + '"><i class="fa-solid fa-pen"></i></button>' +
                    '<button class="btn btn-danger btn-sm js-u-del" data-id="' + esc(u.id) + '"><i class="fa-solid fa-trash"></i></button>' +
                '</td></tr>';
            });
            h += '</tbody></table>';
            $('#users-access-wrap').html(h);
            $('#dt-users').DataTable({ pageLength: 10, language: dtLangConfig() });
            $('#users-access-wrap').off('click').on('click', '.js-u-edit', function() {
                App.modalUser(JSON.parse($(this).attr('data-u')));
            }).on('click', '.js-u-del', function() {
                const id = $(this).data('id');
                dmConfirm(t('btn.confirm'), t('modal.confirm_delete'), () => {
                    $.post('index.php?action=delete_user_access', { id }, r => { if (r.success) { toast(r.message); App.loadUsersTab(); } else toast(r.error, 'error'); });
                });
            });
        });
    },

    modalUser(u) {
        const d = u || { id: 0, email: '', role: 'developer', access: [] };
        const cache = App._usersCache || { projects: [], agents: [] };
        const accMap = {};
        (d.access || []).forEach(a => accMap[a.project_name] = a);

        let projRows = '';
        cache.projects.forEach(pn => {
            const cur = accMap[pn] || null;
            projRows += '<div class="u-proj-row" data-proj="' + esc(pn) + '" style="display:grid; grid-template-columns:1.3fr .8fr .8fr .7fr .7fr 1.3fr; gap:6px; align-items:center; padding:6px; border-bottom:1px solid var(--border); font-size:0.78rem;">' +
                '<label style="display:flex; gap:6px; align-items:center;"><input type="checkbox" class="up-has"' + (cur ? ' checked' : '') + '> <strong>' + esc(pn) + '</strong></label>' +
                '<label style="display:flex; gap:4px; align-items:center;"><input type="checkbox" class="up-edit"' + (!cur || cur.can_edit_code == 1 ? ' checked' : '') + '> ' + esc(t('set.perm_edit')) + '</label>' +
                '<label style="display:flex; gap:4px; align-items:center;"><input type="checkbox" class="up-audit"' + (!cur || cur.can_run_audit == 1 ? ' checked' : '') + '> ' + esc(t('set.perm_audit')) + '</label>' +
                '<label style="display:flex; gap:4px; align-items:center;"><input type="checkbox" class="up-ide"' + (!cur || cur.can_use_ide != 0 ? ' checked' : '') + '> ' + esc(t('set.perm_ide')) + '</label>' +
                '<label style="display:flex; gap:4px; align-items:center;"><input type="checkbox" class="up-ai"' + (!cur || cur.can_use_ai != 0 ? ' checked' : '') + '> ' + esc(t('set.perm_ai')) + '</label>' +
                '<input type="text" class="inp up-agents" style="padding:3px 6px; font-size:0.74rem;" value="' + esc(cur ? cur.allowed_agent_ids : '*') + '" title="IDs agentes (* = todos)">' +
            '</div>';
        });
        const agHint = cache.agents.map(a => a.id + ':' + a.name).join(' | ');
        $('#modal-card').removeClass('modal-wide');
        $('#modal-title').text(d.id ? t('set.edit_user') : t('set.new_user'));
        $('#modal-body').html(
            '<form id="frm-user"><input type="hidden" name="user_id" value="' + esc(d.id) + '">' +
            '<div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:8px;">' +
            '  <div><label class="lbl">Email</label><input type="email" name="email" class="inp" required value="' + esc(d.email) + '"></div>' +
            '  <div><label class="lbl">' + esc(t('set.user_role_lbl')) + '</label><select name="role" class="inp"><option value="developer"' + (d.role==='developer'?' selected':'') + '>Developer</option><option value="manager"' + (d.role==='manager'?' selected':'') + '>Manager</option><option value="auditor"' + (d.role==='auditor'?' selected':'') + '>Auditor (RO)</option><option value="admin"' + (d.role==='admin'?' selected':'') + '>Admin</option></select></div>' +
            '</div>' +
            '<label class="lbl">' + esc(d.id ? t('set.user_pass_edit') : t('set.user_pass_new')) + '</label><input type="password" name="password" class="inp" style="margin-bottom:10px;">' +
            '<label class="lbl">' + esc(t('set.user_access_lbl')) + ' (* = all | ' + esc(agHint) + ')</label>' +
            '<div style="max-height:220px; overflow-y:auto; border:1px solid var(--border); border-radius:8px; margin-bottom:12px;">' + projRows + '</div>' +
            '<div style="display:flex; justify-content:flex-end; gap:8px;"><button type="button" class="btn" onclick="closeModal()">' + esc(t('btn.cancel')) + '</button><button type="submit" class="btn btn-primary">' + esc(t('btn.save')) + '</button></div>' +
            '</form>'
        );
        $('#frm-user').on('submit', function(e) {
            e.preventDefault();
            const perms = [];
            $('.u-proj-row').each(function() {
                if ($(this).find('.up-has').is(':checked')) {
                    perms.push({
                        project_name: $(this).data('proj'),
                        can_edit_code: $(this).find('.up-edit').is(':checked') ? 1 : 0,
                        can_run_audit: $(this).find('.up-audit').is(':checked') ? 1 : 0,
                        can_use_ide: $(this).find('.up-ide').is(':checked') ? 1 : 0,
                        can_use_ai: $(this).find('.up-ai').is(':checked') ? 1 : 0,
                        allowed_agent_ids: $(this).find('.up-agents').val().trim() || '*'
                    });
                }
            });
            $.post('index.php?action=save_user_access', $(this).serialize() + '&access_json=' + encodeURIComponent(JSON.stringify(perms)), res => {
                if (res.success) { closeModal(); toast(res.message); App.loadUsersTab(); } else toast(res.error, 'error');
            });
        });
        $('#modal-box').css('display', 'flex');
    },

    generateRootPortal(confirmOverwrite) {
        $.post('index.php?action=generate_root_portal', { confirm_overwrite: confirmOverwrite ? 1 : 0 }, res => {
            if (!res.success) return toast(res.error || t('msg.error_generic'), 'error');
            if (res.needs_confirm) {
                dmConfirm(t('btn.confirm'), t('set.portal_confirm', { target: res.target }), () => App.generateRootPortal(true));
                return;
            }
            toast(res.message);
        });
    },

    toggleKeyEdit(prov) {
        $('#key-edit-' + prov).toggle();
        if ($('#key-edit-' + prov).is(':visible')) $('#key_' + prov + '_default').focus();
    },
    deleteProviderKey(prov) {
        dmConfirm(t('btn.confirm'), t('set.key_del_confirm', { prov: prov.toUpperCase() }), () => {
            $.post('index.php?action=delete_provider_key', { provider: prov }, res => {
                if (!res.success) return toast(res.error, 'error');
                $('#key_' + prov + '_default').val('');
                $('#key-status-' + prov).hide();
                $('#key-edit-' + prov).show();
                App.refreshModelsUI(res);
                toast(res.message);
            });
        });
    },
    refreshModelsUI(res) {
        if (res.all_models) {
            const rows = [...res.all_models].sort((a, b) => (b.is_active - a.is_active) || (a.priority - b.priority));
            let h = '';
            rows.forEach(m => {
                h += '<div class="model-prio-row" data-provider="' + esc(m.provider) + '" data-model="' + esc(m.model_id) + '" style="display:flex; justify-content:space-between; align-items:center; padding:8px; border-bottom:1px solid var(--border);">' +
                    '<label style="display:flex; align-items:center; gap:10px; cursor:pointer;"><input type="checkbox" class="m-active"' + (m.is_active == 1 ? ' checked' : '') + '><span class="pill st-open">' + esc(String(m.provider).toUpperCase()) + '</span><span class="pill sev-low">' + esc(m.type) + '</span><strong>' + esc(m.name) + '</strong><small style="color:var(--text-dim)">' + esc(m.model_id) + '</small></label>' +
                    '<div style="display:flex; align-items:center; gap:6px;"><small style="color:var(--text-dim)">' + esc(t('set.order_lbl')) + ':</small><input type="number" class="inp m-prio" value="' + esc(m.priority) + '" min="1" max="99" style="width:74px; text-align:center;"></div>' +
                    '</div>';
            });
            $('#models-cascade-list').html(h || '<div style="padding:16px; color:var(--text-dim); text-align:center;">' + esc(t('set.no_active_models')) + '</div>');
        }
        if (res.chat_models) {
            const cur = $('#ide-model-select').val();
            let opts = '<option value="auto">Auto (Cascade)</option>';
            res.chat_models.forEach(cm => {
                opts += '<option value="' + esc(cm.model_id) + '"' + (cm.model_id === cur ? ' selected' : '') + '>#' + cm.priority + ' [' + esc(String(cm.provider).toUpperCase()) + '] ' + esc(cm.name) + '</option>';
            });
            $('#ide-model-select').html(opts);
        }
    },
    saveKeys() {
        const payload = {};
        (window.PROVIDER_KEYS || ['ollama','lmstudio','gemini','openai','claude','xai']).forEach(p => {
            const d = ($('#key_' + p + '_default').val() || '').trim();
            const i = ($('#key_' + p + '_image').val() || '').trim();
            const ep = ($('#endpoint_' + p).val() || '').trim();
            const ctx = ($('#ctx_' + p).val() || '').trim();
            if (d) payload['key_' + p + '_default'] = d;
            if (i) payload['key_' + p + '_image'] = i;
            if (ep) payload['endpoint_' + p] = ep;
            if (ctx) payload['ctx_' + p] = ctx;
        });
        $.post('index.php?action=save_keys', payload, res => {
            if (!res.success) return toast(res.error, 'error');
            (window.PROVIDER_KEYS || []).forEach(p => {
                if (payload['key_' + p + '_default']) {
                    $('#key_' + p + '_default').val('');
                    $('#key-status-' + p).css('display', 'flex');
                    $('#key-edit-' + p).hide();
                }
            });
            App.refreshModelsUI(res);
            toast(res.message);
        });
    },
    refreshAllModels() {
        toast(t('msg.loading'));
        $.post('index.php?action=refresh_all_models', {}, res => {
            if (!res.success) return toast(res.error, 'error');
            App.refreshModelsUI(res);
            toast(res.message);
        });
    },
    syncProvider(prov) {
        toast(t('msg.loading'));
        const apiKey = ($('#key_' + prov + '_default').val() || '').trim();
        const imgKey = ($('#key_' + prov + '_image').val() || '').trim();
        const ep     = ($('#endpoint_' + prov).val() || '').trim();
        const ctx    = ($('#ctx_' + prov).val() || '').trim();
        $.post('index.php?action=sync_models', { provider: prov, api_key: apiKey, image_key: imgKey, endpoint: ep, ctx_tokens: ctx }, res => {
            if (!res.success) return toast(res.error, 'error');
            if (apiKey) {
                $('#key_' + prov + '_default').val('');
                $('#key-status-' + prov).css('display', 'flex');
                $('#key-edit-' + prov).hide();
            }
            App.refreshModelsUI(res);
            toast(res.message);
        });
    },
    saveModelsPrio() {
        const list = [];
        $('.model-prio-row').each(function() {
            list.push({ provider: $(this).data('provider'), model_id: $(this).data('model'), priority: parseInt($(this).find('.m-prio').val(), 10) || 10, is_active: $(this).find('.m-active').is(':checked') ? 1 : 0 });
        });
        list.sort((a, b) => (b.is_active - a.is_active) || (a.priority - b.priority));
        $.post('index.php?action=save_models_priority', { models_json: JSON.stringify(list) }, res => {
            if (res.success) {
                const $box = $('#models-cascade-list');
                const rows = $box.find('.model-prio-row').get();
                rows.sort((ra, rb) => {
                    const aa = $(ra).find('.m-active').is(':checked') ? 1 : 0;
                    const ab = $(rb).find('.m-active').is(':checked') ? 1 : 0;
                    if (aa !== ab) return ab - aa;
                    return (parseInt($(ra).find('.m-prio').val(), 10) || 10) - (parseInt($(rb).find('.m-prio').val(), 10) || 10);
                });
                $.each(rows, (_, r) => $box.append(r));
                toast(res.message);
            } else toast(res.error, 'error');
        });
    },
    uploadLangPack() {
        const file = document.getElementById('lang-pack-file').files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = () => {
            $.post('index.php?action=upload_lang_pack', { json: reader.result }, res => {
                if (res.success) { toast(res.message); window.location.href = '?lang=' + encodeURIComponent(res.code); }
                else toast(res.error, 'error');
            });
        };
        reader.readAsText(file);
    },
    setTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        if (IDE.editor) IDE.editor.setOption('theme', theme === 'light' ? 'eclipse' : 'dracula');
        $.post('index.php?action=set_theme', { theme });
    },

    openSectionHelp() {
        const activeView = $('.view-pane.active').attr('id')?.replace('view-', '') || 'dashboard';
        const map = {
            dashboard: [t('tour.step_dash_t'), t('tour.step_dash_d')],
            projects:  [t('tour.step_proj_t'), t('tour.step_proj_d')],
            auditor:   [t('tour.step_audit_t'), t('tour.step_audit_d')],
            ide:       [t('tour.step_ide_t'), t('tour.step_ide_d') + '<br><br><code>' + esc(t('help.shortcuts')) + '</code>'],
            agents:    [t('tour.step_agents_t'), t('tour.step_agents_d')],
            settings:  [t('tour.step_set_t'), t('tour.step_set_d')]
        };
        const info = map[activeView] || map.dashboard;
        $('#modal-card').removeClass('modal-wide');
        $('#modal-title').html('<i class="fa-solid fa-circle-question" style="color:var(--primary)"></i> ' + esc(t('help.modal_title')) + ': ' + esc(info[0]));
        $('#modal-body').html(
            '<p style="font-size:0.9rem;line-height:1.55;margin-bottom:14px;">' + info[1] + '</p>' +
            '<div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;">' +
            '  <button type="button" class="btn btn-success" onclick="closeModal();VoiceCopilot.toggle(true);"><i class="fa-solid fa-microphone"></i> ' + esc(t('voice.btn_start')) + '</button>' +
            '  <button type="button" class="btn btn-primary" onclick="closeModal();GuidedTour.start();"><i class="fa-solid fa-route"></i> ' + esc(t('help.replay_tour')) + '</button>' +
            '</div>'
        );
        $('#modal-box').css('display', 'flex');
    },

    loadApiTokensTab() {
        const bridgeUrl = window.location.origin + window.location.pathname + '?action=ai_bridge';
        $('#api-bridge-url').text(bridgeUrl);
        $.getJSON('index.php?action=get_api_tokens', res => {
            if (!res.success) return;
            const rows = res.tokens || [];
            if (!rows.length) { $('#api-tokens-list').html('<p style="color:var(--text-dim);font-size:0.84rem;">-</p>'); return; }
            let h = '<table class="display" style="width:100%;border-collapse:collapse;"><thead><tr><th style="text-align:left;padding:8px;">Nombre</th><th style="text-align:left;padding:8px;">Prefijo</th><th style="text-align:left;padding:8px;">Último uso</th><th style="text-align:left;padding:8px;">Acciones</th></tr></thead><tbody>';
            rows.forEach(tk => {
                h += '<tr style="border-top:1px solid var(--border);"><td style="padding:8px;"><strong>' + esc(tk.name) + '</strong></td><td style="padding:8px;"><code>' + esc(tk.token_prefix) + '</code></td><td style="padding:8px;">' + esc(tk.last_used_at || '-') + '</td><td style="padding:8px;"><button class="btn btn-danger btn-sm js-del-tok" data-id="' + esc(tk.id) + '"><i class="fa-solid fa-trash"></i></button></td></tr>';
            });
            h += '</tbody></table>';
            $('#api-tokens-list').html(h);
            $('#api-tokens-list .js-del-tok').on('click', function() {
                const id = $(this).data('id');
                $.post('index.php?action=delete_api_token', { id }, r => { if (r.success) { toast(r.message); App.loadApiTokensTab(); } });
            });
        });
    },

    createApiToken() {
        const name = $('#api-token-name').val().trim() || 'AI Agent';
        $.post('index.php?action=create_api_token', { name }, res => {
            if (!res.success) return toast(res.error, 'error');
            $('#api-token-name').val('');
            $('#api-token-revealed').show().html('<strong>' + esc(t('set.api_token_once')) + '</strong><br><code style="font-size:0.9rem;user-select:all;">' + esc(res.token) + '</code>');
            App.loadApiTokensTab();
        });
    },

    copyExternalAiPrompt() {
        const bridgeUrl = window.location.origin + window.location.pathname + '?action=ai_bridge';
        const promptTxt = "Puedes operar mis proyectos usando la API DevonMux Bridge en:\nURL: " + bridgeUrl + "\nHeader: Authorization: Bearer <TU_TOKEN_DMX>\nEmpieza llamando a GET " + bridgeUrl + "&op=capabilities para descubrir todas las operaciones disponibles (list_projects, list_files, read_file, search_text, run_audit, propose_ghost, apply_patch).";
        navigator.clipboard?.writeText(promptTxt).then(() => toast(t('msg.saved'))).catch(() => alert(promptTxt));
    }
};

const IDE = {
    project: window.ACTIVE_PROJECT_INIT || '',
    file: window.ACTIVE_FILE_INIT || '',
    selectedDir: '',
    canEdit: true,
    isGhost: false, isDirty: false, suppressChange: false, initialContent: '', editor: null,
    patchQueue: [], patchIdx: 0, patchMark: null,
    searchMatches: [], searchIdx: -1, searchMarks: [],

    init() {
        const ta = document.getElementById('ide-textarea');
        if (ta && typeof CodeMirror !== 'undefined') {
            const cmTheme = document.documentElement.getAttribute('data-theme') === 'light' ? 'eclipse' : 'dracula';
            IDE.editor = CodeMirror.fromTextArea(ta, {
                lineNumbers: true, mode: IDE.detectMode(IDE.file), theme: cmTheme,
                indentUnit: 4, matchBrackets: true, lineWrapping: true, styleActiveLine: true
            });
            IDE.editor.on('change', () => {
                if (IDE.suppressChange) return;
                IDE.isDirty = (IDE.editor.getValue() !== IDE.initialContent);
                $('#ide-dirty-badge').toggle(IDE.isDirty);
                if ($('#ide-find-input').val().trim()) IDE.runSearch(false);
            });
        }

        $(document).on('click', '.js-ide-proj', function() { IDE.switchProject($(this).data('project')); });
        $('#ide-filter-proj').on('keyup', function() {
            const v = this.value.toLowerCase();
            $('.js-ide-proj').each(function() { $(this).toggle($(this).text().toLowerCase().includes(v)); });
        });
        $('#ide-filter-file').on('keyup', function() {
            const v = this.value.toLowerCase();
            $('#ide-file-list .ide-item, #ide-file-list .ide-dir-item').each(function() { $(this).toggle($(this).text().toLowerCase().includes(v)); });
        });
        $('#ide-model-select').on('change', function() { $.post('index.php?action=set_active_model', { model_id: this.value }); });

        $('#ide-find-input').on('input', () => IDE.runSearch(true));
        $('#ide-find-input').on('keydown', e => {
            if (e.key === 'Enter') { e.preventDefault(); e.shiftKey ? IDE.findPrev() : IDE.findNext(); }
        });
        $('#ide-find-case').on('click', function() { $(this).toggleClass('active'); IDE.runSearch(true); });
        $('#ide-find-regex').on('click', function() { $(this).toggleClass('active'); IDE.runSearch(true); });
        $('#ide-find-prev').on('click', () => IDE.findPrev());
        $('#ide-find-next').on('click', () => IDE.findNext());
        $('#ide-replace-one').on('click', () => IDE.replaceOne());
        $('#ide-replace-all').on('click', () => IDE.replaceAll());
        $('#ide-goto-btn').on('click', () => IDE.gotoLine($('#ide-goto-input').val()));
        $('#ide-goto-input').on('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); IDE.gotoLine(e.target.value); } });
        $('#ide-wrap-btn').on('click', () => IDE.toggleWrap());

        window.addEventListener('keydown', e => {
            if (!$('#view-ide').hasClass('active')) return;
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); IDE.saveActive(); }
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'f') { e.preventDefault(); $('#ide-find-input').focus().select(); }
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'h') { e.preventDefault(); $('#ide-replace-input').focus().select(); }
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'g') { e.preventDefault(); $('#ide-goto-input').focus().select(); }
        });

        if (IDE.project) {
            IDE.applyProjectWriteState(IDE.project);
            IDE.refreshFiles(() => {
                const firstFile = $('#ide-file-list .ide-item').first().attr('data-path');
                const target = (IDE.file && $('#ide-file-list .ide-item').filter((_, el) => $(el).attr('data-path') === IDE.file).length) ? IDE.file : firstFile;
                if (target) IDE.loadFile(target);
            });
        }
    },

    applyProjectWriteState(proj) {
        const found = App.projectsList.find(x => x.name === proj);
        const canEdit = found ? (found.can_edit !== false && !found.read_only) : true;
        IDE.canEdit = canEdit;
        $('#ide-readonly-badge').toggle(!canEdit);
        $('.ide-write-btn').prop('disabled', !canEdit);
        if (IDE.editor) IDE.editor.setOption('readOnly', !canEdit);
    },

    detectMode(fname) {
        const ext = (fname || '').split('.').pop().toLowerCase();
        if (ext === 'js') return 'javascript';
        if (ext === 'json') return { name: 'javascript', json: true };
        if (ext === 'css') return 'css';
        if (ext === 'html' || ext === 'htm') return 'htmlmixed';
        if (ext === 'sql') return 'sql';
        if (ext === 'xml' || ext === 'svg') return 'xml';
        return { name: 'application/x-httpd-php', startOpen: true };
    },

    switchProject(proj, cb) {
        const runSwitch = () => {
            IDE.project = proj;
            IDE.selectedDir = '';
            $('.js-ide-proj').removeClass('active').filter((_, el) => $(el).data('project') === proj).addClass('active');
            const found = App.projectsList.find(x => x.name === proj);
            $('#ide-active-proj-label').text(found ? (found.label || found.name) : proj);
            if ($('#ide-ficha-proj-select').length) $('#ide-ficha-proj-select').val(proj);
            IDE.applyProjectWriteState(proj);
            IDE.refreshFiles(() => {
                if (typeof cb === 'function') cb();
                else {
                    const first = $('#ide-file-list .ide-item').first().attr('data-path');
                    if (first) IDE.loadFile(first);
                }
            });
        };
        if (IDE.isDirty) dmConfirm(t('btn.confirm'), t('modal.confirm_unsaved'), runSwitch);
        else runSwitch();
    },

    refreshFiles(cb) {
        if (!IDE.project) return;
        $.getJSON('index.php?action=get_project_files&project=' + encodeURIComponent(IDE.project), res => {
            if (!res.success) return;
            const $list = $('#ide-file-list').empty();
            (res.dirs || []).forEach(d => {
                const $dir = $('<div class="ide-dir-item"></div>')
                    .toggleClass('active', IDE.selectedDir === d)
                    .attr('data-dir', d)
                    .append($('<span></span>').append($('<i class="fa-solid fa-folder" style="margin-right:6px;"></i>')).append(document.createTextNode(d + '/')));
                const $delBtn = $('<button type="button" class="btn btn-danger btn-sm ide-write-btn" style="padding:2px 6px;min-height:22px;"><i class="fa-solid fa-trash"></i></button>')
                    .prop('disabled', !IDE.canEdit)
                    .on('click', ev => { ev.stopPropagation(); IDE.promptDeleteFolder(d); });
                $dir.append($delBtn);
                $dir.on('click', () => {
                    IDE.selectedDir = (IDE.selectedDir === d) ? '' : d;
                    $('#ide-file-list .ide-dir-item').removeClass('active');
                    if (IDE.selectedDir) $dir.addClass('active');
                    $('#ide-del-folder-btn').prop('disabled', !IDE.canEdit || !IDE.selectedDir);
                });
                $list.append($dir);
            });
            $('#ide-del-folder-btn').prop('disabled', !IDE.canEdit || !IDE.selectedDir);
            (res.files || []).forEach(f => {
                const $el = $('<div class="ide-item"></div>')
                    .toggleClass('ghost', !!f.is_ghost)
                    .toggleClass('active', f.path === IDE.file && !!f.is_ghost === IDE.isGhost)
                    .attr('data-path', f.path).attr('data-ghost', f.is_ghost ? '1' : '0')
                    .append($('<span></span>').append($('<i class="fa-solid ' + (f.is_ghost ? 'fa-ghost' : 'fa-file-code') + '" style="margin-right:6px;"></i>')).append(document.createTextNode(f.path)))
                    .append($('<small style="color:var(--text-dim)"></small>').text(f.size_kb + 'k'));
                $el.on('click', () => f.is_ghost ? IDE.loadGhost(f.path) : IDE.loadFile(f.path));
                $list.append($el);
            });
            if (typeof cb === 'function') cb();
        });
    },

    loadFile(file, cb) {
        const doLoad = () => {
            IDE.isGhost = false; $('#ide-ghost-banner').hide();
            $.post('index.php?action=load_file', { project: IDE.project, file }, res => {
                if (!res.success) return toast(res.error, 'error');
                IDE.file = res.path; $('#ide-current-file').text(res.path);
                $('#ide-file-list .ide-item').removeClass('active').filter((_, el) => $(el).attr('data-path') === res.path && $(el).attr('data-ghost') === '0').addClass('active');
                if (res.is_image) {
                    $('#ide-code-wrap, #ide-pdf-wrap, #ide-search-bar').hide();
                    $('#ide-img-preview').attr('src', res.url); $('#ide-img-desc').val(res.description || '');
                    $('#ide-image-wrap').css('display', 'flex');
                } else if (res.is_pdf) {
                    $('#ide-code-wrap, #ide-image-wrap, #ide-search-bar').hide();
                    $('#ide-pdf-frame').attr('src', res.url); $('#ide-pdf-wrap').show();
                } else {
                    $('#ide-image-wrap, #ide-pdf-wrap').hide();
                    $('#ide-code-wrap').show();
                    $('#ide-search-bar').css('display', 'flex');
                    IDE.setCode(res.content, res.path);
                }
                if (typeof cb === 'function') cb();
            });
        };
        if (IDE.isDirty && IDE.file !== file) dmConfirm(t('btn.confirm'), t('modal.confirm_unsaved'), doLoad);
        else doLoad();
    },

    loadGhost(file, cb) {
        const doLoad = () => {
            IDE.isGhost = true;
            $.post('index.php?action=load_ghost_file', { project: IDE.project, file }, res => {
                if (!res.success) return toast(res.error, 'error');
                IDE.file = res.path; $('#ide-current-file').text(res.path + ' [Ghost]');
                $('#ide-ghost-banner').css('display', 'flex');
                $('#ide-image-wrap, #ide-pdf-wrap').hide();
                $('#ide-code-wrap').show();
                $('#ide-search-bar').css('display', 'flex');
                IDE.setCode(res.content, res.path);
                if (typeof cb === 'function') cb();
            });
        };
        if (IDE.isDirty && IDE.file !== file) dmConfirm(t('btn.confirm'), t('modal.confirm_unsaved'), doLoad);
        else doLoad();
    },

    setCode(content, filename) {
        const norm = String(content ?? '').replace(/\r\n/g, '\n').replace(/\r/g, '\n');
        IDE.clearSearchMarks();
        IDE.suppressChange = true;
        IDE.isDirty = false;
        $('#ide-dirty-badge').hide();
        if (IDE.editor) {
            IDE.editor.setValue(norm);
            IDE.editor.clearHistory();
            IDE.editor.setOption('mode', IDE.detectMode(filename));
            IDE.initialContent = IDE.editor.getValue();
            setTimeout(() => {
                IDE.editor.refresh();
                IDE.suppressChange = false;
                if ($('#ide-find-input').val().trim()) IDE.runSearch(false);
            }, 60);
        } else {
            IDE.initialContent = norm;
            IDE.suppressChange = false;
        }
    },

    clearSearchMarks() {
        (IDE.searchMarks || []).forEach(m => m.clear());
        IDE.searchMarks = [];
        IDE.searchMatches = [];
        IDE.searchIdx = -1;
        $('#ide-find-count').text('0/0');
    },

    buildSearchQuery() {
        const raw = $('#ide-find-input').val();
        if (!raw) return null;
        const caseSens = $('#ide-find-case').hasClass('active');
        const isRegex  = $('#ide-find-regex').hasClass('active');
        if (isRegex) {
            try { return new RegExp(raw, caseSens ? 'g' : 'gi'); }
            catch (e) { return null; }
        }
        return raw;
    },

    runSearch(jumpToFirst = true) {
        if (!IDE.editor) return;
        IDE.clearSearchMarks();
        const query = IDE.buildSearchQuery();
        if (!query) return;

        const doc = IDE.editor.getDoc();
        const caseFold = !$('#ide-find-case').hasClass('active');
        const cursor = IDE.editor.getSearchCursor(query, { line: 0, ch: 0 }, { caseFold });
        let count = 0;
        while (cursor.findNext() && count < 2000) {
            const from = cursor.from(), to = cursor.to();
            if (from.line === to.line && from.ch === to.ch) break;
            IDE.searchMatches.push({ from, to });
            IDE.searchMarks.push(doc.markText(from, to, { className: 'cm-find-hit' }));
            count++;
        }
        if (!IDE.searchMatches.length) {
            $('#ide-find-count').text('0/0');
            return;
        }
        if (jumpToFirst) {
            IDE.searchIdx = 0;
            IDE.focusSearchMatch();
        } else {
            $('#ide-find-count').text('0/' + IDE.searchMatches.length);
        }
    },

    focusSearchMatch() {
        if (!IDE.editor || !IDE.searchMatches.length) return;
        if (IDE.searchIdx < 0) IDE.searchIdx = IDE.searchMatches.length - 1;
        if (IDE.searchIdx >= IDE.searchMatches.length) IDE.searchIdx = 0;

        const doc = IDE.editor.getDoc();
        const m = IDE.searchMatches[IDE.searchIdx];
        if (IDE._activeHitMark) { IDE._activeHitMark.clear(); IDE._activeHitMark = null; }
        IDE._activeHitMark = doc.markText(m.from, m.to, { className: 'cm-find-hit-active' });
        IDE.editor.setSelection(m.from, m.to);
        IDE.editor.scrollIntoView({ from: m.from, to: m.to }, 120);
        $('#ide-find-count').text((IDE.searchIdx + 1) + '/' + IDE.searchMatches.length);
    },

    findNext() {
        if (!IDE.searchMatches.length) return IDE.runSearch(true);
        IDE.searchIdx++;
        IDE.focusSearchMatch();
    },

    findPrev() {
        if (!IDE.searchMatches.length) return IDE.runSearch(true);
        IDE.searchIdx--;
        IDE.focusSearchMatch();
    },

    replaceOne() {
        if (!IDE.editor || !IDE.canEdit) return toast(t('msg.readonly_blocked'), 'error');
        if (!IDE.searchMatches.length) { IDE.runSearch(true); return; }
        if (IDE.searchIdx < 0 || IDE.searchIdx >= IDE.searchMatches.length) IDE.searchIdx = 0;
        const m = IDE.searchMatches[IDE.searchIdx];
        const rep = $('#ide-replace-input').val();
        IDE.editor.getDoc().replaceRange(rep, m.from, m.to);
        IDE.runSearch(false);
        if (IDE.searchMatches.length) {
            if (IDE.searchIdx >= IDE.searchMatches.length) IDE.searchIdx = 0;
            IDE.focusSearchMatch();
        }
    },

    replaceAll() {
        if (!IDE.editor || !IDE.canEdit) return toast(t('msg.readonly_blocked'), 'error');
        const query = IDE.buildSearchQuery();
        if (!query) return;
        const rep = $('#ide-replace-input').val();
        const doc = IDE.editor.getDoc();
        const caseFold = !$('#ide-find-case').hasClass('active');
        let replaced = 0;
        IDE.editor.operation(() => {
            const cursor = IDE.editor.getSearchCursor(query, { line: 0, ch: 0 }, { caseFold });
            while (cursor.findNext() && replaced < 5000) {
                const from = cursor.from(), to = cursor.to();
                if (from.line === to.line && from.ch === to.ch) break;
                cursor.replace(rep);
                replaced++;
            }
        });
        IDE.runSearch(false);
        toast(t('ide.replaced_count', { count: replaced }));
    },

    gotoLine(val) {
        if (!IDE.editor) return;
        const ln = Math.max(1, parseInt(val, 10) || 1);
        const target = Math.min(ln - 1, Math.max(0, IDE.editor.lineCount() - 1));
        IDE.editor.focus();
        IDE.editor.setCursor({ line: target, ch: 0 });
        IDE.editor.scrollIntoView({ line: target, ch: 0 }, 150);
    },

    toggleWrap() {
        if (!IDE.editor) return;
        const cur = !IDE.editor.getOption('lineWrapping');
        IDE.editor.setOption('lineWrapping', cur);
        $('#ide-wrap-btn').toggleClass('active', cur);
    },

    openSelectedFicha() {
        const proj = ($('#ide-ficha-proj-select').length ? $('#ide-ficha-proj-select').val() : '') || IDE.project || (App.projectsList[0]?.name || '');
        if (!proj) return;
        App.goView('projects');
        App.openFicha(proj);
    },

    copyActiveFilePath() {
        if (!IDE.file) return;
        navigator.clipboard?.writeText(IDE.file).then(() => toast(IDE.file)).catch(() => toast(IDE.file));
    },

    saveActive() {
        if (!IDE.project || !IDE.file || !IDE.editor) return;
        if (!IDE.canEdit) return toast(t('msg.readonly_blocked'), 'error');
        $.post('index.php?action=save_file', { project: IDE.project, file: IDE.file, content: IDE.editor.getValue(), notes: $('#ide-save-note').val() || 'IDE save' }, res => {
            if (res.success) {
                IDE.initialContent = IDE.editor.getValue();
                IDE.isDirty = false;
                $('#ide-dirty-badge').hide();
                toast(res.message);
                IDE.refreshFiles();
            } else toast(res.error, 'error');
        });
    },

    promptNewFile() {
        if (!IDE.project) return;
        if (!IDE.canEdit) return toast(t('msg.readonly_blocked'), 'error');
        const prefix = IDE.selectedDir ? IDE.selectedDir + '/' : '';
        dmPrompt(t('ide.new_file') + ' (' + IDE.project + ')', t('modal.prompt_new_file'), prefix, name => {
            $.post('index.php?action=create_file', { project: IDE.project, filename: name }, res => {
                if (res.success) { toast(res.message); IDE.refreshFiles(() => IDE.loadFile(res.file)); }
                else toast(res.error, 'error');
            });
        });
    },

    promptNewFolder() {
        if (!IDE.project) return;
        if (!IDE.canEdit) return toast(t('msg.readonly_blocked'), 'error');
        const prefix = IDE.selectedDir ? IDE.selectedDir + '/' : '';
        dmPrompt(t('ide.new_folder') + ' (' + IDE.project + ')', t('modal.prompt_new_folder'), prefix, folder => {
            $.post('index.php?action=create_folder', { project: IDE.project, folder }, res => {
                if (res.success) { toast(res.message); IDE.selectedDir = res.folder; IDE.refreshFiles(); }
                else toast(res.error, 'error');
            });
        });
    },

    promptDeleteSelectedFolder() {
        if (!IDE.selectedDir) return;
        IDE.promptDeleteFolder(IDE.selectedDir);
    },

    promptDeleteFolder(folder) {
        if (!IDE.project || !folder) return;
        if (!IDE.canEdit) return toast(t('msg.readonly_blocked'), 'error');
        dmConfirm(t('folder.delete_btn'), t('folder.del_confirm_1', { folder, project: IDE.project }), () => {
            $.post('index.php?action=delete_folder', { project: IDE.project, folder, confirm_step: 1 }, res => {
                if (!res.success) return toast(res.error, 'error');
                if (res.needs_double_confirm) {
                    const msg = t('folder.del_double_msg', { folder: res.folder, files: res.files_count, dirs: res.dirs_count, name: res.folder_name });
                    dmPrompt(t('folder.del_double_title'), msg, '', typed => {
                        $.post('index.php?action=delete_folder', { project: IDE.project, folder: res.folder, confirm_step: 2, confirm_name: typed }, r2 => {
                            if (!r2.success) return toast(r2.error, 'error');
                            if (IDE.selectedDir === res.folder) IDE.selectedDir = '';
                            toast(r2.message);
                            IDE.refreshFiles();
                        });
                    });
                    return;
                }
                if (IDE.selectedDir === folder) IDE.selectedDir = '';
                toast(res.message);
                IDE.refreshFiles();
            });
        });
    },

    renameActive() {
        if (!IDE.file || IDE.isGhost) return;
        if (!IDE.canEdit) return toast(t('msg.readonly_blocked'), 'error');
        dmPrompt(t('ide.rename'), t('modal.prompt_rename') + ' ' + IDE.file, IDE.file, nn => {
            if (!nn || nn === IDE.file) return;
            $.post('index.php?action=rename_physical_file', { project: IDE.project, old_file: IDE.file, new_file: nn }, res => {
                if (res.success) { toast(res.message); IDE.file = res.new_file; IDE.refreshFiles(() => IDE.loadFile(res.new_file)); }
                else toast(res.error, 'error');
            });
        });
    },

    deleteActive() {
        if (!IDE.file) return;
        if (!IDE.isGhost && !IDE.canEdit) return toast(t('msg.readonly_blocked'), 'error');
        dmConfirm(t('btn.confirm'), t('modal.confirm_delete'), () => {
            $.post('index.php?action=' + (IDE.isGhost ? 'delete_ghost_file' : 'delete_file'), { project: IDE.project, file: IDE.file }, res => {
                if (res.success) { toast(res.message); IDE.file = ''; $('#ide-current-file').text(''); IDE.setCode('', 'index.php'); IDE.refreshFiles(); }
                else toast(res.error, 'error');
            });
        });
    },

    previewActiveGhost() {
        window.open('index.php?action=preview_ghost&project=' + encodeURIComponent(IDE.project) + '&file=' + encodeURIComponent(IDE.file), '_blank');
    },

    materializeActiveGhost() {
        if (!IDE.canEdit) return toast(t('msg.readonly_blocked'), 'error');
        dmConfirm(t('btn.confirm'), t('modal.confirm_materialize'), () => {
            $.post('index.php?action=materialize_ghost', { project: IDE.project, file: IDE.file }, res => {
                if (res.success) { toast(res.message); IDE.refreshFiles(() => IDE.loadFile(IDE.file)); }
                else toast(res.error, 'error');
            });
        });
    },

    saveImageDesc() {
        $.post('index.php?action=save_file_meta', { project: IDE.project, file: IDE.file, description: $('#ide-img-desc').val() }, res => {
            if (res.success) toast(res.message); else toast(res.error, 'error');
        });
    },

    editImageAI() {
        const prompt = $('#ide-img-prompt').val().trim();
        if (!prompt) return;
        toast(t('msg.loading'));
        $.post('index.php?action=edit_image_ai', { project: IDE.project, file: IDE.file, prompt, model: $('#ide-img-model').val() }, res => {
            if (res.success) { toast(res.new_file); IDE.refreshFiles(() => IDE.loadFile(res.new_file)); }
            else toast(res.error, 'error');
        });
    },

    startPatchWizard(patches) { IDE.patchQueue = patches || []; IDE.patchIdx = 0; IDE.showPatchStep(); },
    showPatchStep() {
        if (IDE.patchMark) { IDE.patchMark.clear(); IDE.patchMark = null; }
        if (IDE.patchIdx >= IDE.patchQueue.length) { closeModal(); toast(t('msg.saved')); return; }
        const p = IDE.patchQueue[IDE.patchIdx];
        if (p.file && p.file !== IDE.file) IDE.loadFile(p.file, () => IDE.renderPatchModal(p));
        else IDE.renderPatchModal(p);
    },
    renderPatchModal(p) {
        if (!IDE.editor) return;
        const doc = IDE.editor.getDoc(), content = doc.getValue().replace(/\r\n/g, '\n');
        const search = p.search.replace(/\r\n/g, '\n').trim(), replace = p.replace.replace(/\r\n/g, '\n');
        const idx = content.indexOf(search);
        $('#modal-card').removeClass('modal-wide');
        $('#modal-title').text(t('ide.patch_title') + ' (' + (IDE.patchIdx + 1) + '/' + IDE.patchQueue.length + ')');
        if (idx === -1) {
            $('#modal-body').html('<p style="color:var(--danger); margin-bottom:10px;">' + esc(t('ide.patch_not_found')) + '</p><pre style="background:var(--bg); padding:10px; border-radius:8px; max-height:180px; overflow:auto;">' + esc(search) + '</pre><div style="display:flex; justify-content:flex-end; margin-top:12px;"><button class="btn" id="btn-patch-skip">' + esc(t('ide.patch_skip')) + '</button></div>');
            $('#btn-patch-skip').on('click', () => { IDE.patchIdx++; IDE.showPatchStep(); });
            $('#modal-box').css('display', 'flex'); return;
        }
        const from = doc.posFromIndex(idx), to = doc.posFromIndex(idx + search.length);
        IDE.editor.setSelection(from, to); IDE.editor.scrollIntoView({ from, to }, 120);
        IDE.patchMark = doc.markText(from, to, { className: 'cm-diff-pending' });
        $('#modal-body').html(
            '<pre style="background:rgba(239,68,68,0.12); padding:10px; border-radius:8px; max-height:140px; overflow:auto; margin-bottom:8px;">' + esc(search) + '</pre>' +
            '<pre style="background:rgba(16,185,129,0.12); padding:10px; border-radius:8px; max-height:140px; overflow:auto; margin-bottom:14px;">' + esc(replace) + '</pre>' +
            '<div style="display:flex; justify-content:flex-end; gap:8px;"><button class="btn" id="btn-patch-skip">' + esc(t('ide.patch_skip')) + '</button><button class="btn btn-primary" id="btn-patch-apply">' + esc(t('ide.patch_apply')) + '</button></div>'
        );
        $('#btn-patch-skip').on('click', () => { IDE.patchIdx++; IDE.showPatchStep(); });
        $('#btn-patch-apply').on('click', () => {
            doc.replaceRange(replace, from, to);
            if (IDE.patchMark) IDE.patchMark.clear();
            const mk = doc.markText(from, doc.posFromIndex(idx + replace.length), { className: 'cm-diff-highlight' });
            setTimeout(() => mk.clear(), 2500);
            IDE.isDirty = true; $('#ide-dirty-badge').show(); IDE.patchIdx++;
            if (IDE.patchIdx < IDE.patchQueue.length) IDE.showPatchStep();
            else { closeModal(); IDE.saveActive(); }
        });
        $('#modal-box').css('display', 'flex');
    }
};

const Copilot = {
    pendingXhr: null,
    open() { $('#ai-dock').css('display', 'flex'); Copilot.loadHistory(); },
    toggle() { $('#ai-dock').is(':visible') ? $('#ai-dock').hide() : Copilot.open(); },
    abortPending() {
        if (Copilot.pendingXhr && Copilot.pendingXhr.readyState !== 4) {
            Copilot.pendingXhr.abort();
            Copilot.pendingXhr = null;
        }
    },
    trace(msg) {
        const $tr = $('#copilot-trace');
        const ts = new Date().toLocaleTimeString();
        $tr.append(document.createTextNode('[' + ts + '] ' + msg + '\n')).scrollTop(999999);
    },
    loadHistory() {
        const targetProj = ($('#project-ficha-panel').is(':visible') && !$('#view-ide').hasClass('active')) ? App.currentFichaProject : IDE.project;
        if (!targetProj) return;
        $.getJSON('index.php?action=get_chat_history&project=' + encodeURIComponent(targetProj) + '&file=' + encodeURIComponent(IDE.file), res => {
            if (!res.success) return;
            $('#copilot-stream').empty();
            res.messages.forEach(m => Copilot.appendBubble(m.sender, m.message));
        });
    },
    send(overridePrompt, opts = {}) {
        const $inp = $('#copilot-input'), txt = overridePrompt || $inp.val().trim();
        if (!txt) return;
        if (!overridePrompt) $inp.val('');
        Copilot.abortPending();
        Copilot.appendBubble('user', txt);
        const $th = $('<div class="bubble assistant"><i class="fa-solid fa-spinner fa-spin"></i> ' + esc(t('ide.copilot_thinking')) + '</div>');
        $('#copilot-stream').append($th).scrollTop(999999);

        const inFicha = $('#project-ficha-panel').is(':visible') && !$('#view-ide').hasClass('active');
        const targetProj = inFicha ? App.currentFichaProject : (IDE.project || (App.projectsList[0]?.name || ''));
        const targetFile = inFicha ? '' : IDE.file;
        const targetCode = inFicha ? '' : (IDE.editor ? IDE.editor.getValue() : '');
        const selModel = $('#ide-model-select').val();
        const isVoice = !!opts.fromVoice || VoiceCopilot.active;

        Copilot.trace('POST chat_ai -> project=' + targetProj + ', model=' + selModel);
        const slowTimer = setTimeout(() => {
            Copilot.trace('> 45s: ' + t('ide.copilot_slow'));
            $th.html('<i class="fa-solid fa-spinner fa-spin"></i> ' + esc(t('ide.copilot_slow')));
        }, 45000);

        Copilot.pendingXhr = $.ajax({
            url: 'index.php?action=chat_ai',
            method: 'POST',
            dataType: 'json',
            timeout: 260000,
            data: {
                prompt: txt,
                project: targetProj,
                active_file: targetFile,
                model: selModel,
                skill_id: $('#copilot-skill-select').val(),
                code_context: targetCode,
                voice_mode: isVoice ? 1 : 0
            }
        })
        .done(res => {
            clearTimeout(slowTimer);
            Copilot.pendingXhr = null;
            $th.remove();
            if (!res || !res.success) {
                const errMsg = (res && res.error) || t('msg.error_generic');
                Copilot.trace('Error: ' + errMsg);
                Copilot.appendBubble('assistant', 'Error: ' + errMsg);
                if (isVoice) VoiceCopilot.speak(errMsg);
                return;
            }
            Copilot.trace('OK (' + (res.elapsed_sec ?? '?') + 's) -> ' + (res.used_model || 'auto'));
            Copilot.appendBubble('assistant', res.response, res.patches, res.ghosts, res.requested_files, res.used_model, targetProj, res.searches, res.proposed_tasks);
            if (res.ghosts && res.ghosts.length) IDE.refreshFiles();
            if (isVoice && res.response) VoiceCopilot.speak(res.response);
        })
        .fail((xhr, status, error) => {
            clearTimeout(slowTimer);
            Copilot.pendingXhr = null;
            $th.remove();
            if (status === 'abort') return;
            let message = t('msg.error_generic');
            if (status === 'timeout') message = 'Timeout (260s): el modelo no respondió dentro del límite.';
            else if (xhr.responseJSON && xhr.responseJSON.error) message = xhr.responseJSON.error;
            else if (xhr.responseText) message = xhr.responseText.substring(0, 500);
            else if (error) message = error;
            Copilot.trace('Fail (' + status + '): ' + message);
            Copilot.appendBubble('assistant', 'Error: ' + message);
        });
    },
    appendBubble(sender, text, patches, ghosts, requested, usedModel, targetProj, searches, proposedTasks) {
        const proj = targetProj || IDE.project;
        const $b = $('<div class="bubble ' + sender + '"></div>');
        if (usedModel) $b.append($('<div style="font-size:0.68rem; color:var(--primary); margin-bottom:4px;"></div>').text(usedModel));
        $b.append($('<div></div>').text(text));
        if (requested && requested.length) {
            requested.forEach(rf => {
                const $btn = $('<button class="btn btn-warning btn-sm" style="margin-top:6px;"><i class="fa-solid fa-share-from-square"></i> ' + esc(t('ide.send_file_btn')) + ': ' + esc(rf) + '</button>');
                $btn.on('click', () => $.post('index.php?action=load_file', { project: proj, file: rf }, r => r.success ? Copilot.send('File ' + rf + ":\n" + r.content) : toast(r.error, 'error')));
                $b.append($('<div style="margin-top:6px;"></div>').text(t('ide.request_file_msg') + ' ' + rf)).append($btn);
            });
        }
        if (searches && searches.length) {
            searches.forEach(q => {
                const $btn = $('<button class="btn btn-sm" style="margin-top:6px;margin-right:4px;"><i class="fa-solid fa-magnifying-glass"></i> ' + esc(t('ide.search_tool_btn')) + ': ' + esc(q) + '</button>');
                $btn.on('click', () => $.post('index.php?action=search_project_text', { project: proj, query: q }, r => {
                    if (!r.success) return toast(r.error, 'error');
                    const txt = (r.matches || []).slice(0, 20).map(m => m.file + ':' + m.line + ' -> ' + m.snippet).join('\n') || '0 matches';
                    Copilot.send('Search results for "' + q + '":\n' + txt);
                }));
                $b.append($btn);
            });
        }
        if (proposedTasks && proposedTasks.length) {
            proposedTasks.forEach(tk => {
                const $btn = $('<button class="btn btn-warning btn-sm" style="margin-top:6px;display:block;"><i class="fa-solid fa-list-check"></i> ' + esc(t('ide.create_task_tool_btn')) + ': ' + esc(tk.title) + '</button>');
                $btn.on('click', () => $.post('index.php?action=save_task', { project: proj, title: tk.title, priority: tk.priority, description: tk.description, task_type: 'improve', status: 'pending' }, r => {
                    if (r.success) { toast(r.message); $btn.prop('disabled', true); }
                }));
                $b.append($btn);
            });
        }
        if (ghosts && ghosts.length) {
            ghosts.forEach(gf => {
                const $btn = $('<button class="btn btn-primary btn-sm" style="margin-top:6px;"><i class="fa-solid fa-ghost"></i> ' + esc(gf) + '</button>');
                $btn.on('click', () => { App.goView('ide'); IDE.loadGhost(gf); });
                $b.append($('<div></div>').append($btn));
            });
        }
        if (patches && patches.length) {
            const $btn = $('<button class="btn btn-success btn-sm" style="margin-top:8px; width:100%;"><i class="fa-solid fa-wand-magic-sparkles"></i> ' + esc(t('ide.patch_review_btn')) + ' (' + patches.length + ')</button>');
            $btn.on('click', () => { App.goView('ide'); IDE.startPatchWizard(patches); });
            $b.append($btn);
        }
        $('#copilot-stream').append($b).scrollTop(999999);
    }
};

const VoiceCopilot = {
    active: false,
    isSpeaking: false,
    recognition: null,
    micStream: null,
    audioCtx: null,
    analyser: null,
    vadRaf: null,
    speechSessionId: 0,
    currentSpokenNorm: '',
    lastFinalAt: 0,
    lastFinalText: '',

    async toggle(forceOn = null) {
        const next = (forceOn !== null) ? !!forceOn : !VoiceCopilot.active;
        if (next === VoiceCopilot.active) return;
        if (next) await VoiceCopilot.start();
        else VoiceCopilot.stop();
    },

    async start() {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) return toast(t('voice.not_supported'), 'error');
        Copilot.open();
        try {
            if (!VoiceCopilot.micStream) {
                VoiceCopilot.micStream = await navigator.mediaDevices.getUserMedia({
                    audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true }
                });
                VoiceCopilot.setupVadMonitor(VoiceCopilot.micStream);
            }
        } catch (e) {
            return toast(t('voice.mic_denied'), 'error');
        }
        VoiceCopilot.active = true;
        VoiceCopilot.updateUI('listening');
        const rec = new SR();
        rec.lang = (window.LANG_CODE === 'en') ? 'en-US' : 'es-ES';
        rec.continuous = true;
        rec.interimResults = true;
        rec.maxAlternatives = 1;
        rec.onspeechstart = () => {
            if (VoiceCopilot.isSpeaking && $('#voice-bargein-chk').is(':checked')) VoiceCopilot.interruptAI(false);
        };
        rec.onresult = (event) => {
            let finalChunk = '', interimChunk = '';
            for (let i = event.resultIndex; i < event.results.length; i++) {
                const tr = (event.results[i][0]?.transcript || '').trim();
                if (!tr) continue;
                if (event.results[i].isFinal) finalChunk += ' ' + tr;
                else interimChunk += ' ' + tr;
            }
            interimChunk = interimChunk.trim(); finalChunk = finalChunk.trim();
            if (interimChunk.length >= 3 && VoiceCopilot.isSpeaking && $('#voice-bargein-chk').is(':checked')) {
                const normI = interimChunk.toLowerCase().replace(/[^\p{L}\p{N}\s]/gu, '').trim();
                if (!(normI.length < 22 && VoiceCopilot.currentSpokenNorm.includes(normI))) VoiceCopilot.interruptAI(false);
            }
            if (finalChunk) {
                const now = Date.now();
                const normF = finalChunk.toLowerCase().replace(/[^\p{L}\p{N}\s]/gu, '').trim();
                if (!normF) return;
                if (VoiceCopilot.isSpeaking && normF.length < 24 && VoiceCopilot.currentSpokenNorm.includes(normF)) return;
                if (normF === VoiceCopilot.lastFinalText && (now - VoiceCopilot.lastFinalAt) < 1500) return;
                VoiceCopilot.lastFinalText = normF; VoiceCopilot.lastFinalAt = now;
                if (VoiceCopilot.isSpeaking) VoiceCopilot.interruptAI(false);
                Copilot.send(finalChunk, { fromVoice: true });
            }
        };
        rec.onerror = (ev) => {
            if (ev.error === 'not-allowed' || ev.error === 'service-not-allowed') { toast(t('voice.mic_denied'), 'error'); VoiceCopilot.stop(); }
        };
        rec.onend = () => {
            if (VoiceCopilot.active) setTimeout(() => { if (VoiceCopilot.active) try { rec.start(); } catch (e) {} }, 160);
        };
        VoiceCopilot.recognition = rec;
        try { rec.start(); } catch (e) {}
    },

    stop() {
        VoiceCopilot.active = false;
        VoiceCopilot.interruptAI(false);
        if (VoiceCopilot.recognition) {
            try { VoiceCopilot.recognition.onend = null; VoiceCopilot.recognition.stop(); } catch (e) {}
            VoiceCopilot.recognition = null;
        }
        if (VoiceCopilot.vadRaf) { cancelAnimationFrame(VoiceCopilot.vadRaf); VoiceCopilot.vadRaf = null; }
        if (VoiceCopilot.micStream) { VoiceCopilot.micStream.getTracks().forEach(tr => tr.stop()); VoiceCopilot.micStream = null; }
        if (VoiceCopilot.audioCtx) { try { VoiceCopilot.audioCtx.close(); } catch (e) {} VoiceCopilot.audioCtx = null; }
        VoiceCopilot.updateUI('idle');
    },

    setupVadMonitor(stream) {
        const AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return;
        const ctx = new AC(), src = ctx.createMediaStreamSource(stream), analyser = ctx.createAnalyser();
        analyser.fftSize = 512; src.connect(analyser);
        VoiceCopilot.audioCtx = ctx; VoiceCopilot.analyser = analyser;
        const data = new Uint8Array(analyser.frequencyBinCount);
        let loudFrames = 0;
        const tick = () => {
            if (!VoiceCopilot.active) return;
            analyser.getByteFrequencyData(data);
            let sum = 0;
            for (let i = 2; i < 40; i++) sum += data[i];
            const avg = sum / 38;
            if (VoiceCopilot.isSpeaking && $('#voice-bargein-chk').is(':checked') && avg > 48) {
                if (++loudFrames >= 8) { loudFrames = 0; VoiceCopilot.interruptAI(false); }
            } else loudFrames = Math.max(0, loudFrames - 1);
            VoiceCopilot.vadRaf = requestAnimationFrame(tick);
        };
        VoiceCopilot.vadRaf = requestAnimationFrame(tick);
    },

    interruptAI(abortHttp = false) {
        VoiceCopilot.speechSessionId++;
        VoiceCopilot.isSpeaking = false;
        VoiceCopilot.currentSpokenNorm = '';
        if (window.speechSynthesis) try { window.speechSynthesis.cancel(); } catch (e) {}
        if (abortHttp) Copilot.abortPending();
        if (VoiceCopilot.active) {
            VoiceCopilot.updateUI('interrupted');
            setTimeout(() => { if (VoiceCopilot.active && !VoiceCopilot.isSpeaking) VoiceCopilot.updateUI('listening'); }, 900);
        } else VoiceCopilot.updateUI('idle');
    },

    speak(rawText) {
        if (!window.speechSynthesis) return;
        const clean = String(rawText || '').replace(/https?:\/\/\S+/g, '').replace(/[<>{}[\]`*_#]/g, ' ').replace(/\s+/g, ' ').trim();
        if (!clean) return;
        window.speechSynthesis.cancel();
        const sid = ++VoiceCopilot.speechSessionId;
        VoiceCopilot.currentSpokenNorm = clean.toLowerCase().replace(/[^\p{L}\p{N}\s]/gu, ' ');
        const chunks = clean.match(/[^.!?;]+[.!?;]?/g) || [clean];
        let idx = 0;
        VoiceCopilot.isSpeaking = true; VoiceCopilot.updateUI('speaking');
        const nextChunk = () => {
            if (sid !== VoiceCopilot.speechSessionId || idx >= chunks.length) {
                if (sid === VoiceCopilot.speechSessionId) { VoiceCopilot.isSpeaking = false; VoiceCopilot.updateUI(VoiceCopilot.active ? 'listening' : 'idle'); }
                return;
            }
            const part = chunks[idx++].trim();
            if (!part) return nextChunk();
            const utt = new SpeechSynthesisUtterance(part);
            utt.lang = (window.LANG_CODE === 'en') ? 'en-US' : 'es-ES';
            utt.rate = 1.05; utt.onend = nextChunk; utt.onerror = nextChunk;
            window.speechSynthesis.speak(utt);
        };
        nextChunk();
    },

    updateUI(state) {
        const isOn = VoiceCopilot.active;
        $('#topbar-voice-btn, #copilot-voice-toggle, #copilot-mic-btn').toggleClass('voice-active-btn', isOn);
        $('#voice-status-bar').toggle(isOn || VoiceCopilot.isSpeaking);
        $('#copilot-voice-stop-tts').toggle(VoiceCopilot.isSpeaking);
        $('#voice-status-bar').removeClass('speaking interrupted');
        if (state === 'speaking') {
            $('#voice-status-bar').addClass('speaking');
            $('#voice-status-text').html('<i class="fa-solid fa-volume-high"></i> ' + esc(t('voice.status_speaking')));
        } else if (state === 'interrupted') {
            $('#voice-status-bar').addClass('interrupted');
            $('#voice-status-text').html('<i class="fa-solid fa-bolt"></i> ' + esc(t('voice.status_interrupted')));
        } else if (isOn) {
            $('#voice-status-text').html('<i class="fa-solid fa-microphone-lines"></i> ' + esc(t('voice.status_listening')));
        } else {
            $('#voice-status-text').html(esc(t('voice.status_idle')));
        }
    }
};

const GuidedTour = {
    idx: 0,
    steps: [
        { selector: '.nav-btn[data-view="dashboard"]', view: 'dashboard', titleKey: 'tour.step_dash_t', descKey: 'tour.step_dash_d', voiceOffer: true },
        { selector: '.nav-btn[data-view="projects"]',  view: 'projects',  titleKey: 'tour.step_proj_t', descKey: 'tour.step_proj_d' },
        { selector: '.nav-btn[data-view="auditor"]',   view: 'auditor',   titleKey: 'tour.step_audit_t', descKey: 'tour.step_audit_d' },
        { selector: '.nav-btn[data-view="ide"]',       view: 'ide',       titleKey: 'tour.step_ide_t',  descKey: 'tour.step_ide_d' },
        { selector: '.nav-btn[data-view="agents"]',    view: 'agents',    titleKey: 'tour.step_agents_t', descKey: 'tour.step_agents_d' },
        { selector: '.nav-btn[data-view="settings"]',  view: 'settings',  titleKey: 'tour.step_set_t',  descKey: 'tour.step_set_d' },
        { selector: '#topbar-voice-btn',               view: 'dashboard', titleKey: 'tour.step_voice_t', descKey: 'tour.step_voice_d', voiceOffer: true }
    ],
    start() { GuidedTour.idx = 0; document.body.classList.add('tour-active'); $('#tour-backdrop').css('display', 'flex'); GuidedTour.render(); },
    render() {
        $('.tour-highlight').removeClass('tour-highlight');
        const st = GuidedTour.steps[GuidedTour.idx];
        if (!st) return GuidedTour.stop();
        App.goView(st.view);
        $(st.selector).addClass('tour-highlight');
        $('#tour-step-badge').text((GuidedTour.idx + 1) + ' / ' + GuidedTour.steps.length);
        $('#tour-title').text(t(st.titleKey));
        $('#tour-desc').text(t(st.descKey));
        $('#tour-voice-cta').toggle(!!st.voiceOffer);
        $('#tour-prev').prop('disabled', GuidedTour.idx === 0);
        $('#tour-next').text(GuidedTour.idx === GuidedTour.steps.length - 1 ? t('tour.finish') : t('tour.next'));
    },
    next() { if (GuidedTour.idx >= GuidedTour.steps.length - 1) return GuidedTour.stop(); GuidedTour.idx++; GuidedTour.render(); },
    prev() { if (GuidedTour.idx <= 0) return; GuidedTour.idx--; GuidedTour.render(); },
    stop() { $('.tour-highlight').removeClass('tour-highlight'); document.body.classList.remove('tour-active'); $('#tour-backdrop').hide(); },
    async activateVoiceWelcome() {
        GuidedTour.stop();
        await VoiceCopilot.toggle(true);
        const welcome = t('voice.welcome_spoken');
        Copilot.appendBubble('assistant', welcome);
        VoiceCopilot.speak(welcome);
    }
};

$(document).ready(() => App.init());


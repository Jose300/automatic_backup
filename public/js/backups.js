document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    const root = document.getElementById('backups-module-root');
    if (!root || !window.BackupShared) return;

    const {
        csrfToken,
        escapeHtml,
        safeJsonResponse,
        handleAuthOrCsrfError,
        renderDiagnosticHtml,
        initFolderExplorer,
    } = window.BackupShared;

    const routes = {
        statusesUrl: root.dataset.statusesUrl || '',
        storeProject: root.dataset.storeProjectUrl || '',
        testDraft: root.dataset.testDraftUrl || '',
        listDatabases: root.dataset.listDatabasesUrl || '',
        driveFoldersTemplate: root.dataset.driveFoldersTemplate || '',
        driveCreateFolderTemplate: root.dataset.driveCreateFolderTemplate || '',
        schedulerTick: root.dataset.schedulerTickUrl || '',
    };

    const projectModalEl = document.getElementById('modal-project');
    const diagnosticModalEl = document.getElementById('modal-diagnostic');
    const executionModalEl = document.getElementById('modal-execution-log');

    const projectModal = projectModalEl ? new bootstrap.Modal(projectModalEl) : null;
    const diagnosticModal = diagnosticModalEl ? new bootstrap.Modal(diagnosticModalEl) : null;
    const executionModal = executionModalEl ? new bootstrap.Modal(executionModalEl) : null;

    // -------------------------------------------------------------------------
    // Live Dynamic Status Renderers & Background Polling (No Page Reload!)
    // -------------------------------------------------------------------------
    function renderConnectionBadge(status, titleText) {
        if (status === 'testing') {
            return `<span class="badge bg-blue-lt text-blue"><span class="spinner-border spinner-border-sm me-1" style="width: 0.65rem; height: 0.65rem;"></span>Probando...</span>`;
        }
        if (status === 'ok') {
            return `<span class="badge bg-success text-white fw-semibold" title="${escapeHtml(titleText || 'Conexión verificada')}"><i class="ti ti-wifi me-1"></i>En línea</span>`;
        }
        if (status === 'error') {
            return `<span class="badge bg-danger text-white fw-semibold" title="${escapeHtml(titleText || 'Error de conexión')}"><i class="ti ti-wifi-off me-1"></i>Con Error</span>`;
        }
        return `<span class="badge bg-secondary-lt text-secondary">Sin probar</span>`;
    }

    function renderLatestExecution(exec) {
        if (!exec) {
            return `<div class="text-secondary" style="font-size: 0.73rem;">Sin ejecuciones</div>`;
        }
        if (exec.status === 'running') {
            return `<div class="d-flex align-items-center gap-1" style="font-size: 0.73rem;"><span class="badge bg-blue-lt text-blue"><span class="spinner-border spinner-border-sm me-1" style="width: 0.65rem; height: 0.65rem;"></span>En ejecución...</span></div>`;
        }
        const badge = exec.status_badge || { class: 'bg-secondary-lt text-secondary', label: exec.status };
        const driveLink = exec.drive_web_view_link
            ? `<a href="${escapeHtml(exec.drive_web_view_link)}" target="_blank" rel="noopener noreferrer" class="text-primary" title="Abrir respaldo en Google Drive"><i class="ti ti-external-link"></i></a>`
            : '';
        return `
            <div class="d-flex align-items-center gap-1 flex-wrap" style="font-size: 0.73rem;">
                <span class="badge ${escapeHtml(badge.class)}">${escapeHtml(badge.label)}</span>
                <span class="text-secondary">${escapeHtml(exec.created_at_short || '')}</span>
                ${driveLink}
            </div>
        `;
    }

    function applyProjectRowStatus(row, info) {
        if (!row || !info) return;
        const connEl = row.querySelector('.connection-status-container');
        if (connEl) {
            const title = info.last_connection_status === 'ok'
                ? (info.last_connection_checked_human ? `Verificada ${info.last_connection_checked_human}` : 'Verificada')
                : (info.last_connection_message || '');
            connEl.innerHTML = renderConnectionBadge(info.last_connection_status, title);
        }

        const execEl = row.querySelector('.last-execution-container');
        if (execEl && info.latest_execution !== undefined) {
            execEl.innerHTML = renderLatestExecution(info.latest_execution);
        }

        const sw = row.querySelector('.toggle-schedule-switch');
        if (sw && !sw.disabled && typeof info.schedule_enabled === 'boolean') {
            sw.checked = info.schedule_enabled;
        }
        const summaryEl = row.querySelector('.schedule-summary-text');
        if (summaryEl && info.schedule_summary) {
            summaryEl.textContent = info.schedule_summary;
        }
        const nextEl = row.querySelector('.next-run-text');
        if (nextEl && typeof info.schedule_enabled === 'boolean') {
            nextEl.textContent = info.schedule_enabled && info.next_run_short
                ? `Próx: ${info.next_run_short}`
                : 'Bajo demanda';
        }
    }

    function pollProjectStatuses() {
        if (!routes.statusesUrl || document.hidden) return;
        fetch(routes.statusesUrl, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        })
            .then(safeJsonResponse)
            .then(({ ok, data }) => {
                if (!ok || !data.success) return;

                if (data.counts) {
                    const elP = document.getElementById('tab-count-proyectos');
                    const elH = document.getElementById('tab-count-historial');
                    const elS = document.getElementById('tab-count-programacion');
                    if (elP) elP.textContent = String(data.counts.projects ?? 0);
                    if (elH) elH.textContent = String(data.counts.executions ?? 0);
                    if (elS) elS.textContent = String(data.counts.scheduled ?? 0);
                }

                (data.projects || []).forEach((info) => {
                    const row = document.querySelector(`tr[data-project-id="${info.id}"]`);
                    applyProjectRowStatus(row, info);
                });
            })
            .catch(() => {
                // Silent background poll retry on next tick
            });
    }

    if (routes.statusesUrl) {
        setInterval(pollProjectStatuses, 20000);
    }

    const folderExplorer = initFolderExplorer({
        foldersTemplate: routes.driveFoldersTemplate,
        createFolderTemplate: routes.driveCreateFolderTemplate,
        onSelectFolder(id, name) {
            const idInput = document.getElementById('proj-drive-folder-id');
            const nameInput = document.getElementById('proj-drive-folder-name');
            const hint = document.getElementById('proj-drive-folder-label-hint');
            if (idInput) idInput.value = id;
            if (nameInput) nameInput.value = name;
            if (hint) hint.textContent = `Carpeta seleccionada: ${name}`;
        },
    });

    // -------------------------------------------------------------------------
    // Accessible Tabs (no page reload, updates URL query param)
    // -------------------------------------------------------------------------
    const tabButtons = Array.from(document.querySelectorAll('[role="tab"][data-tab-target]'));
    const tabPanels = {
        proyectos: document.getElementById('panel-proyectos'),
        historial: document.getElementById('panel-historial'),
        programacion: document.getElementById('panel-programacion'),
    };

    function activateTab(targetName) {
        tabButtons.forEach((btn) => {
            const selected = btn.dataset.tabTarget === targetName;
            btn.classList.toggle('active', selected);
            btn.setAttribute('aria-selected', selected ? 'true' : 'false');
        });
        Object.entries(tabPanels).forEach(([key, panel]) => {
            if (panel) {
                panel.hidden = key !== targetName;
            }
        });
        const url = new URL(window.location.href);
        url.searchParams.set('tab', targetName);
        window.history.replaceState({}, '', url.toString());
    }

    tabButtons.forEach((btn, idx) => {
        btn.addEventListener('click', () => activateTab(btn.dataset.tabTarget));
        btn.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                e.preventDefault();
                const dir = e.key === 'ArrowRight' ? 1 : -1;
                const next = tabButtons[(idx + dir + tabButtons.length) % tabButtons.length];
                next.focus();
                activateTab(next.dataset.tabTarget);
            }
        });
    });

    // -------------------------------------------------------------------------
    // Project Modal: Form State & Dynamic Fields
    // -------------------------------------------------------------------------
    const projectForm = document.getElementById('project-form');
    const projectTitle = document.getElementById('modal-project-title');
    const projectAlert = document.getElementById('project-alert-error');
    const projectErrorList = document.getElementById('project-error-list');
    const projectInlineDiag = document.getElementById('project-inline-diagnostic');
    const btnSaveProject = document.getElementById('btn-save-project');

    const sshAuthSelect = document.getElementById('proj-ssh-auth-type');
    const sshPassWrap = document.getElementById('ssh-password-wrapper');
    const sshKeyWrap = document.getElementById('ssh-private-key-wrapper');
    const dbEngineSelect = document.getElementById('proj-db-engine');
    const dbPortInput = document.getElementById('proj-db-port');
    const schedEnabledCheckbox = document.getElementById('proj-schedule-enabled');
    const schedFreqSelect = document.getElementById('proj-schedule-frequency');
    const sendEmailCheckbox = document.getElementById('proj-send-email');
    const emailRecipientsWrap = document.getElementById('email-recipients-wrapper');
    const emailRecipientsLabel = document.getElementById('proj-email-recipients-label');

    function syncSshAuthVisibility() {
        const isKey = sshAuthSelect?.value === 'private_key';
        sshPassWrap?.classList.toggle('d-none', isKey);
        sshKeyWrap?.classList.toggle('d-none', !isKey);
    }

    function syncEmailVisibility() {
        const enabled = Boolean(sendEmailCheckbox?.checked);
        if (emailRecipientsWrap) {
            emailRecipientsWrap.style.opacity = enabled ? '1' : '0.55';
        }
        emailRecipientsLabel?.classList.toggle('required', enabled);
    }

    function syncScheduleVisibility() {
        const enabled = Boolean(schedEnabledCheckbox?.checked);
        const freq = schedFreqSelect?.value || 'daily';

        document.querySelectorAll('.schedule-config-col').forEach((col) => {
            col.style.opacity = enabled ? '1' : '0.5';
        });

        document.getElementById('schedule-time-wrapper')?.classList.toggle('d-none', freq === 'custom_cron');
        document.getElementById('schedule-dow-wrapper')?.classList.toggle('d-none', freq !== 'weekly');
        document.getElementById('schedule-dom-wrapper')?.classList.toggle('d-none', freq !== 'monthly');
        document.getElementById('schedule-cron-wrapper')?.classList.toggle('d-none', freq !== 'custom_cron');
    }

    sshAuthSelect?.addEventListener('change', syncSshAuthVisibility);
    sendEmailCheckbox?.addEventListener('change', syncEmailVisibility);
    schedEnabledCheckbox?.addEventListener('change', syncScheduleVisibility);
    schedFreqSelect?.addEventListener('change', syncScheduleVisibility);

    dbEngineSelect?.addEventListener('change', function () {
        if (!dbPortInput) return;
        const current = dbPortInput.value.trim();
        if (this.value === 'postgresql' && (current === '' || current === '3306')) {
            dbPortInput.value = '5432';
        } else if (this.value !== 'postgresql' && (current === '' || current === '5432')) {
            dbPortInput.value = '3306';
        }
    });

    function resetProjectModalForCreate() {
        if (!projectForm) return;
        projectForm.reset();
        projectForm.action = routes.storeProject;
        projectForm.querySelector('input[name="_method"]')?.remove();
        document.getElementById('project-id-input').value = '';
        projectTitle.textContent = 'Nuevo Proyecto de Respaldo';
        projectAlert.classList.add('d-none');
        projectInlineDiag.classList.add('d-none');
        projectInlineDiag.innerHTML = '';

        document.getElementById('proj-ssh-port').value = '22';
        document.getElementById('proj-ssh-timeout').value = '15';
        document.getElementById('proj-db-host').value = '127.0.0.1';
        document.getElementById('proj-db-port').value = '3306';
        document.getElementById('proj-retention-count').value = '7';
        document.getElementById('proj-schedule-time').value = '02:00';
        document.getElementById('proj-drive-folder-name').value = '';
        document.getElementById('proj-drive-folder-label-hint').innerHTML =
            'Acepta ruta (ej: <code>BackupsServidor/inversiones_kombi</code>), URL completa de Drive, ID o el botón «Elegir Carpeta».';

        document.getElementById('ssh-password-edit-hint')?.classList.add('d-none');
        document.getElementById('ssh-key-edit-hint')?.classList.add('d-none');
        document.getElementById('db-password-edit-hint')?.classList.add('d-none');
        document.getElementById('proj-ssh-password-label')?.classList.add('required');
        document.getElementById('proj-ssh-key-label')?.classList.add('required');

        syncSshAuthVisibility();
        syncEmailVisibility();
        syncScheduleVisibility();
        projectModal?.show();
    }

    document.getElementById('btn-open-new-project')?.addEventListener('click', resetProjectModalForCreate);
    document.getElementById('btn-open-new-project-empty')?.addEventListener('click', resetProjectModalForCreate);

    document.getElementById('btn-pick-project-drive-folder')?.addEventListener('click', function () {
        const accountId = document.getElementById('proj-drive-account')?.value;
        if (!accountId) {
            Swal.fire({
                icon: 'warning',
                title: 'Seleccione una cuenta Drive',
                text: 'Primero elija una cuenta de Google Drive conectada para explorar sus carpetas.',
                confirmButtonColor: '#2fb344',
            });
            return;
        }
        folderExplorer?.open(
            accountId,
            'project',
            '<i class="ti ti-folder-search text-primary me-1"></i> Seleccionar Carpeta en Google Drive'
        );
    });

    // Edit Project button
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-edit-project');
        if (!btn || !projectForm) return;

        projectAlert.classList.add('d-none');
        projectInlineDiag.classList.add('d-none');
        projectInlineDiag.innerHTML = '';

        fetch(btn.dataset.editUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(safeJsonResponse)
            .then(({ ok, status, data }) => {
                if (handleAuthOrCsrfError(status)) return;
                if (!ok || !data.project) return;
                const project = data.project;

                projectForm.reset();
                projectForm.action = btn.dataset.updateUrl;
                let methodInput = projectForm.querySelector('input[name="_method"]');
                if (!methodInput) {
                    methodInput = document.createElement('input');
                    methodInput.type = 'hidden';
                    methodInput.name = '_method';
                    projectForm.appendChild(methodInput);
                }
                methodInput.value = 'PUT';

                projectTitle.textContent = `Editar Proyecto: ${project.name}`;
                document.getElementById('project-id-input').value = project.id;
                document.getElementById('proj-name').value = project.name || '';
                document.getElementById('proj-description').value = project.description || '';
                document.getElementById('proj-db-engine').value = project.db_engine || 'mariadb';
                document.getElementById('proj-is-active').value = project.is_active ? '1' : '0';

                document.getElementById('proj-ssh-host').value = project.ssh_host || '';
                document.getElementById('proj-ssh-port').value = project.ssh_port || 22;
                document.getElementById('proj-ssh-username').value = project.ssh_username || '';
                document.getElementById('proj-ssh-auth-type').value = project.ssh_auth_type || 'password';
                document.getElementById('proj-ssh-timeout').value = project.ssh_timeout || 15;

                document.getElementById('proj-db-host').value = project.db_host || '127.0.0.1';
                document.getElementById('proj-db-port').value = project.db_port || 3306;
                document.getElementById('proj-db-name').value = project.db_name || '';
                document.getElementById('proj-db-username').value = project.db_username || '';
                document.getElementById('proj-compress-gzip').checked = Boolean(project.compress_gzip);

                document.getElementById('proj-drive-account').value = project.drive_account_id || '';
                document.getElementById('proj-drive-folder-id').value = project.drive_folder_id || '';
                document.getElementById('proj-drive-folder-name').value = project.drive_folder_name || '';
                document.getElementById('proj-drive-folder-label-hint').textContent = project.drive_folder_name
                    ? `Carpeta seleccionada: ${project.drive_folder_name}`
                    : 'Si se deja vacío, se usará la carpeta por defecto de la cuenta de Drive.';

                document.getElementById('proj-retention-count').value = project.retention_count ?? 7;
                document.getElementById('proj-send-email').checked = Boolean(project.send_email);
                document.getElementById('proj-email-recipients').value = project.email_recipients || '';
                document.getElementById('proj-keep-local').checked = Boolean(project.keep_local_copy);

                document.getElementById('proj-schedule-enabled').checked = Boolean(project.schedule_enabled);
                document.getElementById('proj-schedule-frequency').value = project.schedule_frequency || 'daily';
                document.getElementById('proj-schedule-time').value = project.schedule_time || '02:00';
                if (project.schedule_day_of_week !== null) {
                    document.getElementById('proj-schedule-dow').value = String(project.schedule_day_of_week);
                }
                if (project.schedule_day_of_month !== null) {
                    document.getElementById('proj-schedule-dom').value = String(project.schedule_day_of_month);
                }
                document.getElementById('proj-schedule-cron').value = project.schedule_cron || '';
                document.getElementById('proj-timezone').value = project.timezone || 'America/Caracas';

                document.getElementById('ssh-password-edit-hint')?.classList.toggle('d-none', !project.has_ssh_password);
                document.getElementById('ssh-key-edit-hint')?.classList.toggle('d-none', !project.has_ssh_private_key);
                document.getElementById('db-password-edit-hint')?.classList.toggle('d-none', !project.has_db_password);
                document.getElementById('proj-ssh-password-label')?.classList.remove('required');
                document.getElementById('proj-ssh-key-label')?.classList.remove('required');

                syncSshAuthVisibility();
                syncScheduleVisibility();
                projectModal?.show();
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo cargar la configuración del proyecto.', confirmButtonColor: '#2fb344' });
            });
    });

    // Save Project form (AJAX)
    projectForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const originalBtnHtml = btnSaveProject.innerHTML;
        btnSaveProject.disabled = true;
        btnSaveProject.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando...';
        projectAlert.classList.add('d-none');
        projectErrorList.innerHTML = '';

        const formData = new FormData(projectForm);
        ['compress_gzip', 'send_email', 'keep_local_copy', 'schedule_enabled'].forEach((name) => {
            if (!formData.has(name)) formData.set(name, '0');
        });

        fetch(projectForm.action, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then(safeJsonResponse)
            .then(({ ok, status, data }) => {
                if (handleAuthOrCsrfError(status)) return;

                if (ok && data.success) {
                    projectModal?.hide();
                    Swal.fire({
                        icon: 'success',
                        title: '¡Guardado!',
                        text: data.message,
                        timer: 1800,
                        showConfirmButton: false,
                    }).then(() => window.location.reload());
                    return;
                }

                if (data.errors) {
                    projectAlert.classList.remove('d-none');
                    Object.values(data.errors).forEach((errs) => {
                        const li = document.createElement('li');
                        li.textContent = errs[0];
                        projectErrorList.appendChild(li);
                    });
                    projectAlert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: `Error (${status})`,
                        text: data.message || 'No se pudo guardar el proyecto.',
                        confirmButtonColor: '#2fb344',
                    });
                }
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: 'Error de red', text: 'No se pudo comunicar con el servidor.', confirmButtonColor: '#2fb344' });
            })
            .finally(() => {
                btnSaveProject.disabled = false;
                btnSaveProject.innerHTML = originalBtnHtml;
            });
    });

    // -------------------------------------------------------------------------
    // Test Draft Connection inside Project Modal (SSH + DB + optional Drive)
    // -------------------------------------------------------------------------
    document.getElementById('btn-test-draft-connection')?.addEventListener('click', function () {
        if (!projectForm) return;
        const btn = this;
        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Probando conexión...';

        projectInlineDiag.classList.remove('d-none');
        projectInlineDiag.innerHTML = `
            <div class="alert alert-info d-flex align-items-center gap-2 mb-0">
                <span class="spinner-border spinner-border-sm"></span>
                <div>Conectando por SSH y verificando acceso a la base de datos remota...</div>
            </div>
        `;
        projectInlineDiag.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

        const formData = new FormData(projectForm);
        formData.delete('_method');

        fetch(routes.testDraft, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then(safeJsonResponse)
            .then(({ status, data }) => {
                if (handleAuthOrCsrfError(status)) return;
                if (data.errors) {
                    const msgs = Object.values(data.errors).map((err) => err[0]).join(' ');
                    projectInlineDiag.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(msgs)}</div>`;
                    return;
                }
                projectInlineDiag.innerHTML = renderDiagnosticHtml(data);
            })
            .catch(() => {
                projectInlineDiag.innerHTML = `<div class="alert alert-danger mb-0">No se pudo ejecutar la comprobación de conexión.</div>`;
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            });
    });

    // -------------------------------------------------------------------------
    // List Remote Databases inside Project Modal via SSH
    // -------------------------------------------------------------------------
    document.getElementById('btn-list-remote-dbs')?.addEventListener('click', function () {
        if (!projectForm) return;
        const btn = this;
        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

        const formData = new FormData(projectForm);
        formData.delete('_method');

        fetch(routes.listDatabases, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then(safeJsonResponse)
            .then(({ status, data }) => {
                if (handleAuthOrCsrfError(status)) return;
                if (!data.success) {
                    Swal.fire({
                        icon: 'error',
                        title: 'No se pudieron listar las BDs',
                        html: `<div class="text-start small"><p class="mb-2">${escapeHtml(data.message || 'Error de conexión')}</p>${data.details ? `<pre class="diagnostic-trace mb-0">${escapeHtml(data.details)}</pre>` : ''}</div>`,
                        confirmButtonColor: '#2fb344',
                    });
                    return;
                }

                const datalist = document.getElementById('remote-db-datalist');
                if (datalist) {
                    datalist.innerHTML = '';
                    (data.databases || []).forEach((db) => {
                        const opt = document.createElement('option');
                        opt.value = db;
                        datalist.appendChild(opt);
                    });
                }

                if ((data.databases || []).length === 0) {
                    Swal.fire({
                        icon: 'info',
                        title: 'Sin bases de datos visibles',
                        text: 'La conexión fue exitosa pero el usuario de BD no tiene acceso a bases de datos de usuario.',
                        confirmButtonColor: '#2fb344',
                    });
                    return;
                }

                const options = {};
                data.databases.forEach((db) => { options[db] = db; });
                options['*'] = '* (Todas las bases de datos)';

                Swal.fire({
                    title: 'Bases de Datos Detectadas',
                    text: 'Seleccione la base de datos que desea respaldar:',
                    input: 'select',
                    inputOptions: options,
                    inputValue: document.getElementById('proj-db-name')?.value || data.databases[0],
                    showCancelButton: true,
                    confirmButtonText: 'Seleccionar',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#2fb344',
                    cancelButtonColor: '#d63939',
                    reverseButtons: true,
                }).then((res) => {
                    if (res.isConfirmed && res.value) {
                        document.getElementById('proj-db-name').value = res.value;
                    }
                });
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: 'Error', text: 'Complete primero los datos SSH y credenciales de BD.', confirmButtonColor: '#2fb344' });
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            });
    });

    // -------------------------------------------------------------------------
    // Test Saved Project Connection, Run Manual Backup, Execution Logs, Delete
    // -------------------------------------------------------------------------
    document.addEventListener('click', function (e) {
        const testBtn = e.target.closest('.btn-test-project');
        if (testBtn) {
            const row = testBtn.closest('tr');
            const connEl = row?.querySelector('.connection-status-container');
            if (connEl) {
                connEl.innerHTML = renderConnectionBadge('testing');
            }

            const diagTitle = document.getElementById('modal-diagnostic-title');
            const diagBody = document.getElementById('modal-diagnostic-body');
            diagTitle.textContent = `Diagnóstico de Conexión — ${testBtn.dataset.name}`;
            diagBody.innerHTML = `
                <div class="text-center py-4">
                    <div class="spinner-border text-primary mb-3" role="status"></div>
                    <div class="fw-bold">Comprobando conectividad remota...</div>
                    <div class="text-secondary small">Verificando red, autenticación SSH, BD remota y Google Drive.</div>
                </div>
            `;
            diagnosticModal?.show();

            fetch(testBtn.dataset.url, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            })
                .then(safeJsonResponse)
                .then(({ status, data }) => {
                    if (handleAuthOrCsrfError(status)) return;
                    diagBody.innerHTML = renderDiagnosticHtml(data);
                    if (connEl) {
                        connEl.innerHTML = renderConnectionBadge(
                            data.success ? 'ok' : 'error',
                            data.success ? 'Verificada hace un momento' : (data.summary || 'Error de conexión')
                        );
                    }
                })
                .catch(() => {
                    diagBody.innerHTML = `<div class="alert alert-danger">Error de comunicación al ejecutar el diagnóstico.</div>`;
                    if (connEl) {
                        connEl.innerHTML = renderConnectionBadge('error', 'Error de comunicación');
                    }
                });
            return;
        }

        const runBtn = e.target.closest('.btn-run-project');
        if (runBtn) {
            const row = runBtn.closest('tr');
            const execEl = row?.querySelector('.last-execution-container');
            const url = runBtn.dataset.url;
            const name = runBtn.dataset.name;

            Swal.fire({
                title: '¿Ejecutar respaldo manual ahora?',
                html: `Se conectará vía SSH a <strong>${escapeHtml(name)}</strong>, generará el respaldo de la base de datos y lo entregará según los destinos configurados (Google Drive y/o Correo).`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, ejecutar respaldo',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#2fb344',
                cancelButtonColor: '#d63939',
                reverseButtons: true,
            }).then((result) => {
                if (!result.isConfirmed) return;

                if (execEl) {
                    execEl.innerHTML = renderLatestExecution({ status: 'running' });
                }

                Swal.fire({
                    title: 'Ejecutando respaldo...',
                    html: 'Realizando volcado remoto vía SSH y procesando entrega.<br><small class="text-secondary">Por favor, no cierre esta ventana.</small>',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: () => Swal.showLoading(),
                });

                fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                })
                    .then(safeJsonResponse)
                    .then(({ ok, status, data }) => {
                        if (handleAuthOrCsrfError(status)) return;
                        const exec = data.execution || {};
                        if (execEl && exec.status) {
                            execEl.innerHTML = renderLatestExecution(exec);
                        }
                        pollProjectStatuses();

                        if (ok && data.success) {
                            const driveBtn = exec.drive_web_view_link
                                ? `<div class="mt-2"><a href="${escapeHtml(exec.drive_web_view_link)}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-success"><i class="ti ti-brand-google-drive me-1"></i>Ver archivo en Google Drive</a></div>`
                                : '';
                            const emailNote = exec.email_sent
                                ? `<div class="small text-primary mt-1"><i class="ti ti-mail-check me-1"></i>Enviado por correo a: ${escapeHtml(exec.email_recipients)}</div>`
                                : (exec.email_error ? `<div class="small text-warning mt-1"><i class="ti ti-mail-x me-1"></i>Aviso correo: ${escapeHtml(exec.email_error)}</div>` : '');
                            Swal.fire({
                                icon: 'success',
                                title: '¡Respaldo Completado!',
                                html: `
                                    <p class="mb-1">${escapeHtml(data.message)}</p>
                                    <div class="small text-secondary">Duración: ${escapeHtml(exec.duration_seconds ?? 0)} segundo(s)</div>
                                    ${emailNote}
                                    ${driveBtn}
                                `,
                                confirmButtonText: 'Aceptar',
                                confirmButtonColor: '#2fb344',
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error en el Respaldo',
                                html: `
                                    <div class="text-start small">
                                        <p class="text-danger fw-bold mb-2">${escapeHtml(data.message || 'El respaldo falló.')}</p>
                                        ${exec.output_log ? `<pre class="diagnostic-trace mb-0">${escapeHtml(exec.output_log)}</pre>` : ''}
                                    </div>
                                `,
                                width: '44rem',
                                confirmButtonText: 'Cerrar',
                                confirmButtonColor: '#2fb344',
                            });
                        }
                    })
                    .catch(() => {
                        pollProjectStatuses();
                        Swal.fire({
                            icon: 'error',
                            title: 'Error de conexión',
                            text: 'La solicitud excedió el tiempo de espera o falló la comunicación con el servidor.',
                            confirmButtonColor: '#2fb344',
                        });
                    });
            });
            return;
        }

        const viewExecBtn = e.target.closest('.btn-view-execution');
        if (viewExecBtn) {
            const body = document.getElementById('modal-execution-log-body');
            const title = document.getElementById('modal-execution-log-title');
            body.innerHTML = `<div class="text-center py-4"><span class="spinner-border text-primary"></span></div>`;
            executionModal?.show();

            fetch(viewExecBtn.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                .then(safeJsonResponse)
                .then(({ status, data: ex }) => {
                    if (handleAuthOrCsrfError(status)) return;
                    title.textContent = `Ejecución #${ex.id} — ${ex.project_name}`;
                    body.innerHTML = `
                        <div class="row g-2 mb-3 small">
                            <div class="col-md-4"><strong>Estado:</strong> <span class="badge ${escapeHtml(ex.status_badge?.class)}">${escapeHtml(ex.status_badge?.label)}</span></div>
                            <div class="col-md-4"><strong>Origen:</strong> ${ex.trigger_type === 'scheduled' ? 'Automático' : 'Manual'} (${escapeHtml(ex.triggered_by)})</div>
                            <div class="col-md-4"><strong>Duración:</strong> ${escapeHtml(ex.duration_seconds ?? 0)} seg.</div>
                            <div class="col-md-6"><strong>Archivo:</strong> <span class="font-monospace">${escapeHtml(ex.file_name || '—')}</span> (${escapeHtml(ex.formatted_size)})</div>
                            <div class="col-md-6"><strong>Inicio / Fin:</strong> ${escapeHtml(ex.started_at || '—')} → ${escapeHtml(ex.finished_at || '—')}</div>
                        </div>
                        ${ex.drive_web_view_link ? `
                            <div class="mb-3 d-flex flex-wrap gap-2">
                                <a href="${escapeHtml(ex.drive_web_view_link)}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-success fw-bold">
                                    <i class="ti ti-brand-google-drive me-1"></i> Abrir Respaldo en Google Drive
                                </a>
                                ${ex.has_local_copy ? `<a href="${escapeHtml(ex.download_url)}" class="btn btn-sm btn-outline-primary"><i class="ti ti-download me-1"></i> Descargar Copia Local</a>` : ''}
                            </div>
                        ` : ''}
                        ${ex.email_sent ? `
                            <div class="alert alert-info py-2 px-3 small mb-3">
                                <i class="ti ti-mail-check me-1"></i><strong>Correo enviado a:</strong> ${escapeHtml(ex.email_recipients || '')}
                            </div>
                        ` : (ex.email_error ? `
                            <div class="alert alert-warning py-2 px-3 small mb-3">
                                <i class="ti ti-mail-x me-1"></i><strong>Error en envío de correo:</strong> ${escapeHtml(ex.email_error)}
                            </div>
                        ` : '')}
                        ${ex.error_message ? `
                            <div class="alert alert-danger small mb-3">
                                <strong><i class="ti ti-alert-triangle me-1"></i>Error:</strong> ${escapeHtml(ex.error_message)}
                            </div>
                        ` : ''}
                        <div class="fw-bold small mb-1">Registro paso a paso:</div>
                        <div class="diagnostic-trace">${escapeHtml(ex.output_log || 'Sin registros disponibles.')}</div>
                    `;
                })
                .catch(() => {
                    body.innerHTML = `<div class="alert alert-danger">No se pudo cargar el log de ejecución.</div>`;
                });
            return;
        }

        const delBtn = e.target.closest('.btn-delete-item');
        if (delBtn) {
            const url = delBtn.dataset.url;
            const name = delBtn.dataset.name;
            const entity = delBtn.dataset.entity || 'este registro';

            Swal.fire({
                title: '¿Está seguro?',
                text: `Desea eliminar ${entity} "${name}". Esta acción no se puede deshacer.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#2fb344',
                cancelButtonColor: '#d63939',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
            }).then((result) => {
                if (!result.isConfirmed) return;

                fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                })
                    .then(safeJsonResponse)
                    .then(({ status, data }) => {
                        if (handleAuthOrCsrfError(status)) return;
                        Swal.fire({
                            icon: 'success',
                            title: '¡Eliminado!',
                            text: data.message || 'Registro eliminado correctamente.',
                            timer: 1600,
                            showConfirmButton: false,
                        }).then(() => window.location.reload());
                    })
                    .catch(() => {
                        Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo eliminar el registro.', confirmButtonColor: '#2fb344' });
                    });
            });
        }
    });

    // Toggle Schedule Switch
    document.addEventListener('change', function (e) {
        const sw = e.target.closest('.toggle-schedule-switch');
        if (!sw) return;
        const row = sw.closest('tr');
        sw.disabled = true;

        fetch(sw.dataset.url, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then(safeJsonResponse)
            .then(({ status, data }) => {
                if (handleAuthOrCsrfError(status)) return;
                if (data.success) {
                    const summaryEl = row?.querySelector('.schedule-summary-text');
                    const nextEl = row?.querySelector('.next-run-text');
                    if (summaryEl) summaryEl.textContent = data.schedule_summary;
                    if (nextEl) {
                        nextEl.textContent = data.schedule_enabled && data.next_run_at
                            ? `Próx: ${data.next_run_at}`
                            : 'Ejecución bajo demanda';
                    }
                    Swal.fire({
                        icon: 'success',
                        title: data.schedule_enabled ? 'Programación Activada' : 'Programación Pausada',
                        text: data.message,
                        timer: 1800,
                        showConfirmButton: false,
                    });
                } else {
                    sw.checked = !sw.checked;
                }
            })
            .catch(() => {
                sw.checked = !sw.checked;
            })
            .finally(() => {
                sw.disabled = false;
            });
    });

    // Toggle visibility of SSH/DB connection credentials in project table rows
    document.addEventListener('click', function (e) {
        const toggleBtn = e.target.closest('.btn-toggle-ssh-details');
        if (!toggleBtn) return;

        const cell = toggleBtn.closest('.ssh-connection-cell');
        if (!cell) return;

        const maskedEl = cell.querySelector('.ssh-details-masked');
        const revealedEl = cell.querySelector('.ssh-details-revealed');
        const icon = toggleBtn.querySelector('i');
        if (!maskedEl || !revealedEl) return;

        const willReveal = revealedEl.classList.contains('d-none');
        revealedEl.classList.toggle('d-none', !willReveal);
        maskedEl.classList.toggle('d-none', willReveal);

        toggleBtn.setAttribute('aria-expanded', willReveal ? 'true' : 'false');
        toggleBtn.setAttribute('title', willReveal ? 'Ocultar datos de acceso' : 'Mostrar datos de acceso');
        if (icon) {
            icon.className = willReveal ? 'ti ti-eye-off' : 'ti ti-eye';
        }
    });

    // Run Scheduler Tick Now
    document.getElementById('btn-run-scheduler-tick')?.addEventListener('click', function () {
        const btn = this;
        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Evaluando...';

        fetch(routes.schedulerTick, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then(safeJsonResponse)
            .then(({ status, data }) => {
                if (handleAuthOrCsrfError(status)) return;
                Swal.fire({
                    icon: data.success ? 'success' : 'warning',
                    title: data.success ? 'Planificador Evaluado' : 'Evaluación con Errores',
                    html: `<p class="mb-2">${escapeHtml(data.message)}</p>${data.output ? `<pre class="diagnostic-trace text-start mb-0">${escapeHtml(data.output)}</pre>` : ''}`,
                    confirmButtonColor: '#2fb344',
                }).then(() => window.location.reload());
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo ejecutar la evaluación del planificador.', confirmButtonColor: '#2fb344' });
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = original;
            });
    });
});

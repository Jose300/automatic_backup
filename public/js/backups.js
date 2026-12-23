document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const routes = window.BACKUP_ROUTES || {};

    const projectModalEl = document.getElementById('modal-project');
    const driveModalEl = document.getElementById('modal-drive');
    const diagnosticModalEl = document.getElementById('modal-diagnostic');
    const foldersModalEl = document.getElementById('modal-drive-folders');
    const executionModalEl = document.getElementById('modal-execution-log');

    const projectModal = projectModalEl ? new bootstrap.Modal(projectModalEl) : null;
    const driveModal = driveModalEl ? new bootstrap.Modal(driveModalEl) : null;
    const diagnosticModal = diagnosticModalEl ? new bootstrap.Modal(diagnosticModalEl) : null;
    const foldersModal = foldersModalEl ? new bootstrap.Modal(foldersModalEl) : null;
    const executionModal = executionModalEl ? new bootstrap.Modal(executionModalEl) : null;

    // Listen for OAuth completion from the new Google authorization tab
    window.addEventListener('message', function (event) {
        if (event?.data?.type !== 'drive-oauth-complete') return;
        Swal.fire({
            icon: event.data.success ? 'success' : 'error',
            title: event.data.success ? '¡Google Drive Conectado!' : 'Error de Autorización',
            text: event.data.message || '',
            confirmButtonColor: '#2fb344',
        }).then(() => window.location.reload());
    });

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------
    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    async function safeJsonResponse(response) {
        const text = await response.text();
        let data = {};
        try {
            data = text ? JSON.parse(text) : {};
        } catch {
            data = { message: text ? 'Respuesta inesperada del servidor.' : '' };
        }
        return { ok: response.ok, status: response.status, data };
    }

    function handleAuthOrCsrfError(status) {
        if (status === 401 || status === 419) {
            Swal.fire({
                icon: 'warning',
                title: 'Sesión expirada',
                text: 'Tu sesión o token de seguridad caducó por inactividad. Recarga la página para continuar.',
                confirmButtonText: 'Recargar página',
                confirmButtonColor: '#2fb344',
            }).then(() => window.location.reload());
            return true;
        }
        return false;
    }

    function renderDiagnosticHtml(result) {
        const isOk = Boolean(result.success);
        const bannerClass = isOk ? 'alert-success' : 'alert-danger';
        const bannerIcon = isOk ? 'ti-circle-check' : 'ti-alert-octagon';

        let html = `
            <div class="alert ${bannerClass} mb-3">
                <div class="d-flex align-items-start gap-2">
                    <i class="ti ${bannerIcon} fs-2 mt-1"></i>
                    <div>
                        <div class="fw-bold">${isOk ? 'Conexión Exitosa' : 'Se detectaron errores de conexión'}</div>
                        <div class="small">${escapeHtml(result.summary || '')}</div>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-column gap-2">
        `;

        const steps = Array.isArray(result.steps) ? result.steps : [];
        for (const step of steps) {
            const stepOk = step.status === 'ok';
            html += `
                <div class="diagnostic-step ${stepOk ? 'step-ok' : 'step-error'}">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <div class="fw-bold small">
                            <i class="ti ${stepOk ? 'ti-circle-check text-success' : 'ti-circle-x text-danger'} me-1"></i>
                            Paso ${escapeHtml(step.step)}: ${escapeHtml(step.title)}
                        </div>
                        <span class="badge ${stepOk ? 'bg-green-lt text-green' : 'bg-red-lt text-red'}">
                            ${stepOk ? 'OK' : 'ERROR'}
                        </span>
                    </div>
                    <div class="small mt-1 ${stepOk ? 'text-dark' : 'text-danger fw-medium'}">
                        ${escapeHtml(step.message)}
                    </div>
                    ${step.details ? `<div class="diagnostic-trace mt-2">${escapeHtml(step.details)}</div>` : ''}
                    ${step.suggestion ? `
                        <div class="alert alert-warning py-2 px-3 mt-2 mb-0 small">
                            <i class="ti ti-bulb me-1"></i><strong>Cómo solucionarlo:</strong> ${escapeHtml(step.suggestion)}
                        </div>
                    ` : ''}
                </div>
            `;
        }

        html += '</div>';
        return html;
    }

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
    // Secret visibility toggle buttons
    // -------------------------------------------------------------------------
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.toggle-secret-btn');
        if (!btn) return;
        const input = btn.closest('.input-group')?.querySelector('input');
        const icon = btn.querySelector('i');
        if (!input || !icon) return;

        const showing = input.type === 'password';
        input.type = showing ? 'text' : 'password';
        btn.setAttribute('aria-pressed', showing ? 'true' : 'false');
        icon.classList.toggle('ti-eye', !showing);
        icon.classList.toggle('ti-eye-off', showing);
    });

    // -------------------------------------------------------------------------
    // Copy to clipboard buttons
    // -------------------------------------------------------------------------
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-copy-target');
        if (!btn) return;
        const target = document.querySelector(btn.dataset.copyTarget);
        if (!target) return;

        const text = target.textContent.trim();
        navigator.clipboard?.writeText(text).then(() => {
            Swal.fire({
                icon: 'success',
                title: 'Copiado al portapapeles',
                timer: 1400,
                showConfirmButton: false,
            });
        }).catch(() => {
            Swal.fire({
                icon: 'info',
                title: 'Copie manualmente',
                text: text,
                confirmButtonColor: '#2fb344',
            });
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

    function syncSshAuthVisibility() {
        const isKey = sshAuthSelect?.value === 'private_key';
        sshPassWrap?.classList.toggle('d-none', isKey);
        sshKeyWrap?.classList.toggle('d-none', !isKey);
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
        document.getElementById('proj-drive-folder-label-hint').textContent =
            'Si se deja vacío, se usará la carpeta por defecto de la cuenta de Drive.';

        document.getElementById('ssh-password-edit-hint')?.classList.add('d-none');
        document.getElementById('ssh-key-edit-hint')?.classList.add('d-none');
        document.getElementById('db-password-edit-hint')?.classList.add('d-none');
        document.getElementById('proj-ssh-password-label')?.classList.add('required');
        document.getElementById('proj-ssh-key-label')?.classList.add('required');

        syncSshAuthVisibility();
        syncScheduleVisibility();
        projectModal?.show();
    }

    document.getElementById('btn-open-new-project')?.addEventListener('click', resetProjectModalForCreate);
    document.getElementById('btn-open-new-project-empty')?.addEventListener('click', resetProjectModalForCreate);

    // Edit Project button
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-edit-project');
        if (!btn || !projectForm) return;

        const editUrl = btn.dataset.editUrl;
        const updateUrl = btn.dataset.updateUrl;

        projectAlert.classList.add('d-none');
        projectInlineDiag.classList.add('d-none');
        projectInlineDiag.innerHTML = '';

        fetch(editUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then((r) => r.json())
            .then(({ project }) => {
                projectForm.reset();
                projectForm.action = updateUrl;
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
        // Ensure unchecked checkboxes submit explicit 0
        ['compress_gzip', 'keep_local_copy', 'schedule_enabled'].forEach((name) => {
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
            .then(async (r) => ({ ok: r.ok, data: await r.json() }))
            .then(({ ok, data }) => {
                if (data.errors) {
                    const msgs = Object.values(data.errors).map((e) => e[0]).join(' ');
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
            .then((r) => r.json())
            .then((data) => {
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
    // Test Saved Project Connection (from table row)
    // -------------------------------------------------------------------------
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-test-project, .btn-test-drive');
        if (!btn) return;

        const url = btn.dataset.url;
        const name = btn.dataset.name;
        const diagTitle = document.getElementById('modal-diagnostic-title');
        const diagBody = document.getElementById('modal-diagnostic-body');

        diagTitle.textContent = `Diagnóstico de Conexión — ${name}`;
        diagBody.innerHTML = `
            <div class="text-center py-4">
                <div class="spinner-border text-primary mb-3" role="status"></div>
                <div class="fw-bold">Comprobando conectividad remota...</div>
                <div class="text-secondary small">Verificando red, autenticación y permisos paso a paso.</div>
            </div>
        `;
        diagnosticModal?.show();

        fetch(url, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then((r) => r.json())
            .then((data) => {
                diagBody.innerHTML = renderDiagnosticHtml(data);
            })
            .catch(() => {
                diagBody.innerHTML = `<div class="alert alert-danger">Error de comunicación al ejecutar el diagnóstico.</div>`;
            });
    });

    // -------------------------------------------------------------------------
    // Manual Backup Execution (from table row)
    // -------------------------------------------------------------------------
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-run-project');
        if (!btn) return;

        const url = btn.dataset.url;
        const name = btn.dataset.name;

        Swal.fire({
            title: '¿Ejecutar respaldo manual ahora?',
            html: `Se conectará vía SSH a <strong>${escapeHtml(name)}</strong>, generará el respaldo de la base de datos y lo subirá a Google Drive.`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Sí, ejecutar respaldo',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#2fb344',
            cancelButtonColor: '#d63939',
            reverseButtons: true,
        }).then((result) => {
            if (!result.isConfirmed) return;

            Swal.fire({
                title: 'Ejecutando respaldo...',
                html: 'Realizando volcado remoto vía SSH y subiendo a Google Drive.<br><small class="text-secondary">Por favor, no cierre esta ventana.</small>',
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
                .then(async (r) => ({ ok: r.ok, data: await r.json() }))
                .then(({ ok, data }) => {
                    const exec = data.execution || {};
                    if (ok && data.success) {
                        const driveBtn = exec.drive_web_view_link
                            ? `<div class="mt-2"><a href="${escapeHtml(exec.drive_web_view_link)}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-success"><i class="ti ti-brand-google-drive me-1"></i>Ver archivo en Google Drive</a></div>`
                            : '';
                        Swal.fire({
                            icon: 'success',
                            title: '¡Respaldo Completado!',
                            html: `
                                <p class="mb-1">${escapeHtml(data.message)}</p>
                                <div class="small text-secondary">Duración: ${escapeHtml(exec.duration_seconds ?? 0)} segundo(s)</div>
                                ${driveBtn}
                            `,
                            confirmButtonText: 'Aceptar',
                            confirmButtonColor: '#2fb344',
                        }).then(() => window.location.reload());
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
                        }).then(() => window.location.reload());
                    }
                })
                .catch(() => {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error de conexión',
                        text: 'La solicitud excedió el tiempo de espera o falló la comunicación con el servidor.',
                        confirmButtonColor: '#2fb344',
                    });
                });
        });
    });

    // -------------------------------------------------------------------------
    // Toggle Schedule Switch (quick enable/disable)
    // -------------------------------------------------------------------------
    document.addEventListener('change', function (e) {
        const sw = e.target.closest('.toggle-schedule-switch');
        if (!sw) return;
        const url = sw.dataset.url;
        const row = sw.closest('tr');

        sw.disabled = true;
        fetch(url, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then((r) => r.json())
            .then((data) => {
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

    // -------------------------------------------------------------------------
    // Drive Account Modal (Create & Edit)
    // -------------------------------------------------------------------------
    const driveForm = document.getElementById('drive-form');
    const driveTitle = document.getElementById('modal-drive-title');
    const driveAlert = document.getElementById('drive-alert-error');
    const driveErrorList = document.getElementById('drive-error-list');
    const btnSaveDrive = document.getElementById('btn-save-drive');

    function resetDriveModalForCreate() {
        if (!driveForm) return;
        driveForm.reset();
        driveForm.action = routes.storeDrive;
        driveForm.querySelector('input[name="_method"]')?.remove();
        driveTitle.textContent = 'Agregar Cuenta de Google Drive';
        driveAlert.classList.add('d-none');

        document.getElementById('drive-client-id-label')?.classList.add('required');
        document.getElementById('drive-client-secret-label')?.classList.add('required');
        document.getElementById('drive-client-id-hint')?.classList.add('d-none');
        document.getElementById('drive-client-secret-hint')?.classList.add('d-none');

        driveModal?.show();
    }

    document.getElementById('btn-open-new-drive')?.addEventListener('click', resetDriveModalForCreate);
    document.getElementById('btn-open-new-drive-tab')?.addEventListener('click', resetDriveModalForCreate);
    document.getElementById('btn-open-new-drive-empty')?.addEventListener('click', resetDriveModalForCreate);

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-edit-drive');
        if (!btn || !driveForm) return;

        driveAlert.classList.add('d-none');
        fetch(btn.dataset.editUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then((r) => r.json())
            .then(({ account }) => {
                driveForm.reset();
                driveForm.action = btn.dataset.updateUrl;
                let methodInput = driveForm.querySelector('input[name="_method"]');
                if (!methodInput) {
                    methodInput = document.createElement('input');
                    methodInput.type = 'hidden';
                    methodInput.name = '_method';
                    driveForm.appendChild(methodInput);
                }
                methodInput.value = 'PUT';

                driveTitle.textContent = `Editar Cuenta Drive: ${account.name}`;
                document.getElementById('drive-name').value = account.name || '';
                document.getElementById('drive-default-folder-id').value = account.default_folder_id || '';
                document.getElementById('drive-default-folder-name').value = account.default_folder_name || '';

                document.getElementById('drive-client-id-label')?.classList.remove('required');
                document.getElementById('drive-client-secret-label')?.classList.remove('required');
                document.getElementById('drive-client-id-hint')?.classList.remove('d-none');
                document.getElementById('drive-client-secret-hint')?.classList.remove('d-none');

                driveModal?.show();
            });
    });

    driveForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const originalBtnHtml = btnSaveDrive.innerHTML;
        btnSaveDrive.disabled = true;
        btnSaveDrive.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando...';
        driveAlert.classList.add('d-none');
        driveErrorList.innerHTML = '';

        const formData = new FormData(driveForm);
        fetch(driveForm.action, {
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
                    driveModal?.hide();
                    if (data.connect_url) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Cuenta Guardada',
                            text: '¿Desea conectar y autorizar esta cuenta con Google Drive ahora mismo?',
                            showCancelButton: true,
                            confirmButtonText: 'Sí, conectar con Google',
                            cancelButtonText: 'Más tarde',
                            confirmButtonColor: '#2fb344',
                            cancelButtonColor: '#d63939',
                            reverseButtons: true,
                        }).then((res) => {
                            if (res.isConfirmed) {
                                window.open(data.connect_url, '_blank');
                            }
                            window.location.reload();
                        });
                    } else {
                        Swal.fire({
                            icon: 'success',
                            title: '¡Actualizado!',
                            text: data.message,
                            timer: 1600,
                            showConfirmButton: false,
                        }).then(() => {
                            window.location.reload();
                        });
                    }
                    return;
                }

                if (data.errors) {
                    driveAlert.classList.remove('d-none');
                    Object.values(data.errors).forEach((errs) => {
                        const li = document.createElement('li');
                        li.textContent = errs[0];
                        driveErrorList.appendChild(li);
                    });
                    driveAlert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: `No se pudo guardar (${status})`,
                        text: data.message || 'Ocurrió un error al guardar la cuenta de Google Drive.',
                        confirmButtonColor: '#2fb344',
                    });
                }
            })
            .catch(() => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error de conexión',
                    text: 'No se pudo comunicar con el servidor para guardar la cuenta.',
                    confirmButtonColor: '#2fb344',
                });
            })
            .finally(() => {
                btnSaveDrive.disabled = false;
                btnSaveDrive.innerHTML = originalBtnHtml;
            });
    });

    // -------------------------------------------------------------------------
    // Google Drive Folder Picker Modal
    // -------------------------------------------------------------------------
    let activeDriveAccountId = null;
    let currentFolderParentId = null;
    let folderPickerMode = 'project'; // 'project' | 'browse'

    function loadDriveFolders(accountId, parentId = null, search = '') {
        const listEl = document.getElementById('drive-folders-list');
        const breadcrumbEl = document.getElementById('drive-folder-breadcrumb');
        const rootBtn = document.getElementById('btn-drive-folder-root');

        currentFolderParentId = parentId;
        rootBtn?.classList.toggle('d-none', !parentId && !search);

        listEl.innerHTML = `<div class="list-group-item text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Cargando carpetas de Google Drive...</div>`;

        const baseUrl = routes.driveFoldersTemplate.replace('__ID__', accountId);
        const params = new URLSearchParams();
        if (parentId) params.set('parent_id', parentId);
        if (search) params.set('search', search);

        fetch(`${baseUrl}?${params.toString()}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        })
            .then((r) => r.json())
            .then((data) => {
                if (!data.success) {
                    listEl.innerHTML = `<div class="alert alert-danger m-0">${escapeHtml(data.message || 'No se pudieron cargar las carpetas.')}</div>`;
                    return;
                }

                if (!parentId && !search) {
                    breadcrumbEl.innerHTML = 'Ubicación: <strong>Raíz de Mi Unidad</strong>';
                }

                const folders = data.folders || [];
                if (folders.length === 0) {
                    listEl.innerHTML = `<div class="list-group-item text-center text-secondary py-4">No se encontraron subcarpetas aquí. Puede crear una nueva carpeta arriba.</div>`;
                    return;
                }

                listEl.innerHTML = folders.map((f) => `
                    <div class="list-group-item d-flex align-items-center justify-content-between gap-2">
                        <button type="button" class="btn btn-link text-start text-decoration-none p-0 flex-fill btn-enter-drive-folder" data-id="${escapeHtml(f.id)}" data-name="${escapeHtml(f.name)}">
                            <i class="ti ti-folder text-warning me-2 fs-3 align-middle"></i>
                            <span class="fw-medium text-dark">${escapeHtml(f.name)}</span>
                            <span class="text-secondary small font-monospace ms-2">${escapeHtml(f.id)}</span>
                        </button>
                        ${folderPickerMode === 'project'
                            ? `<button type="button" class="btn btn-sm btn-success fw-bold btn-select-drive-folder" data-id="${escapeHtml(f.id)}" data-name="${escapeHtml(f.name)}"><i class="ti ti-check me-1"></i> Seleccionar</button>`
                            : `<button type="button" class="btn btn-sm btn-outline-primary btn-copy-folder-id" data-id="${escapeHtml(f.id)}" data-name="${escapeHtml(f.name)}"><i class="ti ti-copy me-1"></i> Copiar ID</button>`
                        }
                    </div>
                `).join('');
            })
            .catch(() => {
                listEl.innerHTML = `<div class="alert alert-danger m-0">Error al consultar carpetas en Google Drive.</div>`;
            });
    }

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
        folderPickerMode = 'project';
        activeDriveAccountId = accountId;
        document.getElementById('modal-drive-folders-title').innerHTML = '<i class="ti ti-folder-search text-primary me-1"></i> Seleccionar Carpeta en Google Drive';
        document.getElementById('drive-folder-search').value = '';
        foldersModal?.show();
        loadDriveFolders(accountId);
    });

    document.addEventListener('click', function (e) {
        const browseBtn = e.target.closest('.btn-browse-drive-folders');
        if (browseBtn) {
            folderPickerMode = 'browse';
            activeDriveAccountId = browseBtn.dataset.accountId;
            document.getElementById('modal-drive-folders-title').innerHTML =
                `<i class="ti ti-folder-search text-primary me-1"></i> Carpetas — ${escapeHtml(browseBtn.dataset.accountName)}`;
            document.getElementById('drive-folder-search').value = '';
            foldersModal?.show();
            loadDriveFolders(activeDriveAccountId);
            return;
        }

        const copyIdBtn = e.target.closest('.btn-copy-folder-id');
        if (copyIdBtn) {
            navigator.clipboard?.writeText(copyIdBtn.dataset.id).then(() => {
                Swal.fire({
                    icon: 'success',
                    title: 'ID de carpeta copiado',
                    text: `${copyIdBtn.dataset.name} (${copyIdBtn.dataset.id})`,
                    timer: 1500,
                    showConfirmButton: false,
                });
            });
        }
    });

    document.getElementById('btn-search-drive-folders')?.addEventListener('click', function () {
        if (!activeDriveAccountId) return;
        const q = document.getElementById('drive-folder-search')?.value.trim() || '';
        document.getElementById('drive-folder-breadcrumb').innerHTML = q
            ? `Resultados para: <strong>${escapeHtml(q)}</strong>`
            : 'Ubicación: <strong>Raíz de Mi Unidad</strong>';
        loadDriveFolders(activeDriveAccountId, null, q);
    });

    document.getElementById('btn-drive-folder-root')?.addEventListener('click', function () {
        if (!activeDriveAccountId) return;
        document.getElementById('drive-folder-search').value = '';
        loadDriveFolders(activeDriveAccountId, null, '');
    });

    document.getElementById('btn-create-drive-folder')?.addEventListener('click', function () {
        if (!activeDriveAccountId) return;
        const input = document.getElementById('drive-new-folder-name');
        const name = input?.value.trim() || '';
        if (!name) {
            Swal.fire({ icon: 'warning', title: 'Nombre requerido', text: 'Escriba el nombre de la nueva carpeta.', confirmButtonColor: '#2fb344' });
            return;
        }

        const btn = this;
        btn.disabled = true;
        const url = routes.driveCreateFolderTemplate.replace('__ID__', activeDriveAccountId);

        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ name, parent_id: currentFolderParentId }),
        })
            .then((r) => r.json())
            .then((data) => {
                if (data.success && data.folder) {
                    input.value = '';
                    loadDriveFolders(activeDriveAccountId, currentFolderParentId);
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: data.message || 'No se pudo crear la carpeta.', confirmButtonColor: '#2fb344' });
                }
            })
            .finally(() => {
                btn.disabled = false;
            });
    });

    document.addEventListener('click', function (e) {
        const enterBtn = e.target.closest('.btn-enter-drive-folder');
        if (enterBtn && activeDriveAccountId) {
            document.getElementById('drive-folder-breadcrumb').innerHTML =
                `Carpeta actual: <strong>${escapeHtml(enterBtn.dataset.name)}</strong>`;
            loadDriveFolders(activeDriveAccountId, enterBtn.dataset.id);
            return;
        }

        const selectBtn = e.target.closest('.btn-select-drive-folder');
        if (selectBtn) {
            document.getElementById('proj-drive-folder-id').value = selectBtn.dataset.id;
            document.getElementById('proj-drive-folder-name').value = selectBtn.dataset.name;
            document.getElementById('proj-drive-folder-label-hint').textContent =
                `Carpeta seleccionada: ${selectBtn.dataset.name}`;
            foldersModal?.hide();
        }
    });

    // -------------------------------------------------------------------------
    // Execution Log Detail Modal
    // -------------------------------------------------------------------------
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-view-execution');
        if (!btn) return;

        const body = document.getElementById('modal-execution-log-body');
        const title = document.getElementById('modal-execution-log-title');
        body.innerHTML = `<div class="text-center py-4"><span class="spinner-border text-primary"></span></div>`;
        executionModal?.show();

        fetch(btn.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then((r) => r.json())
            .then((ex) => {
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
    });

    // -------------------------------------------------------------------------
    // Run Scheduler Tick Now (Programación tab)
    // -------------------------------------------------------------------------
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
            .then((r) => r.json())
            .then((data) => {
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

    // -------------------------------------------------------------------------
    // Generic SweetAlert2 Delete Handler (Projects, Drive Accounts, Executions)
    // -------------------------------------------------------------------------
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-delete-item');
        if (!btn) return;

        const url = btn.dataset.url;
        const name = btn.dataset.name;
        const entity = btn.dataset.entity || 'este registro';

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
                .then((r) => r.json())
                .then((data) => {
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
    });
});

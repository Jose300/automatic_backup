document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    const root = document.getElementById('drive-module-root');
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
        dataUrl: root.dataset.dataUrl || '',
        storeDrive: root.dataset.storeUrl || '',
        foldersTemplate: root.dataset.foldersTemplate || '',
        createFolderTemplate: root.dataset.createFolderTemplate || '',
    };

    const perms = {
        canCreate: root.dataset.canCreate === '1',
        canEdit: root.dataset.canEdit === '1',
        canDelete: root.dataset.canDelete === '1',
        canExecute: root.dataset.canExecute === '1',
    };

    const driveModalEl = document.getElementById('modal-drive');
    const diagnosticModalEl = document.getElementById('modal-diagnostic');
    const driveModal = driveModalEl ? new bootstrap.Modal(driveModalEl) : null;
    const diagnosticModal = diagnosticModalEl ? new bootstrap.Modal(diagnosticModalEl) : null;

    const folderExplorer = initFolderExplorer({
        foldersTemplate: routes.foldersTemplate,
        createFolderTemplate: routes.createFolderTemplate,
    });

    // Dynamic Table State
    const state = {
        search: '',
        status: 'all',
        perPage: 10,
        page: 1,
        sortBy: 'created_at',
        sortDir: 'desc',
    };

    const tbody = document.getElementById('drive-table-body');
    const searchInput = document.getElementById('drive-search-input');
    const statusFilter = document.getElementById('drive-status-filter');
    const perPageSelect = document.getElementById('drive-per-page');
    const refreshBtn = document.getElementById('btn-refresh-drive-list');
    const paginationInfo = document.getElementById('drive-pagination-info');
    const paginationControls = document.getElementById('drive-pagination-controls');

    // -------------------------------------------------------------------------
    // Dynamic Fetch & Render
    // -------------------------------------------------------------------------
    function updateKpis(stats) {
        if (!stats) return;
        const map = {
            'kpi-drive-total': stats.total,
            'kpi-drive-active': stats.active,
            'kpi-drive-pending': stats.pending_or_error,
            'kpi-drive-projects': stats.linked_projects,
        };
        Object.entries(map).forEach(([id, val]) => {
            const el = document.getElementById(id);
            if (el) el.textContent = String(val ?? 0);
        });
    }

    function renderRow(account) {
        const badge = account.status_badge || {};
        const rightIcon = badge.right_icon ? `<i class="ti ${escapeHtml(badge.right_icon)} ms-1"></i>` : '';

        const emailHtml = account.google_email
            ? `<div class="small text-primary text-truncate" style="max-width: 220px;" title="${escapeHtml(account.google_email)}"><i class="ti ti-mail me-1"></i>${escapeHtml(account.google_email)}</div>`
            : `<div class="text-secondary small">Pendiente de autorización</div>`;

        const folderHtml = account.default_folder_id
            ? `
                <div class="fw-medium small text-truncate" style="max-width: 200px;" title="${escapeHtml(account.default_folder_name || 'Carpeta configurada')}">
                    <i class="ti ti-folder text-warning me-1"></i>${escapeHtml(account.default_folder_name || 'Carpeta configurada')}
                </div>
                <div class="text-secondary font-monospace text-truncate" style="font-size: 0.74rem; max-width: 200px;" title="${escapeHtml(account.default_folder_id)}">
                    ${escapeHtml(account.default_folder_id)}
                </div>
            `
            : `<span class="text-secondary small">Raíz de Mi Unidad</span>`;

        let statusSubHtml = '';
        if (account.last_test_status === 'error' && account.last_test_message) {
            statusSubHtml = `<div class="text-danger small mt-1 text-truncate" style="max-width: 175px;" title="${escapeHtml(account.last_test_message)}">${escapeHtml(account.last_test_message)}</div>`;
        } else if (account.last_tested_human) {
            statusSubHtml = `<div class="text-secondary mt-1" style="font-size: 0.74rem;">${escapeHtml(account.last_tested_human)}</div>`;
        }

        const connectBtn = perms.canEdit
            ? `<a href="${escapeHtml(account.urls.connect)}" target="_blank" rel="opener" class="btn btn-sm btn-google-gradient fw-bold px-2" title="Autorizar o cambiar la cuenta de Google en una nueva pestaña">
                    <i class="ti ti-brand-google me-1"></i>${account.is_authorized ? 'Reconectar' : 'Conectar'}
               </a>`
            : '';

        const testBtn = perms.canExecute
            ? `<button type="button" class="btn btn-sm btn-icon btn-success btn-test-drive" data-url="${escapeHtml(account.urls.test)}" data-name="${escapeHtml(account.name)}" title="Probar conexión con Google Drive y carpeta" aria-label="Probar conexión de ${escapeHtml(account.name)}">
                    <i class="ti ti-wifi"></i>
               </button>`
            : '';

        const browseBtn = account.is_authorized
            ? `<button type="button" class="btn btn-sm btn-icon btn-outline-secondary btn-browse-drive-folders" data-account-id="${escapeHtml(account.id)}" data-account-name="${escapeHtml(account.name)}" title="Explorar y crear carpetas en esta cuenta Drive" aria-label="Explorar carpetas de ${escapeHtml(account.name)}">
                    <i class="ti ti-folder-search"></i>
               </button>`
            : '';

        const editBtn = perms.canEdit
            ? `<button type="button" class="btn btn-sm btn-icon btn-primary btn-edit-drive" data-edit-url="${escapeHtml(account.urls.edit)}" data-update-url="${escapeHtml(account.urls.update)}" title="Editar credenciales de Google Drive" aria-label="Editar cuenta ${escapeHtml(account.name)}">
                    <i class="ti ti-edit"></i>
               </button>`
            : '';

        const deleteBtn = perms.canDelete
            ? `<button type="button" class="btn btn-sm btn-icon btn-danger btn-delete-drive" data-url="${escapeHtml(account.urls.destroy)}" data-name="${escapeHtml(account.name)}" title="Eliminar cuenta Drive" aria-label="Eliminar cuenta ${escapeHtml(account.name)}">
                    <i class="ti ti-trash"></i>
               </button>`
            : '';

        return `
            <tr>
                <td>
                    <div class="fw-bold text-truncate" style="max-width: 220px;" title="${escapeHtml(account.name)}">${escapeHtml(account.name)}</div>
                    ${emailHtml}
                    <div class="text-secondary font-monospace text-truncate" style="font-size: 0.72rem; max-width: 220px;" title="Client ID: ${escapeHtml(account.masked_client_id)}">
                        ID: ${escapeHtml(account.masked_client_id)}
                    </div>
                </td>
                <td>${folderHtml}</td>
                <td class="text-center">
                    <span class="badge bg-blue-lt text-blue" title="${escapeHtml(account.projects_count)} proyecto(s) vinculado(s)">
                        ${escapeHtml(account.projects_count)}
                    </span>
                </td>
                <td>
                    <span class="badge ${escapeHtml(badge.class)}">
                        <i class="ti ${escapeHtml(badge.icon)} me-1"></i>${escapeHtml(badge.label)}${rightIcon}
                    </span>
                    ${statusSubHtml}
                </td>
                <td class="text-center">
                    <div class="btn-list flex-nowrap justify-content-center">
                        ${connectBtn}${testBtn}${browseBtn}${editBtn}${deleteBtn}
                    </div>
                </td>
            </tr>
        `;
    }

    function renderEmptyState(isFiltered) {
        if (isFiltered) {
            return `
                <tr>
                    <td colspan="5" class="text-center py-5 text-secondary">
                        <i class="ti ti-search-off d-block mb-2" style="font-size: 2.2rem;"></i>
                        No se encontraron cuentas de Google Drive con los filtros aplicados.
                    </td>
                </tr>
            `;
        }

        return `
            <tr>
                <td colspan="5" class="text-center py-5">
                    <div class="mb-2">
                        <i class="ti ti-brand-google-drive text-secondary" style="font-size: 2.5rem;"></i>
                    </div>
                    <h4 class="mb-1">No hay cuentas de Google Drive configuradas</h4>
                    <p class="text-secondary mb-3">
                        Registre las credenciales OAuth 2.0 de cualquier cuenta de Google Drive para subir sus respaldos automáticamente a la carpeta que elija.
                    </p>
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-outline-info fw-semibold" data-bs-toggle="modal" data-bs-target="#modal-drive-guide">
                            <i class="ti ti-help-circle me-1"></i> Ver Guía OAuth 2.0
                        </button>
                        ${perms.canCreate ? `<button type="button" class="btn btn-success fw-bold btn-open-new-drive-trigger"><i class="ti ti-plus me-1"></i> AGREGAR CUENTA DRIVE</button>` : ''}
                    </div>
                </td>
            </tr>
        `;
    }

    function renderPagination(meta) {
        if (!paginationInfo || !paginationControls) return;

        if (!meta || meta.total === 0) {
            paginationInfo.textContent = 'Mostrando 0 de 0 registros';
            paginationControls.innerHTML = '';
            return;
        }

        paginationInfo.textContent = `Mostrando ${meta.from} a ${meta.to} de ${meta.total} registro(s)`;

        if (meta.last_page <= 1) {
            paginationControls.innerHTML = '';
            return;
        }

        let html = `<ul class="pagination pagination-sm m-0">`;
        html += `
            <li class="page-item ${meta.current_page <= 1 ? 'disabled' : ''}">
                <button type="button" class="page-link drive-page-btn" data-page="${meta.current_page - 1}" aria-label="Anterior">&laquo;</button>
            </li>
        `;

        for (let p = 1; p <= meta.last_page; p++) {
            html += `
                <li class="page-item ${p === meta.current_page ? 'active' : ''}">
                    <button type="button" class="page-link drive-page-btn" data-page="${p}">${p}</button>
                </li>
            `;
        }

        html += `
            <li class="page-item ${meta.current_page >= meta.last_page ? 'disabled' : ''}">
                <button type="button" class="page-link drive-page-btn" data-page="${meta.current_page + 1}" aria-label="Siguiente">&raquo;</button>
            </li>
        `;
        html += '</ul>';
        paginationControls.innerHTML = html;
    }

    function updateSortIcons() {
        document.querySelectorAll('.drive-sort-btn').forEach((btn) => {
            const col = btn.dataset.sort;
            const icon = btn.querySelector('.sort-indicator');
            if (!icon) return;
            if (col === state.sortBy) {
                icon.className = `ti ${state.sortDir === 'asc' ? 'ti-arrow-up' : 'ti-arrow-down'} sort-indicator ms-1`;
            } else {
                icon.className = 'ti ti-arrows-sort sort-indicator ms-1 opacity-50';
            }
        });
    }

    function loadDriveAccounts(showSpinner = false) {
        if (!routes.dataUrl || !tbody) return;

        if (showSpinner) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-4 text-secondary">
                        <span class="spinner-border spinner-border-sm me-2"></span>Actualizando listado...
                    </td>
                </tr>
            `;
        }

        const params = new URLSearchParams({
            search: state.search,
            status: state.status,
            per_page: String(state.perPage),
            page: String(state.page),
            sort_by: state.sortBy,
            sort_dir: state.sortDir,
        });

        fetch(`${routes.dataUrl}?${params.toString()}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        })
            .then(safeJsonResponse)
            .then(({ ok, status, data }) => {
                if (handleAuthOrCsrfError(status)) return;
                if (!ok || !data.success) return;

                updateKpis(data.stats);
                const rows = Array.isArray(data.data) ? data.data : [];
                const isFiltered = state.search !== '' || state.status !== 'all';

                tbody.innerHTML = rows.length > 0
                    ? rows.map(renderRow).join('')
                    : renderEmptyState(isFiltered);

                renderPagination(data.meta);
                updateSortIcons();
            })
            .catch(() => {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="5" class="text-center py-4 text-danger">
                            Error de conexión al cargar las cuentas de Google Drive.
                        </td>
                    </tr>
                `;
            });
    }

    // -------------------------------------------------------------------------
    // Dynamic Search, Filter, Sort, Pagination Events
    // -------------------------------------------------------------------------
    let searchTimer = null;
    searchInput?.addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.search = this.value.trim();
            state.page = 1;
            loadDriveAccounts(false);
        }, 250);
    });

    statusFilter?.addEventListener('change', function () {
        state.status = this.value;
        state.page = 1;
        loadDriveAccounts(false);
    });

    perPageSelect?.addEventListener('change', function () {
        state.perPage = parseInt(this.value, 10) || 10;
        state.page = 1;
        loadDriveAccounts(false);
    });

    refreshBtn?.addEventListener('click', function () {
        loadDriveAccounts(true);
    });

    document.addEventListener('click', function (e) {
        const sortBtn = e.target.closest('.drive-sort-btn');
        if (sortBtn) {
            const col = sortBtn.dataset.sort;
            if (state.sortBy === col) {
                state.sortDir = state.sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                state.sortBy = col;
                state.sortDir = 'asc';
            }
            state.page = 1;
            loadDriveAccounts(false);
            return;
        }

        const pageBtn = e.target.closest('.drive-page-btn');
        if (pageBtn) {
            const targetPage = parseInt(pageBtn.dataset.page, 10);
            if (!Number.isNaN(targetPage) && targetPage >= 1) {
                state.page = targetPage;
                loadDriveAccounts(false);
            }
        }
    });

    // -------------------------------------------------------------------------
    // OAuth New Tab Completion Listener (Live Refresh!)
    // -------------------------------------------------------------------------
    window.addEventListener('message', function (event) {
        if (event?.data?.type !== 'drive-oauth-complete') return;
        loadDriveAccounts(false);
        Swal.fire({
            icon: event.data.success ? 'success' : 'error',
            title: event.data.success ? '¡Google Drive Conectado!' : 'Error de Autorización',
            text: event.data.message || '',
            confirmButtonColor: '#2fb344',
        });
    });

    // -------------------------------------------------------------------------
    // Drive Account Modal (Create / Edit / Save without page reload)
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
    document.addEventListener('click', function (e) {
        if (e.target.closest('.btn-open-new-drive-trigger')) {
            resetDriveModalForCreate();
        }
    });

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-edit-drive');
        if (!btn || !driveForm) return;

        driveAlert.classList.add('d-none');
        fetch(btn.dataset.editUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(safeJsonResponse)
            .then(({ ok, status, data }) => {
                if (handleAuthOrCsrfError(status)) return;
                if (!ok || !data.account) return;
                const account = data.account;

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
                    loadDriveAccounts(false);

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
                        });
                    } else {
                        Swal.fire({
                            icon: 'success',
                            title: '¡Actualizado!',
                            text: data.message,
                            timer: 1600,
                            showConfirmButton: false,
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
    // Test Drive Connection, Browse Folders, and Delete (Live Refresh!)
    // -------------------------------------------------------------------------
    document.addEventListener('click', function (e) {
        const testBtn = e.target.closest('.btn-test-drive');
        if (testBtn) {
            const diagTitle = document.getElementById('modal-diagnostic-title');
            const diagBody = document.getElementById('modal-diagnostic-body');
            diagTitle.textContent = `Diagnóstico de Conexión — ${testBtn.dataset.name}`;
            diagBody.innerHTML = `
                <div class="text-center py-4">
                    <div class="spinner-border text-primary mb-3" role="status"></div>
                    <div class="fw-bold">Comprobando conectividad con Google Drive...</div>
                    <div class="text-secondary small">Verificando autenticación OAuth, cuota y carpeta destino.</div>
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
                    loadDriveAccounts(false);
                })
                .catch(() => {
                    diagBody.innerHTML = `<div class="alert alert-danger">Error de comunicación al ejecutar el diagnóstico.</div>`;
                });
            return;
        }

        const browseBtn = e.target.closest('.btn-browse-drive-folders');
        if (browseBtn && folderExplorer) {
            folderExplorer.open(
                browseBtn.dataset.accountId,
                'browse',
                `<i class="ti ti-folder-search text-primary me-1"></i> Carpetas — ${escapeHtml(browseBtn.dataset.accountName)}`
            );
            return;
        }

        const deleteBtn = e.target.closest('.btn-delete-drive');
        if (deleteBtn) {
            Swal.fire({
                title: '¿Está seguro?',
                text: `Desea eliminar la cuenta de Google Drive "${deleteBtn.dataset.name}". Esta acción no se puede deshacer.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#2fb344',
                cancelButtonColor: '#d63939',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
            }).then((result) => {
                if (!result.isConfirmed) return;

                fetch(deleteBtn.dataset.url, {
                    method: 'DELETE',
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
                            loadDriveAccounts(false);
                            Swal.fire({
                                icon: 'success',
                                title: '¡Eliminado!',
                                text: data.message || 'Cuenta eliminada correctamente.',
                                timer: 1600,
                                showConfirmButton: false,
                            });
                        } else {
                            Swal.fire({ icon: 'error', title: 'Error', text: data.message || 'No se pudo eliminar.', confirmButtonColor: '#2fb344' });
                        }
                    })
                    .catch(() => {
                        Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo eliminar el registro.', confirmButtonColor: '#2fb344' });
                    });
            });
        }
    });

    // Initial dynamic load
    loadDriveAccounts(false);
});

(function () {
    'use strict';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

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

    // Shared Folder Explorer Controller
    function initFolderExplorer(options) {
        const foldersModalEl = document.getElementById('modal-drive-folders');
        if (!foldersModalEl) return null;

        const foldersModal = new bootstrap.Modal(foldersModalEl);
        const foldersTemplate = options.foldersTemplate || '';
        const createFolderTemplate = options.createFolderTemplate || foldersTemplate;
        const onSelectFolder = typeof options.onSelectFolder === 'function' ? options.onSelectFolder : null;

        let activeDriveAccountId = null;
        let currentFolderParentId = null;
        let folderPickerMode = 'browse';

        function loadFolders(accountId, parentId = null, search = '') {
            const listEl = document.getElementById('drive-folders-list');
            const breadcrumbEl = document.getElementById('drive-folder-breadcrumb');
            const rootBtn = document.getElementById('btn-drive-folder-root');

            currentFolderParentId = parentId;
            rootBtn?.classList.toggle('d-none', !parentId && !search);

            listEl.innerHTML = `<div class="list-group-item text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Cargando carpetas de Google Drive...</div>`;

            const baseUrl = foldersTemplate.replace('__ID__', accountId);
            const params = new URLSearchParams();
            if (parentId) params.set('parent_id', parentId);
            if (search) params.set('search', search);

            fetch(`${baseUrl}?${params.toString()}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            })
                .then(safeJsonResponse)
                .then(({ status, data }) => {
                    if (handleAuthOrCsrfError(status)) return;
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
                        <div class="list-group-item d-flex align-items-center justify-content-between gap-2 px-3 py-2">
                            <button type="button"
                                    class="d-flex align-items-center gap-2 flex-grow-1 min-w-0 text-start text-decoration-none border-0 bg-transparent p-0 btn-enter-drive-folder"
                                    data-id="${escapeHtml(f.id)}"
                                    data-name="${escapeHtml(f.name)}"
                                    title="Abrir carpeta ${escapeHtml(f.name)}">
                                <i class="ti ti-folder text-warning fs-2 flex-shrink-0"></i>
                                <span class="min-w-0 flex-grow-1">
                                    <span class="fw-semibold text-dark text-truncate d-block">${escapeHtml(f.name)}</span>
                                    <span class="text-secondary font-monospace text-truncate d-block" style="font-size: 0.72rem;" title="${escapeHtml(f.id)}">${escapeHtml(f.id)}</span>
                                </span>
                            </button>
                            ${folderPickerMode === 'project'
                                ? `<button type="button" class="btn btn-sm btn-success fw-bold flex-shrink-0 text-nowrap btn-select-drive-folder" data-id="${escapeHtml(f.id)}" data-name="${escapeHtml(f.name)}"><i class="ti ti-check me-1"></i> Seleccionar</button>`
                                : `<button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0 text-nowrap btn-copy-folder-id" data-id="${escapeHtml(f.id)}" data-name="${escapeHtml(f.name)}"><i class="ti ti-copy me-1"></i> Copiar ID</button>`
                            }
                        </div>
                    `).join('');
                })
                .catch(() => {
                    listEl.innerHTML = `<div class="alert alert-danger m-0">Error al consultar carpetas en Google Drive.</div>`;
                });
        }

        document.getElementById('btn-search-drive-folders')?.addEventListener('click', function () {
            if (!activeDriveAccountId) return;
            const q = document.getElementById('drive-folder-search')?.value.trim() || '';
            document.getElementById('drive-folder-breadcrumb').innerHTML = q
                ? `Resultados para: <strong>${escapeHtml(q)}</strong>`
                : 'Ubicación: <strong>Raíz de Mi Unidad</strong>';
            loadFolders(activeDriveAccountId, null, q);
        });

        document.getElementById('btn-drive-folder-root')?.addEventListener('click', function () {
            if (!activeDriveAccountId) return;
            document.getElementById('drive-folder-search').value = '';
            loadFolders(activeDriveAccountId, null, '');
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
            const url = createFolderTemplate.replace('__ID__', activeDriveAccountId);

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
                .then(safeJsonResponse)
                .then(({ status, data }) => {
                    if (handleAuthOrCsrfError(status)) return;
                    if (data.success && data.folder) {
                        input.value = '';
                        loadFolders(activeDriveAccountId, currentFolderParentId);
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
                loadFolders(activeDriveAccountId, enterBtn.dataset.id);
                return;
            }

            const selectBtn = e.target.closest('.btn-select-drive-folder');
            if (selectBtn) {
                if (onSelectFolder) {
                    onSelectFolder(selectBtn.dataset.id, selectBtn.dataset.name);
                }
                foldersModal.hide();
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

        return {
            open(accountId, mode = 'browse', titleHtml = null) {
                folderPickerMode = mode;
                activeDriveAccountId = accountId;
                const titleEl = document.getElementById('modal-drive-folders-title');
                if (titleEl && titleHtml) {
                    titleEl.innerHTML = titleHtml;
                }
                const searchInput = document.getElementById('drive-folder-search');
                if (searchInput) searchInput.value = '';
                foldersModal.show();
                loadFolders(accountId);
            },
        };
    }

    // Global delegated helpers (secret toggle & clipboard copy)
    document.addEventListener('DOMContentLoaded', function () {
        document.addEventListener('click', function (e) {
            const secretBtn = e.target.closest('.toggle-secret-btn');
            if (secretBtn) {
                const input = secretBtn.closest('.input-group')?.querySelector('input');
                const icon = secretBtn.querySelector('i');
                if (!input || !icon) return;

                const showing = input.type === 'password';
                input.type = showing ? 'text' : 'password';
                secretBtn.setAttribute('aria-pressed', showing ? 'true' : 'false');
                icon.classList.toggle('ti-eye', !showing);
                icon.classList.toggle('ti-eye-off', showing);
                return;
            }

            const copyBtn = e.target.closest('.btn-copy-target');
            if (copyBtn) {
                const target = document.querySelector(copyBtn.dataset.copyTarget);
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
            }
        });
    });

    window.BackupShared = {
        csrfToken,
        escapeHtml,
        safeJsonResponse,
        handleAuthOrCsrfError,
        renderDiagnosticHtml,
        initFolderExplorer,
    };
})();

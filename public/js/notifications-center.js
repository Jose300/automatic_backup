document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    const root = document.getElementById('notif-center-root');
    if (!root) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const baseUrl = root.dataset.baseUrl || '/notificaciones';
    const markAllUrl = root.dataset.markAllUrl || '/notificaciones/mark-all-read';
    let currentTotalCount = parseInt(root.dataset.totalCount || '0', 10) || 0;

    const modalEl = document.getElementById('modal-detalle-notificacion');
    const detailModal = modalEl ? new bootstrap.Modal(modalEl) : null;

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function actualizarContadores(unread) {
        const badge = document.getElementById('header-unread-badge');
        if (badge) {
            badge.textContent = `${unread} no leídas`;
            badge.classList.toggle('d-none', unread <= 0);
        }

        const pillNoLeidas = document.getElementById('filter-pill-no-leidas');
        if (pillNoLeidas) pillNoLeidas.textContent = `No Leídas (${unread})`;

        const calcRead = Math.max(0, currentTotalCount - unread);
        const pillLeidas = document.getElementById('filter-pill-leidas');
        if (pillLeidas) pillLeidas.textContent = `Leídas (${calcRead})`;

        if (typeof window.updateGlobalNotificationBadges === 'function') {
            window.updateGlobalNotificationBadges(unread);
        }
    }
    window.actualizarContadoresNotificaciones = actualizarContadores;

    // Abrir modal y cargar detalle
    window.cargarDetalleNotificacion = function (id) {
        const loader = document.getElementById('modal-notif-loader');
        const content = document.getElementById('modal-notif-content');

        detailModal?.show();
        loader?.classList.remove('d-none');
        if (content) {
            content.classList.add('d-none');
            content.innerHTML = '';
        }

        fetch(`${baseUrl}/${encodeURIComponent(id)}/detalle`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((r) => r.json())
            .then((res) => {
                loader?.classList.add('d-none');
                content?.classList.remove('d-none');

                if (!res.success || !res.notificacion) {
                    content.innerHTML = '<div class="alert alert-danger">No se pudieron cargar los datos de la notificación.</div>';
                    return;
                }

                const n = res.notificacion;
                const ex = res.execution;
                const proj = res.project;
                const drv = res.drive;

                document.getElementById('modal-notif-titulo').textContent = n.titulo;
                document.getElementById('modal-notif-grupo').textContent = n.grupo_nombre;
                document.getElementById('modal-notif-fecha').textContent = `${n.created_at} (${n.created_diff})`;

                const iconMap = {
                    respaldo_exitoso: { bg: '#2fb344', icon: 'ti-database-check' },
                    respaldo_error: { bg: '#d63939', icon: 'ti-database-x' },
                    conexion: { bg: '#f59f00', icon: 'ti-wifi-off' },
                    drive: { bg: '#206bc4', icon: 'ti-brand-google-drive' },
                    sistema: { bg: '#6366f1', icon: 'ti-bell' },
                };
                const ic = iconMap[n.grupo_clave] || iconMap.sistema;
                const wrap = document.getElementById('modal-notif-icon-wrap');
                const iconEl = document.getElementById('modal-notif-icon');
                if (wrap) wrap.style.backgroundColor = ic.bg;
                if (iconEl) iconEl.className = `ti ${ic.icon} fs-2`;

                // Actualizar fila en lista a leída
                const row = document.getElementById(`notif-row-${id}`);
                if (row) {
                    row.classList.remove('is-unread');
                    row.classList.add('is-read');
                    row.querySelector('.badge-notif-nueva')?.remove();
                    row.querySelector(`.btn-check-${id}`)?.remove();
                }

                if (typeof res.unread_count !== 'undefined') {
                    actualizarContadores(res.unread_count);
                }

                let html = '';

                if (ex) {
                    const badge = ex.status_badge || { class: 'bg-secondary-lt', label: ex.status };
                    html += `
                        <div class="card border mb-3 shadow-none">
                            <div class="card-header bg-light py-2 px-3 d-flex justify-content-between align-items-center">
                                <div class="fw-bold text-dark">
                                    <i class="ti ti-database me-1 text-primary"></i>
                                    ${escapeHtml(ex.project_name)} (${escapeHtml(ex.db_engine)}: <code>${escapeHtml(ex.db_name)}</code>)
                                </div>
                                <span class="badge ${escapeHtml(badge.class)} fw-bold">${escapeHtml(badge.label)}</span>
                            </div>
                            <div class="card-body p-3 small">
                                <div class="row g-2">
                                    <div class="col-sm-6"><strong>Archivo:</strong> <span class="font-monospace">${escapeHtml(ex.file_name || '—')}</span></div>
                                    <div class="col-sm-3"><strong>Tamaño:</strong> ${escapeHtml(ex.formatted_size || '—')}</div>
                                    <div class="col-sm-3"><strong>Duración:</strong> ${escapeHtml(ex.duration_seconds ?? 0)} seg.</div>
                                    <div class="col-sm-6"><strong>Origen:</strong> ${ex.trigger_type === 'scheduled' ? 'Tarea Automática' : 'Manual'} (${escapeHtml(ex.triggered_by)})</div>
                                    <div class="col-sm-6"><strong>Fecha:</strong> ${escapeHtml(ex.started_at || '—')}</div>
                                </div>
                                ${ex.drive_web_view_link ? `
                                    <div class="mt-3">
                                        <a href="${escapeHtml(ex.drive_web_view_link)}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-success fw-bold">
                                            <i class="ti ti-brand-google-drive me-1"></i> Abrir Respaldo en Google Drive
                                        </a>
                                    </div>
                                ` : ''}
                                ${ex.email_sent ? `
                                    <div class="alert alert-info py-2 px-3 mt-3 mb-0 small">
                                        <i class="ti ti-mail-check me-1"></i><strong>Correo enviado a:</strong> ${escapeHtml(ex.email_recipients)}
                                    </div>
                                ` : ''}
                                ${ex.error_message ? `
                                    <div class="alert alert-danger py-2 px-3 mt-3 mb-0 small">
                                        <strong><i class="ti ti-alert-triangle me-1"></i>Error:</strong> ${escapeHtml(ex.error_message)}
                                    </div>
                                ` : ''}
                            </div>
                        </div>
                        ${ex.output_log ? `
                            <div class="fw-bold small mb-1">Registro de ejecución:</div>
                            <pre class="notif-log-pre mb-0">${escapeHtml(ex.output_log)}</pre>
                        ` : ''}
                    `;
                } else if (proj) {
                    html += `
                        <div class="alert alert-warning small mb-3">${escapeHtml(n.mensaje)}</div>
                        <div class="card border mb-3 shadow-none">
                            <div class="card-body p-3 small">
                                <div class="row g-2">
                                    <div class="col-sm-6"><strong>Proyecto:</strong> ${escapeHtml(proj.name)}</div>
                                    <div class="col-sm-6"><strong>Motor:</strong> ${escapeHtml(proj.db_engine)}</div>
                                    <div class="col-sm-6"><strong>Servidor SSH:</strong> <code>${escapeHtml(proj.ssh_host)}</code></div>
                                    <div class="col-sm-6"><strong>Base de Datos:</strong> <code>${escapeHtml(proj.db_name)}</code> (${escapeHtml(proj.db_host)})</div>
                                </div>
                                ${proj.last_connection_message ? `<div class="mt-2 text-danger"><strong>Último diagnóstico:</strong> ${escapeHtml(proj.last_connection_message)}</div>` : ''}
                            </div>
                        </div>
                    `;
                } else if (drv) {
                    html += `
                        <div class="alert ${drv.status === 'activo' ? 'alert-success' : 'alert-danger'} small mb-3">${escapeHtml(n.mensaje)}</div>
                        <div class="card border mb-0 shadow-none">
                            <div class="card-body p-3 small">
                                <div class="row g-2">
                                    <div class="col-sm-6"><strong>Cuenta:</strong> ${escapeHtml(drv.name)}</div>
                                    <div class="col-sm-6"><strong>Correo Google:</strong> ${escapeHtml(drv.google_email || 'Sin vincular')}</div>
                                    <div class="col-12"><strong>Carpeta por defecto:</strong> <code>${escapeHtml(drv.default_folder_id || 'Raíz de Mi Unidad')}</code></div>
                                </div>
                            </div>
                        </div>
                    `;
                } else {
                    if (n.mensaje) {
                        html += `<div class="card border mb-3 shadow-none"><div class="card-body p-3 text-dark">${escapeHtml(n.mensaje)}</div></div>`;
                    }
                    if (n.detalles && Object.keys(n.detalles).length > 0) {
                        html += `
                            <div class="card border mb-0 shadow-none">
                                <div class="card-header bg-light py-2 px-3 fw-bold text-dark">Detalles</div>
                                <div class="table-responsive">
                                    <table class="table table-sm table-striped mb-0">
                                        <tbody>
                                            ${Object.entries(n.detalles).map(([k, v]) => `
                                                <tr>
                                                    <th class="text-muted w-25 text-capitalize">${escapeHtml(k.replace(/_/g, ' '))}</th>
                                                    <td class="fw-semibold text-dark">${escapeHtml(v ?? '—')}</td>
                                                </tr>
                                            `).join('')}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        `;
                    }
                }

                if (n.url) {
                    html += `
                        <div class="mt-3 d-flex justify-content-end">
                            <a href="${escapeHtml(n.url)}" class="btn btn-sm btn-success fw-bold">
                                <i class="ti ti-external-link me-1"></i> Ir al módulo relacionado
                            </a>
                        </div>
                    `;
                }

                content.innerHTML = html;
            })
            .catch(() => {
                loader?.classList.add('d-none');
                content?.classList.remove('d-none');
                content.innerHTML = '<div class="alert alert-danger">Error al conectar con el servidor para obtener el detalle.</div>';
            });
    };

    // Botón Leer
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-leer-notif');
        if (!btn) return;
        e.preventDefault();
        if (btn.dataset.id) {
            window.cargarDetalleNotificacion(btn.dataset.id);
        }
    });

    // Auto-apertura si viene ?ver=<id> desde la campana
    const urlParams = new URLSearchParams(window.location.search);
    const verId = urlParams.get('ver') || urlParams.get('notificacion_id') || urlParams.get('id');
    if (verId) {
        window.cargarDetalleNotificacion(verId);
        urlParams.delete('ver');
        urlParams.delete('notificacion_id');
        urlParams.delete('id');
        const qs = urlParams.toString();
        window.history.replaceState({}, document.title, window.location.pathname + (qs ? `?${qs}` : ''));
    }

    // Marcar individual como leída
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-marcar-leida');
        if (!btn) return;
        e.preventDefault();

        const id = btn.dataset.id;
        btn.disabled = true;

        fetch(`${baseUrl}/${encodeURIComponent(id)}/read`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
            body: JSON.stringify({ _token: csrfToken }),
        })
            .then((r) => r.json())
            .then((res) => {
                const row = document.getElementById(`notif-row-${id}`);
                if (row) {
                    row.classList.remove('is-unread');
                    row.classList.add('is-read');
                    row.querySelector('.badge-notif-nueva')?.remove();
                }
                btn.remove();
                actualizarContadores(res.unread_count ?? 0);
            })
            .catch(() => {
                btn.disabled = false;
            });
    });

    // Marcar todas como leídas
    document.getElementById('btn-marcar-todas-leidas')?.addEventListener('click', function (e) {
        e.preventDefault();
        const btn = this;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Procesando...';

        fetch(markAllUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
            body: JSON.stringify({ _token: csrfToken }),
        })
            .then((r) => r.json())
            .then(() => {
                document.querySelectorAll('.notif-compact-item').forEach((el) => {
                    el.classList.remove('is-unread');
                    el.classList.add('is-read');
                });
                document.querySelectorAll('.badge-notif-nueva, .btn-marcar-leida').forEach((el) => el.remove());
                btn.remove();
                actualizarContadores(0);
                Swal.fire({
                    icon: 'success',
                    title: '¡Listo!',
                    text: 'Todas las notificaciones han sido marcadas como leídas.',
                    timer: 1800,
                    showConfirmButton: false,
                });
            })
            .catch(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="ti ti-checks fs-3"></i> Marcar Todas como Leídas';
            });
    });

    // Eliminar individual (SweetAlert2 estándar verde/rojo)
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-eliminar-notif');
        if (!btn) return;

        const id = btn.dataset.id;
        const row = document.getElementById(`notif-row-${id}`);

        Swal.fire({
            title: '¿Eliminar notificación?',
            text: 'Esta alerta será eliminada de tu bandeja.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#2fb344',
            cancelButtonColor: '#d63939',
            reverseButtons: true,
        }).then((result) => {
            if (!result.isConfirmed) return;

            fetch(`${baseUrl}/${encodeURIComponent(id)}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            })
                .then((r) => r.json())
                .then((res) => {
                    if (row) {
                        row.style.transition = 'opacity 0.2s ease';
                        row.style.opacity = '0';
                        setTimeout(() => {
                            row.remove();
                            if (document.querySelectorAll('.notif-compact-item').length === 0) {
                                window.location.reload();
                            }
                        }, 200);
                    }
                    if (typeof res.total_count !== 'undefined') {
                        currentTotalCount = res.total_count;
                        const pillTodas = document.getElementById('filter-pill-todas');
                        if (pillTodas) pillTodas.textContent = `Todas (${res.total_count})`;
                    }
                    if (typeof res.unread_count !== 'undefined') {
                        actualizarContadores(res.unread_count);
                    }
                    if (res.grupo_counts) {
                        const map = {
                            'filter-pill-respaldo-ok': `<i class="ti ti-database-check text-success"></i> Respaldos OK (${res.grupo_counts.respaldo_exitoso ?? 0})`,
                            'filter-pill-respaldo-err': `<i class="ti ti-database-x text-danger"></i> Respaldos Fallidos (${res.grupo_counts.respaldo_error ?? 0})`,
                            'filter-pill-conexion': `<i class="ti ti-wifi-off text-warning"></i> Conexiones (${res.grupo_counts.conexion ?? 0})`,
                            'filter-pill-drive': `<i class="ti ti-brand-google-drive text-primary"></i> Google Drive (${res.grupo_counts.drive ?? 0})`,
                            'filter-pill-sistema': `<i class="ti ti-bell text-purple"></i> Sistema (${res.grupo_counts.sistema ?? 0})`,
                        };
                        Object.entries(map).forEach(([elId, html]) => {
                            const el = document.getElementById(elId);
                            if (el) el.innerHTML = html;
                        });
                    }
                })
                .catch(() => {
                    Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo eliminar la notificación.', confirmButtonColor: '#2fb344' });
                });
        });
    });

    // Limpiar todo (SweetAlert2 estándar verde/rojo)
    document.getElementById('btn-ios-clear-all')?.addEventListener('click', function () {
        Swal.fire({
            title: '¿Limpiar todas las alertas?',
            text: 'Se eliminarán todas las notificaciones recibidas en tu bandeja.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, limpiar todo',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#2fb344',
            cancelButtonColor: '#d63939',
            reverseButtons: true,
        }).then((res) => {
            if (res.isConfirmed) {
                document.getElementById('form-ios-clear-all')?.submit();
            }
        });
    });
});

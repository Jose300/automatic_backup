(function () {
    'use strict';

    const container = document.querySelector('.app-notifications-container');
    if (!container) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const recentUrl = container.dataset.recentUrl || '';
    const indexUrl = container.dataset.indexUrl || '/notificaciones';
    const markAllUrl = container.dataset.markAllUrl || '';
    const readBaseUrl = container.dataset.readBaseUrl || '/notificaciones';

    let lastUnreadCount = parseInt(container.dataset.initialUnread || '0', 10) || 0;
    let audioCtx = null;

    const iconMap = {
        respaldo_exitoso: {
            label: 'Respaldo Exitoso',
            icon: 'ti-database-check',
            color: '#16a34a',
            bg: '#dcfce7',
            badgeClass: 'bg-green-lt text-green',
        },
        respaldo_error: {
            label: 'Respaldo Fallido',
            icon: 'ti-database-x',
            color: '#dc2626',
            bg: '#fee2e2',
            badgeClass: 'bg-red-lt text-red',
        },
        conexion: {
            label: 'Conexión SSH/BD',
            icon: 'ti-wifi-off',
            color: '#d97706',
            bg: '#fef3c7',
            badgeClass: 'bg-yellow-lt text-yellow',
        },
        drive: {
            label: 'Google Drive',
            icon: 'ti-brand-google-drive',
            color: '#206bc4',
            bg: '#dbeafe',
            badgeClass: 'bg-blue-lt text-blue',
        },
        default: {
            label: 'Sistema',
            icon: 'ti-bell',
            color: '#6366f1',
            bg: '#ede9fe',
            badgeClass: 'bg-purple-lt text-purple',
        },
    };

    function escapeHtml(text) {
        return String(text ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getAudioContext() {
        if (!audioCtx) {
            const AudioContextClass = window.AudioContext || window.webkitAudioContext;
            if (AudioContextClass) {
                audioCtx = new AudioContextClass();
            }
        }
        if (audioCtx && audioCtx.state === 'suspended') {
            audioCtx.resume();
        }
        return audioCtx;
    }

    ['click', 'touchstart', 'keydown'].forEach((evt) => {
        document.addEventListener(evt, () => getAudioContext(), { once: true, passive: true });
    });

    function playNotificationSound() {
        try {
            const ctx = getAudioContext();
            if (!ctx) return;
            const now = ctx.currentTime;

            const osc1 = ctx.createOscillator();
            const gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(659.25, now);
            gain1.gain.setValueAtTime(0.18, now);
            gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.22);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(now);
            osc1.stop(now + 0.22);

            const osc2 = ctx.createOscillator();
            const gain2 = ctx.createGain();
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(880.0, now + 0.1);
            gain2.gain.setValueAtTime(0.22, now + 0.1);
            gain2.gain.exponentialRampToValueAtTime(0.0001, now + 0.65);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(now + 0.1);
            osc2.stop(now + 0.65);
        } catch {
            // Audio autoplay blocked before user interaction
        }
    }

    window.playAppNotificationSound = playNotificationSound;

    window.updateGlobalNotificationBadges = function (count) {
        const unread = parseInt(count, 10) || 0;
        lastUnreadCount = unread;
        const textBadge = unread > 99 ? '99+' : String(unread);

        document.querySelectorAll('.app-sidebar-unread-badge').forEach((badge) => {
            badge.textContent = textBadge;
            badge.classList.toggle('d-none', unread <= 0);
        });

        document.querySelectorAll('.app-bell-badge').forEach((badge) => {
            badge.textContent = textBadge;
            badge.classList.toggle('d-none', unread <= 0);
        });

        document.querySelectorAll('.app-bell-icon').forEach((icon) => {
            icon.classList.toggle('bell-titilar-rojo', unread > 0);
            icon.classList.toggle('text-danger', unread > 0);
            icon.classList.toggle('text-dark', unread <= 0);
        });

        document.querySelectorAll('.app-dropdown-unread-count').forEach((el) => {
            el.textContent = textBadge;
            el.classList.toggle('d-none', unread <= 0);
        });

        document.querySelectorAll('.app-mark-all-read-btn').forEach((btn) => {
            btn.classList.toggle('d-none', unread <= 0);
        });
    };

    function renderEmptyDropdownHtml() {
        return `
            <div class="p-3 text-center text-muted" style="font-size: 0.76rem;">
                <i class="ti ti-bell-check text-success fs-1 d-block mb-1 opacity-75"></i>
                <div class="fw-bold text-dark mb-1">¡Estás al día!</div>
                <span class="text-secondary" style="font-size: 0.72rem;">No tienes notificaciones sin leer</span>
            </div>
        `;
    }

    function renderNotifications(data) {
        const items = data.notifications || [];
        const notifLists = document.querySelectorAll('.app-notifications-list');
        if (!notifLists.length) return;

        let html = '';
        if (items.length === 0) {
            html = renderEmptyDropdownHtml();
        } else {
            items.forEach((n) => {
                const conf = iconMap[n.grupo_clave] || iconMap.default;
                const tipoAlertaTitulo = escapeHtml(n.tipo_alerta || conf.label);

                html += `
                    <div class="border-bottom notif-dropdown-card position-relative is-unread-item d-flex align-items-center justify-content-between"
                         data-id="${escapeHtml(n.id)}"
                         role="button"
                         tabindex="0"
                         title="Ver detalle de esta alerta">
                        <div class="d-flex align-items-start gap-2 flex-grow-1 min-w-0 pe-2">
                            <div class="rounded-2 d-flex align-items-center justify-content-center flex-shrink-0 mt-1"
                                 style="width: 28px; height: 28px; background-color: ${conf.bg}; color: ${conf.color}; font-size: 14px;">
                                <i class="ti ${conf.icon}"></i>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span class="badge ${conf.badgeClass} fw-bold text-uppercase px-1.5 py-0.5" style="font-size: 0.60rem; letter-spacing: 0.3px;">
                                        ${tipoAlertaTitulo}
                                    </span>
                                    <span class="text-muted" style="font-size: 0.66rem;">${escapeHtml(n.fecha_relativa)}</span>
                                </div>
                                <div class="fw-semibold text-dark text-truncate" style="font-size: 0.76rem; line-height: 1.25;" title="${escapeHtml(n.titulo)}">
                                    ${escapeHtml(n.titulo)}
                                </div>
                                <div class="text-secondary text-truncate" style="font-size: 0.70rem; line-height: 1.2;" title="${escapeHtml(n.mensaje)}">
                                    ${escapeHtml(n.mensaje)}
                                </div>
                            </div>
                        </div>
                        <button type="button"
                                class="btn btn-sm btn-icon btn-ghost-success mark-single-read-btn flex-shrink-0 rounded-circle"
                                data-id="${escapeHtml(n.id)}"
                                title="Marcar como leída"
                                style="width: 24px; height: 24px; min-width: 24px; padding: 0;">
                            <i class="ti ti-check" style="font-size: 14px;"></i>
                        </button>
                    </div>
                `;
            });
        }

        notifLists.forEach((list) => {
            list.innerHTML = html;
        });
    }

    function fetchNotifications() {
        if (!recentUrl || document.hidden) return;
        fetch(recentUrl, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then((res) => (res.ok ? res.json() : null))
            .then((data) => {
                if (!data) return;
                const currentUnread = parseInt(data.unread_count, 10) || 0;
                if (currentUnread > lastUnreadCount) {
                    playNotificationSound();
                }
                window.updateGlobalNotificationBadges(currentUnread);
                renderNotifications(data);
            })
            .catch(() => {
                // Silent retry on next poll
            });
    }

    function markAsReadSilently(id) {
        fetch(`${readBaseUrl}/${encodeURIComponent(id)}/read`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
            body: JSON.stringify({ _token: csrfToken }),
        })
            .then((res) => (res.ok ? res.json() : null))
            .then((data) => {
                if (data && typeof data.unread_count !== 'undefined') {
                    window.updateGlobalNotificationBadges(data.unread_count);
                }
            })
            .catch(() => {});
    }

    // Marcar todas como leídas desde dropdown
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.app-mark-all-read-btn');
        if (!btn) return;

        e.preventDefault();
        e.stopPropagation();
        if (btn.disabled) return;

        const allBtns = document.querySelectorAll('.app-mark-all-read-btn');
        allBtns.forEach((b) => {
            b.disabled = true;
            b.innerHTML = '<span class="spinner-border spinner-border-sm me-1" style="width: 10px; height: 10px;"></span> Marcando...';
        });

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
            .then((res) => (res.ok ? res.json() : null))
            .then(() => {
                window.updateGlobalNotificationBadges(0);
                document.querySelectorAll('.app-notifications-list').forEach((list) => {
                    list.innerHTML = renderEmptyDropdownHtml();
                });
                allBtns.forEach((b) => {
                    b.classList.add('d-none');
                    b.disabled = false;
                    b.innerHTML = '<i class="ti ti-checks me-1"></i> Marcar todas';
                });

                if (window.location.pathname.includes('/notificaciones')) {
                    document.querySelectorAll('.notif-compact-item').forEach((el) => {
                        el.classList.remove('is-unread');
                        el.classList.add('is-read');
                    });
                    document.querySelectorAll('.badge-notif-nueva, .btn-marcar-leida, #btn-marcar-todas-leidas').forEach((el) => el.remove());
                    if (typeof window.actualizarContadoresNotificaciones === 'function') {
                        window.actualizarContadoresNotificaciones(0);
                    }
                }
            })
            .catch(() => {
                allBtns.forEach((b) => {
                    b.disabled = false;
                    b.innerHTML = '<i class="ti ti-checks me-1"></i> Marcar todas';
                });
            });
    });

    // Marcar individual como leída desde dropdown
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.mark-single-read-btn');
        if (!btn) return;

        e.preventDefault();
        e.stopPropagation();
        const notifId = btn.dataset.id;
        if (!notifId) return;

        document.querySelectorAll(`.notif-dropdown-card[data-id="${notifId}"]`).forEach((card) => {
            card.style.transition = 'all 0.2s ease';
            card.style.opacity = '0';
            card.style.transform = 'translateX(20px)';
            setTimeout(() => {
                const list = card.closest('.app-notifications-list');
                card.remove();
                if (list && list.querySelectorAll('.notif-dropdown-card').length === 0) {
                    list.innerHTML = renderEmptyDropdownHtml();
                    document.querySelectorAll('.app-mark-all-read-btn').forEach((b) => b.classList.add('d-none'));
                }
            }, 200);
        });

        markAsReadSilently(notifId);
    });

    // Clic en item del dropdown para abrir detalle
    document.addEventListener('click', function (e) {
        const card = e.target.closest('.notif-dropdown-card');
        if (!card || e.target.closest('.mark-single-read-btn')) return;

        const notifId = card.dataset.id;
        if (!notifId) return;

        markAsReadSilently(notifId);

        document.querySelectorAll('.app-notifications-container .dropdown-menu.show').forEach((m) => {
            m.classList.remove('show');
            m.closest('.app-notifications-container')?.classList.remove('show');
        });

        if (window.location.pathname.endsWith('/notificaciones') && typeof window.cargarDetalleNotificacion === 'function') {
            window.cargarDetalleNotificacion(notifId);
        } else {
            window.location.href = `${indexUrl}?ver=${encodeURIComponent(notifId)}`;
        }
    });

    // Toggle dropdown de campana
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.app-bell-btn');
        if (btn) {
            e.preventDefault();
            e.stopPropagation();

            const wrap = btn.closest('.app-notifications-container');
            const menu = wrap?.querySelector('.app-notifications-dropdown');
            if (!menu) return;

            const isShown = menu.classList.contains('show');
            document.querySelectorAll('.app-notifications-container .dropdown-menu.show').forEach((m) => {
                if (m !== menu) {
                    m.classList.remove('show');
                    m.closest('.app-notifications-container')?.classList.remove('show');
                }
            });

            if (!isShown) {
                menu.classList.add('show');
                wrap.classList.add('show');
                btn.setAttribute('aria-expanded', 'true');
                fetchNotifications();
            } else {
                menu.classList.remove('show');
                wrap.classList.remove('show');
                btn.setAttribute('aria-expanded', 'false');
            }
            return;
        }

        if (!e.target.closest('.app-notifications-container')) {
            document.querySelectorAll('.app-notifications-container .dropdown-menu.show').forEach((menu) => {
                menu.classList.remove('show');
                menu.closest('.app-notifications-container')?.classList.remove('show');
                menu.closest('.app-notifications-container')?.querySelector('.app-bell-btn')?.setAttribute('aria-expanded', 'false');
            });
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.app-notifications-container .dropdown-menu.show').forEach((menu) => {
                menu.classList.remove('show');
                menu.closest('.app-notifications-container')?.classList.remove('show');
                menu.closest('.app-notifications-container')?.querySelector('.app-bell-btn')?.setAttribute('aria-expanded', 'false');
            });
        }
    });

    // Inicializar
    window.updateGlobalNotificationBadges(lastUnreadCount);
    fetchNotifications();
    setInterval(fetchNotifications, 20000);
})();

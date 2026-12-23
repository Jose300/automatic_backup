@php
    $unreadAlertsCount = $unreadAlertsCount ?? (auth()->check() ? auth()->user()->unreadNotifications()->count() : 0);
    $compact = $compact ?? false;
@endphp

<!-- Componente de Campana de Notificaciones (Header In-App) -->
<div class="nav-item dropdown {{ $compact ? 'me-1' : 'me-3' }} app-notifications-container position-relative"
     data-recent-url="{{ route('notificaciones.recent') }}"
     data-index-url="{{ route('notificaciones.index') }}"
     data-mark-all-url="{{ route('notificaciones.mark-all-read') }}"
     data-read-base-url="{{ url('/notificaciones') }}"
     data-initial-unread="{{ $unreadAlertsCount }}">
    <button type="button"
            class="nav-link px-2 py-1 text-secondary app-bell-btn position-relative d-inline-flex align-items-center justify-content-center rounded-2 border-0 bg-transparent"
            aria-expanded="false"
            aria-label="Mostrar notificaciones"
            style="min-width: 38px; min-height: 38px;">
        <i class="ti ti-bell fs-2 app-bell-icon {{ $unreadAlertsCount > 0 ? 'bell-titilar-rojo text-danger' : 'text-dark' }}"></i>
        <span class="badge bg-danger text-white rounded-pill position-absolute app-bell-badge {{ $unreadAlertsCount > 0 ? '' : 'd-none' }}"
              style="top: 2px; right: 2px; font-size: 0.62rem; padding: 2px 5px; min-width: 16px; line-height: 1; font-weight: 700; box-shadow: 0 0 0 2px #fff;">
            {{ $unreadAlertsCount > 99 ? '99+' : $unreadAlertsCount }}
        </span>
    </button>

    <!-- Dropdown de Alertas No Leídas -->
    <div class="dropdown-menu dropdown-menu-arrow dropdown-menu-end shadow-lg p-0 border app-notifications-dropdown">
        <div class="card border-0 mb-0 shadow-none">
            <div class="card-header d-flex justify-content-between align-items-center py-2 px-3 bg-light border-bottom">
                <div class="d-flex align-items-center">
                    <i class="ti ti-bell-ringing text-primary me-2" style="font-size: 16px;"></i>
                    <span class="fw-bold text-dark m-0" style="font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.5px;">No Leídas</span>
                    <span class="badge bg-danger text-white fw-bold app-dropdown-unread-count ms-2 {{ $unreadAlertsCount > 0 ? '' : 'd-none' }}" style="font-size: 0.62rem; padding: 2px 6px; border-radius: 12px;">
                        {{ $unreadAlertsCount }}
                    </span>
                </div>
                <div>
                    <button type="button" class="btn btn-sm btn-outline-primary px-2 py-0.5 fw-semibold app-mark-all-read-btn {{ $unreadAlertsCount > 0 ? '' : 'd-none' }}" title="Marcar todas como leídas" style="font-size: 0.68rem;">
                        <i class="ti ti-checks me-1"></i> Marcar todas
                    </button>
                </div>
            </div>

            <div class="list-group list-group-flush overflow-auto app-notifications-list" style="max-height: 360px;">
                <div class="p-3 text-center text-secondary small">
                    <div class="spinner-border spinner-border-sm text-primary mb-1" role="status" style="width: 14px; height: 14px;"></div>
                    <div>Cargando notificaciones...</div>
                </div>
            </div>

            <div class="card-footer py-2 px-3 bg-light text-center border-top">
                <a href="{{ route('notificaciones.index') }}" class="btn btn-sm btn-link text-primary fw-bold text-decoration-none p-0 w-100 d-flex align-items-center justify-content-center gap-1" style="font-size: 0.76rem;">
                    <span>Ir al Centro de Notificaciones</span> <i class="ti ti-arrow-right" style="font-size: 13px;"></i>
                </a>
            </div>
        </div>
    </div>
</div>

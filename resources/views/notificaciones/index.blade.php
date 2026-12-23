@extends('layouts.app')

@section('title', 'Centro de Notificaciones')

@section('content')
<div class="ios-notif-stage"
     id="notif-center-root"
     data-total-count="{{ $totalCount }}"
     data-unread-count="{{ $unreadCount }}"
     data-mark-all-url="{{ route('notificaciones.mark-all-read') }}"
     data-clear-all-url="{{ route('notificaciones.clear-all') }}"
     data-base-url="{{ url('/notificaciones') }}">

    <!-- Encabezado Unificado: Centro de Notificaciones -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="page-title d-flex align-items-center gap-2 m-0 fs-1 text-dark fw-bold">
                <i class="ti ti-bell-ringing text-warning fs-1"></i>
                Centro de Notificaciones
                <span id="header-unread-badge" class="badge bg-danger rounded-pill ms-1 text-white {{ $unreadCount > 0 ? '' : 'd-none' }}" style="font-size: 0.72rem; padding: 3px 9px;">
                    {{ $unreadCount }} no leídas
                </span>
            </h2>
            <div class="text-secondary small mt-1">
                Bandeja de alertas de respaldos, conexiones SSH/BD, Google Drive y eventos del sistema.
            </div>
        </div>

        <!-- Acciones en la Cabecera -->
        <div class="d-flex flex-wrap align-items-center gap-2">
            <form action="{{ route('notificaciones.simulate') }}" method="POST" class="d-inline m-0">
                @csrf
                <button type="submit" class="btn btn-sm btn-success fw-bold shadow-xs d-flex align-items-center gap-1" title="Enviar una notificación de prueba">
                    <i class="ti ti-bell-plus fs-3"></i> Probar Alerta
                </button>
            </form>

            @if($unreadCount > 0)
            <button type="button" class="btn btn-sm btn-outline-primary fw-bold shadow-xs d-flex align-items-center gap-1" id="btn-marcar-todas-leidas">
                <i class="ti ti-checks fs-3"></i> Marcar Todas como Leídas
            </button>
            @endif

            @if($totalCount > 0)
            <button type="button" class="btn btn-sm btn-danger fw-bold shadow-xs d-flex align-items-center gap-1" id="btn-ios-clear-all" title="Limpiar todas las notificaciones">
                <i class="ti ti-trash fs-3"></i> Limpiar Todo
            </button>
            <form id="form-ios-clear-all" action="{{ route('notificaciones.clear-all') }}" method="POST" class="d-none">
                @csrf
            </form>
            @endif
        </div>
    </div>

    <!-- FRANJA DE TIPOS DE NOTIFICACIONES Y FILTROS (#E8F2FC) -->
    <div class="ios-notif-filter-strip">
        <a href="{{ route('notificaciones.index', ['filtro' => 'no_leidas']) }}"
           class="ios-filter-pill {{ empty($grupo) && $filtro === 'no_leidas' ? 'active' : '' }}" id="filter-pill-no-leidas">
            No Leídas ({{ $unreadCount }})
        </a>
        <a href="{{ route('notificaciones.index', ['filtro' => 'leidas']) }}"
           class="ios-filter-pill {{ empty($grupo) && $filtro === 'leidas' ? 'active' : '' }}" id="filter-pill-leidas">
            Leídas ({{ $readCount }})
        </a>

        <span class="d-none d-sm-inline align-self-center px-1" style="color: #b8cde6;">|</span>

        <a href="{{ route('notificaciones.index', ['grupo' => 'respaldo_exitoso']) }}"
           class="ios-filter-pill {{ $grupo === 'respaldo_exitoso' ? 'active' : '' }}" id="filter-pill-respaldo-ok">
            <i class="ti ti-database-check text-success"></i> Respaldos OK ({{ $grupoCounts['respaldo_exitoso'] ?? 0 }})
        </a>
        <a href="{{ route('notificaciones.index', ['grupo' => 'respaldo_error']) }}"
           class="ios-filter-pill {{ $grupo === 'respaldo_error' ? 'active' : '' }}" id="filter-pill-respaldo-err">
            <i class="ti ti-database-x text-danger"></i> Respaldos Fallidos ({{ $grupoCounts['respaldo_error'] ?? 0 }})
        </a>
        <a href="{{ route('notificaciones.index', ['grupo' => 'conexion']) }}"
           class="ios-filter-pill {{ $grupo === 'conexion' ? 'active' : '' }}" id="filter-pill-conexion">
            <i class="ti ti-wifi-off text-warning"></i> Conexiones ({{ $grupoCounts['conexion'] ?? 0 }})
        </a>
        <a href="{{ route('notificaciones.index', ['grupo' => 'drive']) }}"
           class="ios-filter-pill {{ $grupo === 'drive' ? 'active' : '' }}" id="filter-pill-drive">
            <i class="ti ti-brand-google-drive text-primary"></i> Google Drive ({{ $grupoCounts['drive'] ?? 0 }})
        </a>
        <a href="{{ route('notificaciones.index', ['grupo' => 'sistema']) }}"
           class="ios-filter-pill {{ $grupo === 'sistema' ? 'active' : '' }}" id="filter-pill-sistema">
            <i class="ti ti-bell text-purple"></i> Sistema ({{ $grupoCounts['sistema'] ?? 0 }})
        </a>

        <span class="d-none d-sm-inline align-self-center px-1" style="color: #b8cde6;">|</span>

        <a href="{{ route('notificaciones.index', ['filtro' => 'todas']) }}"
           class="ios-filter-pill {{ empty($grupo) && $filtro === 'todas' ? 'active' : '' }}" id="filter-pill-todas">
            Todas ({{ $totalCount }})
        </a>

        @if(!empty($grupo) || request()->filled('filtro'))
        <a href="{{ route('notificaciones.index') }}" class="ios-filter-pill is-reset ms-auto fw-bold" title="Restablecer Filtros">
            <i class="ti ti-x"></i> Restablecer
        </a>
        @endif
    </div>

    <!-- LISTADO COMPACTO DE NOTIFICACIONES -->
    <div class="notif-compact-list" id="notif-list-container">
        @forelse($notificaciones as $n)
        @php
            $data = $n->data;
            $isUnread = is_null($n->read_at);
            $grupoClave = $data['grupo_clave'] ?? 'sistema';

            $iconConfig = match($grupoClave) {
                'respaldo_exitoso' => ['bg' => '#2fb344', 'icon' => 'ti-database-check', 'badge' => 'bg-green-lt text-green'],
                'respaldo_error' => ['bg' => '#d63939', 'icon' => 'ti-database-x', 'badge' => 'bg-red-lt text-red'],
                'conexion' => ['bg' => '#f59f00', 'icon' => 'ti-wifi-off', 'badge' => 'bg-yellow-lt text-yellow'],
                'drive' => ['bg' => '#206bc4', 'icon' => 'ti-brand-google-drive', 'badge' => 'bg-blue-lt text-blue'],
                default => ['bg' => '#6366f1', 'icon' => 'ti-bell', 'badge' => 'bg-purple-lt text-purple']
            };
        @endphp

        <div class="notif-compact-item {{ $isUnread ? 'is-unread' : 'is-read' }}" id="notif-row-{{ $n->id }}" data-id="{{ $n->id }}">
            <!-- Ícono Squircle Compacto -->
            <div class="notif-compact-icon" style="background-color: {{ $iconConfig['bg'] }};">
                <i class="ti {{ $iconConfig['icon'] }}"></i>
            </div>

            <!-- Información Central Compacta -->
            <div class="notif-compact-info">
                <div class="notif-compact-meta">
                    <span class="badge {{ $iconConfig['badge'] }} py-0.5 px-1.5 fw-bold" style="font-size: 0.72rem;">
                        {{ $data['grupo_nombre'] ?? 'Notificación' }}
                    </span>
                    <span class="text-muted" style="font-size: 0.75rem;">•</span>
                    <span class="text-muted font-monospace" style="font-size: 0.76rem;" title="{{ $n->created_at->format('d/m/Y H:i') }}">
                        {{ $n->created_at->locale('es')->diffForHumans() }}
                    </span>
                    @if($isUnread)
                    <span class="badge bg-danger text-white fw-bold ms-1 badge-notif-nueva" style="font-size: 0.66rem; padding: 1px 6px;">
                        Nueva
                    </span>
                    @endif
                </div>
                <div class="d-flex align-items-center flex-wrap gap-1">
                    <span class="notif-compact-title">{{ $data['titulo'] ?? 'Alerta del Sistema' }}:</span>
                    <span class="notif-compact-msg text-secondary">{{ $data['mensaje'] ?? '' }}</span>
                </div>
            </div>

            <!-- Botones de Acción -->
            <div class="notif-compact-actions">
                <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1 btn-leer-notif shadow-xs px-2.5 py-1"
                        data-id="{{ $n->id }}"
                        title="Leer notificación y ver detalle">
                    <i class="ti ti-eye fs-3"></i>
                    <span class="d-none d-sm-inline">Leer</span>
                </button>

                @if($isUnread)
                <button type="button" class="btn btn-sm btn-icon btn-success btn-marcar-leida shadow-xs btn-check-{{ $n->id }}"
                        data-id="{{ $n->id }}"
                        title="Marcar como leída"
                        aria-label="Marcar como leída">
                    <i class="ti ti-check fs-3"></i>
                </button>
                @endif

                <button type="button" class="btn btn-sm btn-icon btn-danger btn-eliminar-notif shadow-xs"
                        data-id="{{ $n->id }}"
                        title="Eliminar alerta de la bandeja"
                        aria-label="Eliminar notificación">
                    <i class="ti ti-trash fs-3"></i>
                </button>
            </div>
        </div>
        @empty
        <div class="ios-notif-empty py-5 text-center">
            <i class="ti ti-bell-off d-block mb-2 opacity-50 text-secondary" style="font-size: 2.8rem;"></i>
            <h4 class="fw-bold text-dark mb-1 fs-3">Sin Notificaciones</h4>
            <p class="small text-secondary mb-0">No hay alertas en esta bandeja actualmente.</p>
        </div>
        @endforelse
    </div>

    <!-- Paginación -->
    @if($notificaciones->hasPages())
    <div class="pt-3 border-top mt-3 d-flex justify-content-center">
        {{ $notificaciones->links() }}
    </div>
    @endif
</div>

<!-- MODAL PARA LEER NOTIFICACIÓN Y VER DETALLE -->
<div class="modal modal-blur fade" id="modal-detalle-notificacion" tabindex="-1" role="dialog" aria-labelledby="modal-notif-titulo" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3 border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <div id="modal-notif-icon-wrap" class="notif-compact-icon" style="background-color: #206bc4;">
                        <i id="modal-notif-icon" class="ti ti-bell fs-2"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <span id="modal-notif-grupo" class="badge bg-primary-lt fw-bold"></span>
                            <span id="modal-notif-fecha" class="text-muted small font-monospace"></span>
                        </div>
                        <h4 class="modal-title fw-bold text-dark mb-0" id="modal-notif-titulo">Detalle de la Notificación</h4>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body p-4" id="modal-notif-body">
                <div class="text-center py-5" id="modal-notif-loader">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="text-muted small">Cargando detalle de la operación...</div>
                </div>
                <div id="modal-notif-content" class="d-none"></div>
            </div>

            <div class="modal-footer bg-light py-2 border-top d-flex justify-content-between align-items-center">
                <div class="text-muted small">
                    <i class="ti ti-check text-success me-1"></i> Notificación marcada como <b>Leída</b>
                </div>
                <button type="button" class="btn btn-danger fw-bold px-3 shadow-xs" data-bs-dismiss="modal">
                    <i class="ti ti-x me-1"></i> CERRAR
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('js')
<script src="{{ asset('js/notifications-center.js') }}?v={{ filemtime(public_path('js/notifications-center.js')) }}"></script>
@endpush

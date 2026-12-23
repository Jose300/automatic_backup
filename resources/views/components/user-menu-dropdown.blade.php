@php
    $showText = $showText ?? true;
    $user = auth()->user();
    $roleName = $user?->getRoleNames()->first() ?? 'Usuario';
@endphp

<div class="nav-item dropdown">
    <a href="#" class="nav-link d-flex align-items-center lh-1 text-reset p-0" data-bs-toggle="dropdown" aria-label="Abrir menú de usuario" aria-expanded="false">
        @if($showText)
            <div class="d-none d-md-block pe-2 text-end">
                <div class="fw-bold text-uppercase">{{ $user->short_name }}</div>
                <div class="mt-1 small text-uppercase text-info fw-bold" style="font-size: 0.65rem;">
                    {{ $roleName }}
                </div>
            </div>
        @endif
        <span class="avatar avatar-sm rounded-circle fw-bold text-info border border-info border-2 bg-white"
              style="font-size: 0.7rem;">
            {{ $user->initials }}
        </span>
    </a>
    <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow shadow-sm border-0 p-3" style="min-width: 210px;">
        <div class="text-center mb-3">
            <div class="fw-bold fs-3">{{ $user->name }}</div>
            <div class="text-secondary small text-break">{{ $user->email }}</div>
            <div class="mt-2 text-uppercase text-secondary fw-bold" style="font-size: 0.7rem; letter-spacing: 0.05em;">
                ROLE: {{ $user->getRoleNames()->first() ?? 'ADMINISTRADOR' }}
            </div>
        </div>
        <div class="dropdown-divider"></div>
        <a href="{{ route('perfil.index') }}" class="dropdown-item py-2">
            <i class="ti ti-user text-primary me-2 fs-2"></i>
            <span class="fs-3">Mi Perfil</span>
        </a>
        <div class="dropdown-divider"></div>
        <form action="{{ route('logout') }}" method="post">
            @csrf
            <button type="submit" class="dropdown-item py-2">
                <i class="ti ti-power text-danger me-2 fs-2"></i>
                <span class="fs-3">Cerrar Sesión</span>
            </button>
        </form>
    </div>
</div>

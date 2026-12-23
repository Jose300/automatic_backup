@extends('layouts.app')

@section('title', 'Inicio')

@php
    $appName = setting('app_name', config('app.name', 'Automatic_Backup'));

    $engines = [
        ['name' => 'MySQL', 'color' => 'bg-blue-lt text-blue'],
        ['name' => 'PostgreSQL', 'color' => 'bg-indigo-lt text-indigo'],
        ['name' => 'SQL Server', 'color' => 'bg-red-lt text-red'],
        ['name' => 'MariaDB', 'color' => 'bg-azure-lt text-azure'],
        ['name' => 'MongoDB', 'color' => 'bg-green-lt text-green'],
        ['name' => 'SQLite', 'color' => 'bg-cyan-lt text-cyan'],
        ['name' => 'Oracle', 'color' => 'bg-orange-lt text-orange'],
    ];
@endphp

@push('css')
<style>
    .backup-description-card {
        border-radius: 14px;
        background: #ffffff;
    }
    .dashboard-kpi-card {
        border-radius: 14px;
        position: relative;
        overflow: hidden;
        color: #ffffff !important;
        transition: transform 0.18s ease, box-shadow 0.2s ease, filter 0.18s ease;
    }
    .dashboard-kpi-card::after {
        content: "";
        position: absolute;
        inset-inline-end: -22px;
        inset-block-start: -22px;
        inline-size: 92px;
        block-size: 92px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.14);
        pointer-events: none;
    }
    .dashboard-kpi-card:hover {
        transform: translateY(-3px);
        filter: brightness(1.03);
    }
    .dashboard-kpi-card .kpi-icon {
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
        backdrop-filter: blur(4px);
        border: 1px solid rgba(255, 255, 255, 0.25);
    }
    .dashboard-kpi-card .kpi-label {
        color: rgba(255, 255, 255, 0.9);
        letter-spacing: 0.04em;
    }
    .dashboard-kpi-card .kpi-value {
        color: #ffffff;
    }
    .kpi-gradient-blue {
        background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%);
        box-shadow: 0 8px 20px rgba(37, 99, 235, 0.28) !important;
    }
    .kpi-gradient-purple {
        background: linear-gradient(135deg, #7c3aed 0%, #a855f7 100%);
        box-shadow: 0 8px 20px rgba(124, 58, 237, 0.28) !important;
    }
    .kpi-gradient-green {
        background: linear-gradient(135deg, #16a34a 0%, #059669 100%);
        box-shadow: 0 8px 20px rgba(22, 163, 74, 0.28) !important;
    }
    .kpi-gradient-orange {
        background: linear-gradient(135deg, #f59e0b 0%, #ea580c 100%);
        box-shadow: 0 8px 20px rgba(234, 88, 12, 0.28) !important;
    }
    .kpi-gradient-red {
        background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
        box-shadow: 0 8px 20px rgba(220, 38, 38, 0.3) !important;
    }

    /* Fila inferior: 4 tarjetas a la izquierda + logotipo de motores a la derecha en la misma línea */
    .backup-bottom-row {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr)) minmax(280px, 1.9fr);
        gap: 0.85rem;
        align-items: stretch;
    }

    .pillar-card {
        border-radius: 12px;
        transition: transform 0.18s ease, box-shadow 0.18s ease;
    }
    .pillar-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08) !important;
    }

    .backup-logo-card {
        border-radius: 12px;
        background: linear-gradient(145deg, #ffffff 0%, #f4f8ff 100%);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding-block: 1.25rem;
        padding-inline: 1.25rem;
        gap: 0.75rem;
    }
    .backup-logo-frame {
        background: #ffffff;
        border: 1px solid rgba(15, 23, 42, 0.08);
        border-radius: 12px;
        padding: 0.85rem;
        box-shadow: 0 6px 20px rgba(15, 23, 42, 0.06);
        inline-size: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .backup-logo-image {
        display: block;
        inline-size: 100%;
        block-size: auto;
        max-block-size: 240px;
        object-fit: contain;
    }

    @media (max-width: 1199.98px) {
        .backup-bottom-row {
            grid-template-columns: repeat(4, minmax(0, 1fr)) minmax(240px, 1.75fr);
            gap: 0.75rem;
        }
    }

    @media (max-width: 991.98px) {
        .backup-bottom-row {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .backup-logo-card {
            grid-column: 1 / -1;
        }
    }

    @media (max-width: 575.98px) {
        .backup-bottom-row {
            grid-template-columns: 1fr;
        }
    }
</style>
@endpush

@section('content')
<div class="d-flex flex-column gap-4">
    {{-- 1. TARJETAS KPI DE RESPALDOS Y GOOGLE DRIVE --}}
    @php
        $kpiStats = $stats ?? [
            'total_projects' => 0,
            'active_schedules' => 0,
            'drive_connected' => 0,
            'backups_success_24h' => 0,
            'backups_failed_24h' => 0,
        ];
    @endphp
    <div class="row row-cards">
        <div class="col-sm-6 col-lg-3">
            <a href="{{ route('respaldos.index') }}" class="card border-0 dashboard-kpi-card kpi-gradient-blue text-decoration-none">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <span class="avatar rounded-3 kpi-icon me-3">
                            <i class="ti ti-server-2 fs-2"></i>
                        </span>
                        <div>
                            <div class="small text-uppercase fw-bold kpi-label">Proyectos</div>
                            <div class="h2 mb-0 fw-bold kpi-value">{{ $kpiStats['total_projects'] }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-lg-3">
            <a href="{{ route('respaldos.index', ['tab' => 'programacion']) }}" class="card border-0 dashboard-kpi-card kpi-gradient-purple text-decoration-none">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <span class="avatar rounded-3 kpi-icon me-3">
                            <i class="ti ti-clock-check fs-2"></i>
                        </span>
                        <div>
                            <div class="small text-uppercase fw-bold kpi-label">Tareas Programadas</div>
                            <div class="h2 mb-0 fw-bold kpi-value">{{ $kpiStats['active_schedules'] }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-lg-3">
            <a href="{{ route('drive.index') }}" class="card border-0 dashboard-kpi-card kpi-gradient-green text-decoration-none">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <span class="avatar rounded-3 kpi-icon me-3">
                            <i class="ti ti-brand-google-drive fs-2"></i>
                        </span>
                        <div>
                            <div class="small text-uppercase fw-bold kpi-label">Cuentas Drive Activas</div>
                            <div class="h2 mb-0 fw-bold kpi-value">{{ $kpiStats['drive_connected'] }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-lg-3">
            <a href="{{ route('respaldos.index', ['tab' => 'historial']) }}" class="card border-0 dashboard-kpi-card {{ $kpiStats['backups_failed_24h'] > 0 ? 'kpi-gradient-red' : 'kpi-gradient-orange' }} text-decoration-none">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <span class="avatar rounded-3 kpi-icon me-3">
                            <i class="ti {{ $kpiStats['backups_failed_24h'] > 0 ? 'ti-alert-triangle' : 'ti-shield-check' }} fs-2"></i>
                        </span>
                        <div>
                            <div class="small text-uppercase fw-bold kpi-label">Últimas 24h</div>
                            <div class="h3 mb-0 fw-bold kpi-value">
                                <span>{{ $kpiStats['backups_success_24h'] }} OK</span>
                                <span class="mx-1" style="opacity: 0.7;">/</span>
                                <span>{{ $kpiStats['backups_failed_24h'] }} Err</span>
                            </div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    </div>

    {{-- 2. DESCRIPCIÓN DEL SISTEMA A LO LARGO --}}
    <div class="card border-0 shadow-sm backup-description-card">
        <div class="card-body p-4 p-xl-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <span class="badge bg-blue-lt text-blue fw-bold px-3 py-2" style="font-size: 0.74rem; letter-spacing: 0.05em;">
                    <i class="ti ti-database-export me-1"></i> SISTEMA CENTRALIZADO DE RESPALDOS
                </span>
            </div>

            <h1 class="fw-bold mb-2" style="font-size: clamp(1.45rem, 2.2vw, 1.95rem); line-height: 1.25; letter-spacing: -0.02em;">
                ¡Bienvenido de nuevo, {{ auth()->user()->name }}!
            </h1>

            <p class="text-dark mb-2" style="font-size: 0.98rem; line-height: 1.65;">
                <strong>{{ $appName }}</strong> es la plataforma centralizada diseñada para automatizar, organizar y resguardar las copias de seguridad de las bases de datos de <strong>todos los sistemas que administras</strong> desde un único punto de control.
            </p>

            <p class="text-secondary mb-3" style="font-size: 0.93rem; line-height: 1.65;">
                Permite garantizar la continuidad operativa y la integridad de la información crítica en entornos multimotor, integrando respaldos programados, control de accesos por roles y permisos, monitoreo de sesiones y trazabilidad completa de cada operación ejecutada en la infraestructura.
            </p>

            <div class="d-flex flex-wrap align-items-center gap-2 pt-1">
                <span class="text-secondary text-uppercase fw-bold me-1" style="font-size: 0.72rem; letter-spacing: 0.06em;">
                    <i class="ti ti-server-2 me-1 text-primary"></i> Motores contemplados:
                </span>
                @foreach($engines as $engine)
                    <span class="badge {{ $engine['color'] }} fw-semibold px-2 py-1" style="font-size: 0.76rem;">
                        {{ $engine['name'] }}
                    </span>
                @endforeach
            </div>
        </div>
    </div>

    {{-- 2. FILA INFERIOR: 4 TARJETAS A LA IZQUIERDA + IMAGEN DE MOTORES A LA DERECHA EN LA MISMA LÍNEA --}}
    <div class="backup-bottom-row">
        <div class="card border-0 shadow-sm pillar-card h-100">
            <div class="card-body p-3 d-flex flex-column">
                <span class="avatar avatar-md rounded-3 bg-blue-lt text-blue mb-3">
                    <i class="ti ti-database-cog fs-2"></i>
                </span>
                <h3 class="card-title fw-bold mb-2" style="font-size: 0.95rem;">Cobertura Multimotor</h3>
                <p class="text-secondary small mb-0" style="line-height: 1.55;">
                    Resguardo unificado para bases de datos relacionales y NoSQL de todos tus sistemas administrados.
                </p>
            </div>
        </div>

        <div class="card border-0 shadow-sm pillar-card h-100">
            <div class="card-body p-3 d-flex flex-column">
                <span class="avatar avatar-md rounded-3 bg-green-lt text-green mb-3">
                    <i class="ti ti-clock-check fs-2"></i>
                </span>
                <h3 class="card-title fw-bold mb-2" style="font-size: 0.95rem;">Respaldo Automatizado</h3>
                <p class="text-secondary small mb-0" style="line-height: 1.55;">
                    Ejecución periódica y centralizada de copias de seguridad para asegurar continuidad operativa.
                </p>
            </div>
        </div>

        <div class="card border-0 shadow-sm pillar-card h-100">
            <div class="card-body p-3 d-flex flex-column">
                <span class="avatar avatar-md rounded-3 bg-purple-lt text-purple mb-3">
                    <i class="ti ti-shield-lock fs-2"></i>
                </span>
                <h3 class="card-title fw-bold mb-2" style="font-size: 0.95rem;">Seguridad y Roles</h3>
                <p class="text-secondary small mb-0" style="line-height: 1.55;">
                    Control granular de usuarios, roles, permisos y sesiones activas para proteger tu infraestructura.
                </p>
            </div>
        </div>

        <div class="card border-0 shadow-sm pillar-card h-100">
            <div class="card-body p-3 d-flex flex-column">
                <span class="avatar avatar-md rounded-3 bg-orange-lt text-orange mb-3">
                    <i class="ti ti-file-analytics fs-2"></i>
                </span>
                <h3 class="card-title fw-bold mb-2" style="font-size: 0.95rem;">Auditoría y Trazabilidad</h3>
                <p class="text-secondary small mb-0" style="line-height: 1.55;">
                    Registro detallado de eventos y módulo independiente de log de errores para diagnóstico ágil.
                </p>
            </div>
        </div>

        <div class="card border-0 shadow-sm backup-logo-card h-100">
            <div class="backup-logo-frame">
                <img src="{{ asset('images/db-engines-hero.jpg') }}"
                     alt="Motores de bases de datos respaldados: MySQL, PostgreSQL, Microsoft SQL Server, MariaDB, MongoDB, SQLite y Oracle"
                     class="backup-logo-image"
                     loading="eager">
            </div>
            <div class="text-secondary small text-center fw-medium" style="font-size: 0.76rem; line-height: 1.35;">
                <i class="ti ti-shield-check text-success me-1"></i>
                Motores respaldados en la infraestructura
            </div>
        </div>
    </div>
</div>
@endsection

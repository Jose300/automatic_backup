@extends('layouts.app')

@section('title', 'Respaldos de Bases de Datos')

@push('css')
<style>
    .backup-tabs-scroller {
        display: flex;
        flex-wrap: nowrap;
        overflow-x: auto;
        scrollbar-width: thin;
        border-block-end: 1px solid rgba(15, 23, 42, 0.08);
        gap: 0.25rem;
    }
    .backup-tabs-scroller .nav-link {
        flex: 0 0 auto;
        position: relative;
        border: 0 !important;
        border-radius: 0 !important;
        padding: 0.85rem 1.15rem;
        color: #64748b;
        font-weight: 600;
        background: transparent;
        white-space: nowrap;
    }
    .backup-tabs-scroller .nav-link[aria-selected="true"],
    .backup-tabs-scroller .nav-link.active {
        color: #206bc4;
        background: transparent;
    }
    .backup-tabs-scroller .nav-link[aria-selected="true"]::after,
    .backup-tabs-scroller .nav-link.active::after {
        content: "";
        position: absolute;
        inset-inline: 0;
        inset-block-end: 0;
        border-block-end: 3px solid #206bc4;
    }
    .backup-fieldset {
        border: 1px solid rgba(15, 23, 42, 0.1);
        border-radius: 10px;
        padding: 0.8rem 1rem;
        margin-block-end: 0.85rem;
        background: #fafbfd;
    }
    .backup-fieldset legend {
        float: none;
        width: auto;
        padding-inline: 0.5rem;
        margin-block-end: 0.4rem;
        font-size: 0.78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #206bc4;
    }
    .backup-project-modal {
        max-width: 840px;
    }
    .modal-dialog-scrollable .modal-content > form.backup-modal-form {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
        min-height: 0;
        overflow: hidden;
    }
    .modal-dialog-scrollable .modal-content > form.backup-modal-form > .modal-body {
        flex: 1 1 auto;
        overflow-y: auto;
        min-height: 0;
        max-height: calc(100vh - 180px);
    }
    .modal-dialog-scrollable .modal-content > form.backup-modal-form > .modal-footer {
        flex-shrink: 0;
    }
    .diagnostic-step {
        border: 1px solid rgba(15, 23, 42, 0.08);
        border-radius: 8px;
        padding: 0.75rem 0.9rem;
        background: #ffffff;
    }
    .diagnostic-step.step-ok {
        border-inline-start: 4px solid #2fb344;
    }
    .diagnostic-step.step-error {
        border-inline-start: 4px solid #d63939;
        background: #fff8f8;
    }
    .diagnostic-trace {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.78rem;
        background: #0f172a;
        color: #e2e8f0;
        border-radius: 6px;
        padding: 0.65rem 0.8rem;
        white-space: pre-wrap;
        word-break: break-word;
        max-block-size: 260px;
        overflow-y: auto;
    }
    .code-snippet-box {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.8rem;
        background: #0f172a;
        color: #e2e8f0;
        border-radius: 8px;
        padding: 0.85rem 1rem;
        overflow-x: auto;
        white-space: pre-wrap;
        word-break: break-all;
    }
    .backup-kpi-card {
        border-radius: 12px;
    }
</style>
@endpush

@section('content')
<div class="page-header d-print-none mb-3">
    <div class="row g-2 align-items-center">
        <div class="col">
            <h2 class="page-title">
                <i class="ti ti-database-export text-primary me-2"></i>
                Administración de Respaldos de Bases de Datos
            </h2>
            <div class="text-secondary mt-1">
                Gestión centralizada de respaldos remotos vía SSH, almacenamiento en Google Drive y tareas programadas automáticas
            </div>
        </div>
        <div class="col-auto ms-auto d-print-none d-flex flex-wrap gap-2">
            @can('crear-respaldos')
            <button type="button" class="btn btn-success fw-bold shadow-sm" id="btn-open-new-project">
                <i class="ti ti-plus me-1"></i>
                NUEVO PROYECTO
            </button>
            @endcan
        </div>
    </div>
</div>

{{-- Tarjetas KPI --}}
<div class="row row-cards mb-4">
    <div class="col-sm-6 col-lg-3">
        <div class="card border-0 shadow-sm backup-kpi-card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <span class="avatar rounded-3 bg-blue-lt text-blue me-3">
                        <i class="ti ti-server-2 fs-2"></i>
                    </span>
                    <div>
                        <div class="text-secondary small text-uppercase fw-bold">Proyectos</div>
                        <div class="h2 mb-0 fw-bold">{{ $stats['total_projects'] }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card border-0 shadow-sm backup-kpi-card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <span class="avatar rounded-3 bg-azure-lt text-azure me-3">
                        <i class="ti ti-clock-check fs-2"></i>
                    </span>
                    <div>
                        <div class="text-secondary small text-uppercase fw-bold">Tareas Programadas</div>
                        <div class="h2 mb-0 fw-bold">{{ $stats['active_schedules'] }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <a href="{{ route('drive.index') }}" class="card border-0 shadow-sm backup-kpi-card text-decoration-none text-reset">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <span class="avatar rounded-3 bg-green-lt text-green me-3">
                        <i class="ti ti-brand-google-drive fs-2"></i>
                    </span>
                    <div>
                        <div class="text-secondary small text-uppercase fw-bold">Cuentas Drive Activas</div>
                        <div class="h2 mb-0 fw-bold">{{ $stats['drive_connected'] }}</div>
                    </div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card border-0 shadow-sm backup-kpi-card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <span class="avatar rounded-3 {{ $stats['backups_failed_24h'] > 0 ? 'bg-red-lt text-red' : 'bg-teal-lt text-teal' }} me-3">
                        <i class="ti {{ $stats['backups_failed_24h'] > 0 ? 'ti-alert-triangle' : 'ti-shield-check' }} fs-2"></i>
                    </span>
                    <div>
                        <div class="text-secondary small text-uppercase fw-bold">Últimas 24h</div>
                        <div class="h3 mb-0 fw-bold">
                            <span class="text-success">{{ $stats['backups_success_24h'] }} OK</span>
                            <span class="text-secondary mx-1">/</span>
                            <span class="{{ $stats['backups_failed_24h'] > 0 ? 'text-danger' : 'text-secondary' }}">{{ $stats['backups_failed_24h'] }} Err</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Contenedor Principal con Pestañas --}}
<div class="card border-0 shadow-sm">
    <div class="card-header p-0 border-bottom-0 bg-white rounded-top">
        <div class="backup-tabs-scroller w-100 px-2" role="tablist" aria-label="Secciones de Respaldos de Bases de Datos">
            <button type="button"
                    class="nav-link {{ $activeTab === 'proyectos' ? 'active' : '' }}"
                    id="tab-btn-proyectos"
                    role="tab"
                    data-tab-target="proyectos"
                    aria-selected="{{ $activeTab === 'proyectos' ? 'true' : 'false' }}">
                <i class="ti ti-database me-1"></i>
                Proyectos y Respaldos
                <span class="badge bg-blue-lt text-blue ms-1">{{ $projects->count() }}</span>
            </button>

            <button type="button"
                    class="nav-link {{ $activeTab === 'historial' ? 'active' : '' }}"
                    id="tab-btn-historial"
                    role="tab"
                    data-tab-target="historial"
                    aria-selected="{{ $activeTab === 'historial' ? 'true' : 'false' }}">
                <i class="ti ti-history me-1"></i>
                Historial de Ejecuciones
                <span class="badge bg-secondary-lt text-secondary ms-1">{{ $executions->total() }}</span>
            </button>

            <button type="button"
                    class="nav-link {{ $activeTab === 'programacion' ? 'active' : '' }}"
                    id="tab-btn-programacion"
                    role="tab"
                    data-tab-target="programacion"
                    aria-selected="{{ $activeTab === 'programacion' ? 'true' : 'false' }}">
                <i class="ti ti-calendar-clock me-1"></i>
                Programación Automática
                <span class="badge {{ $schedulerOnline ? 'bg-green-lt text-green' : 'bg-yellow-lt text-yellow' }} ms-1">
                    {{ $scheduledProjects->count() }}
                </span>
            </button>
        </div>
    </div>

    <div class="card-body p-0">
        <div role="tabpanel" id="panel-proyectos" aria-labelledby="tab-btn-proyectos" @if($activeTab !== 'proyectos') hidden @endif>
            @include('backups.partials.tab-projects')
        </div>

        <div role="tabpanel" id="panel-historial" aria-labelledby="tab-btn-historial" @if($activeTab !== 'historial') hidden @endif>
            @include('backups.partials.tab-history')
        </div>

        <div role="tabpanel" id="panel-programacion" aria-labelledby="tab-btn-programacion" @if($activeTab !== 'programacion') hidden @endif>
            @include('backups.partials.tab-schedule')
        </div>
    </div>
</div>

@include('backups.partials.modals')
@include('backups.partials.modals-drive')
@endsection

@push('js')
<script>
    window.BACKUP_ROUTES = {
        storeProject: @json(route('respaldos.proyectos.store')),
        testDraft: @json(route('respaldos.proyectos.test-draft')),
        listDatabases: @json(route('respaldos.proyectos.list-databases')),
        storeDrive: @json(route('respaldos.drive.store')),
        driveFoldersTemplate: @json(url('/respaldos/drive/__ID__/carpetas')),
        driveCreateFolderTemplate: @json(url('/respaldos/drive/__ID__/carpetas')),
        schedulerTick: @json(route('respaldos.scheduler.tick')),
        oauthRedirectUri: @json($oauthRedirectUri),
    };
</script>
<script src="{{ asset('js/backups.js') }}?v={{ filemtime(public_path('js/backups.js')) }}"></script>
@endpush

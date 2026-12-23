@extends('layouts.app')

@section('title', 'Cuentas de Google Drive')

@push('css')
<style>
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
                <i class="ti ti-brand-google-drive text-success me-2"></i>
                Cuentas de Google Drive
            </h2>
            <div class="text-secondary mt-1">
                Administra múltiples cuentas de Google Drive para seleccionarlas como destino al programar cada proyecto de respaldo
            </div>
        </div>
        <div class="col-auto ms-auto d-print-none d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-info fw-semibold" data-bs-toggle="modal" data-bs-target="#modal-drive-guide">
                <i class="ti ti-help-circle me-1"></i>
                GUÍA OAUTH 2.0
            </button>
            @can('crear-respaldos')
            <button type="button" class="btn btn-success fw-bold shadow-sm" id="btn-open-new-drive">
                <i class="ti ti-plus me-1"></i>
                AGREGAR CUENTA DRIVE
            </button>
            @endcan
        </div>
    </div>
</div>

{{-- Nota informativa si se accede por dominio local .test (se usa localhost automáticamente en callback OAuth) --}}
@php
    $currentHost = request()->getHost();
    $isUnsupportedLocalDomain = !request()->isSecure()
        && !in_array($currentHost, ['localhost', '127.0.0.1'], true)
        && (str_ends_with($currentHost, '.test') || str_ends_with($currentHost, '.local') || str_ends_with($currentHost, '.lan'));
@endphp
@if($isUnsupportedLocalDomain)
<div class="alert alert-info mb-4" role="status">
    <div class="d-flex align-items-start gap-2">
        <i class="ti ti-info-circle fs-2 mt-1"></i>
        <div class="small">
            <div class="fw-bold mb-1">URI de redirección automática para entorno local (Laragon)</div>
            Como Google OAuth 2.0 no permite dominios <code>.test</code>, el botón <strong>Conectar Google</strong> usará automáticamente esta URI de redirección en una nueva pestaña. Asegúrate de tenerla registrada en <em>Google Cloud Console → URI de redirección autorizados</em>:
            <div class="mt-1 d-flex align-items-center gap-2 flex-wrap">
                <code id="local-oauth-uri-banner" class="user-select-all">{{ $oauthRedirectUri }}</code>
                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 btn-copy-target" data-copy-target="#local-oauth-uri-banner">
                    <i class="ti ti-copy me-1"></i> Copiar URI
                </button>
            </div>
        </div>
    </div>
</div>
@endif

{{-- Tarjetas KPI --}}
<div class="row row-cards mb-4">
    <div class="col-sm-6 col-lg-3">
        <div class="card border-0 shadow-sm backup-kpi-card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <span class="avatar rounded-3 bg-blue-lt text-blue me-3">
                        <i class="ti ti-brand-google-drive fs-2"></i>
                    </span>
                    <div>
                        <div class="text-secondary small text-uppercase fw-bold">Total Cuentas</div>
                        <div class="h2 mb-0 fw-bold">{{ $stats['total'] }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card border-0 shadow-sm backup-kpi-card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <span class="avatar rounded-3 bg-green-lt text-green me-3">
                        <i class="ti ti-cloud-check fs-2"></i>
                    </span>
                    <div>
                        <div class="text-secondary small text-uppercase fw-bold">Conectadas</div>
                        <div class="h2 mb-0 fw-bold">{{ $stats['active'] }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card border-0 shadow-sm backup-kpi-card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <span class="avatar rounded-3 {{ $stats['pending_or_error'] > 0 ? 'bg-yellow-lt text-yellow' : 'bg-secondary-lt text-secondary' }} me-3">
                        <i class="ti ti-cloud-exclamation fs-2"></i>
                    </span>
                    <div>
                        <div class="text-secondary small text-uppercase fw-bold">Pendientes / Error</div>
                        <div class="h2 mb-0 fw-bold">{{ $stats['pending_or_error'] }}</div>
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
                        <i class="ti ti-database-export fs-2"></i>
                    </span>
                    <div>
                        <div class="text-secondary small text-uppercase fw-bold">Proyectos Vinculados</div>
                        <div class="h2 mb-0 fw-bold">{{ $stats['linked_projects'] }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Tabla de Cuentas Google Drive --}}
<div class="card border-0 shadow-sm">
    @include('backups.partials.tab-drive')
</div>

@include('backups.partials.modals-drive')
@endsection

@push('js')
<script>
    window.BACKUP_ROUTES = {
        storeDrive: @json(route('respaldos.drive.store')),
        driveFoldersTemplate: @json(url('/respaldos/drive/__ID__/carpetas')),
        driveCreateFolderTemplate: @json(url('/respaldos/drive/__ID__/carpetas')),
        oauthRedirectUri: @json($oauthRedirectUri),
    };
</script>
<script src="{{ asset('js/backups.js') }}?v={{ filemtime(public_path('js/backups.js')) }}"></script>
@endpush

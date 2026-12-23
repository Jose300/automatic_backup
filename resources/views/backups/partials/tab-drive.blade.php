<div class="p-3 border-bottom bg-light-subtle">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <div class="fw-bold text-primary">
                <i class="ti ti-brand-google-drive text-success me-1"></i>
                Listado de Cuentas de Google Drive
            </div>
            <div class="text-secondary small">
                Registra tantas cuentas de Google Drive como necesites; luego podrás elegir cualquiera de ellas y su carpeta destino en cada proyecto de respaldo.
            </div>
        </div>
    </div>

    {{-- Barra de filtros dinámicos (sin recargar la página) --}}
    <div class="row g-2 align-items-center">
        <div class="col-md-5 col-lg-5">
            <label for="drive-search-input" class="visually-hidden">Buscar cuenta de Google Drive</label>
            <div class="input-icon">
                <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                <input type="search"
                       id="drive-search-input"
                       class="form-control form-control-sm"
                       placeholder="Buscar por nombre, correo Google o carpeta..."
                       autocorrect="off"
                       autocapitalize="none"
                       spellcheck="false">
            </div>
        </div>
        <div class="col-sm-6 col-md-3 col-lg-3">
            <label for="drive-status-filter" class="visually-hidden">Filtrar por estado</label>
            <select id="drive-status-filter" class="form-select form-select-sm">
                <option value="all" selected>Todos los estados</option>
                <option value="activo">Conectada</option>
                <option value="pendiente">Pendiente OAuth</option>
                <option value="error">Error</option>
            </select>
        </div>
        <div class="col-sm-6 col-md-4 col-lg-4 d-flex align-items-center justify-content-sm-end gap-2">
            <div class="d-flex align-items-center gap-1 small text-secondary">
                <label for="drive-per-page" class="mb-0 text-nowrap">Mostrar</label>
                <select id="drive-per-page" class="form-select form-select-sm" style="width: auto;">
                    <option value="10" selected>10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                </select>
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary" id="btn-refresh-drive-list" title="Actualizar listado">
                <i class="ti ti-refresh"></i>
            </button>
        </div>
    </div>
</div>

<div tabindex="0" role="region" aria-label="Listado dinámico de cuentas de Google Drive" class="table-responsive">
    <table class="table table-vcenter card-table table-hover drive-compact-table mb-0">
        <thead>
            <tr>
                <th>
                    <button type="button" class="drive-sort-btn" data-sort="name">
                        Cuenta / Google <i class="ti ti-arrows-sort sort-indicator ms-1 opacity-50"></i>
                    </button>
                </th>
                <th>
                    <button type="button" class="drive-sort-btn" data-sort="default_folder_name">
                        Carpeta por Defecto <i class="ti ti-arrows-sort sort-indicator ms-1 opacity-50"></i>
                    </button>
                </th>
                <th class="text-center">
                    <button type="button" class="drive-sort-btn" data-sort="projects_count">
                        Proy. <i class="ti ti-arrows-sort sort-indicator ms-1 opacity-50"></i>
                    </button>
                </th>
                <th>
                    <button type="button" class="drive-sort-btn" data-sort="status">
                        Estado <i class="ti ti-arrows-sort sort-indicator ms-1 opacity-50"></i>
                    </button>
                </th>
                <th class="text-center w-1">Acciones</th>
            </tr>
        </thead>
        <tbody id="drive-table-body">
            @forelse($driveAccounts as $account)
            @php $badge = $account->status_badge; @endphp
            <tr>
                <td>
                    <div class="fw-bold text-truncate" style="max-width: 220px;" title="{{ $account->name }}">{{ $account->name }}</div>
                    @if($account->google_email)
                        <div class="small text-primary text-truncate" style="max-width: 220px;" title="{{ $account->google_email }}">
                            <i class="ti ti-mail me-1"></i>{{ $account->google_email }}
                        </div>
                    @else
                        <div class="text-secondary small">Pendiente de autorización</div>
                    @endif
                    <div class="text-secondary font-monospace text-truncate" style="font-size: 0.72rem; max-width: 220px;" title="Client ID: {{ $account->masked_client_id }}">
                        ID: {{ $account->masked_client_id }}
                    </div>
                </td>
                <td>
                    @if($account->default_folder_id)
                        <div class="fw-medium small text-truncate" style="max-width: 200px;" title="{{ $account->default_folder_name ?: 'Carpeta configurada' }}">
                            <i class="ti ti-folder text-warning me-1"></i>{{ $account->default_folder_name ?: 'Carpeta configurada' }}
                        </div>
                        <div class="text-secondary font-monospace text-truncate" style="font-size: 0.74rem; max-width: 200px;" title="{{ $account->default_folder_id }}">
                            {{ $account->default_folder_id }}
                        </div>
                    @else
                        <span class="text-secondary small">Raíz de Mi Unidad</span>
                    @endif
                </td>
                <td class="text-center">
                    <span class="badge bg-blue-lt text-blue" title="{{ $account->projects_count }} proyecto(s) vinculado(s)">
                        {{ $account->projects_count }}
                    </span>
                </td>
                <td>
                    <span class="badge {{ $badge['class'] }}">
                        <i class="ti {{ $badge['icon'] }} me-1"></i>{{ $badge['label'] }}@if(!empty($badge['right_icon']))<i class="ti {{ $badge['right_icon'] }} ms-1"></i>@endif
                    </span>
                    @if($account->last_test_status === 'error' && $account->last_test_message)
                        <div class="text-danger small mt-1 text-truncate" style="max-width: 175px;" title="{{ $account->last_test_message }}">
                            {{ $account->last_test_message }}
                        </div>
                    @elseif($account->last_tested_at)
                        <div class="text-secondary mt-1" style="font-size: 0.74rem;">
                            {{ $account->last_tested_at->diffForHumans() }}
                        </div>
                    @endif
                </td>
                <td class="text-center">
                    <div class="btn-list flex-nowrap justify-content-center">
                        @can('editar-respaldos')
                        <a href="{{ route('respaldos.drive.connect', $account) }}"
                           target="_blank"
                           rel="opener"
                           class="btn btn-sm btn-google-gradient fw-bold px-2"
                           title="Autorizar o cambiar la cuenta de Google en una nueva pestaña">
                            <i class="ti ti-brand-google me-1"></i>{{ $account->isAuthorized() ? 'Reconectar' : 'Conectar' }}
                        </a>
                        @endcan

                        @can('ejecutar-respaldos')
                        <button type="button"
                                class="btn btn-sm btn-icon btn-success btn-test-drive"
                                data-url="{{ route('respaldos.drive.test', $account) }}"
                                data-name="{{ $account->name }}"
                                title="Probar conexión con Google Drive y carpeta"
                                aria-label="Probar conexión de {{ $account->name }}">
                            <i class="ti ti-wifi"></i>
                        </button>
                        @endcan

                        @if($account->isAuthorized())
                        <button type="button"
                                class="btn btn-sm btn-icon btn-outline-secondary btn-browse-drive-folders"
                                data-account-id="{{ $account->id }}"
                                data-account-name="{{ $account->name }}"
                                title="Explorar y crear carpetas en esta cuenta Drive"
                                aria-label="Explorar carpetas de {{ $account->name }}">
                            <i class="ti ti-folder-search"></i>
                        </button>
                        @endif

                        @can('editar-respaldos')
                        <button type="button"
                                class="btn btn-sm btn-icon btn-primary btn-edit-drive"
                                data-edit-url="{{ route('respaldos.drive.edit', $account) }}"
                                data-update-url="{{ route('respaldos.drive.update', $account) }}"
                                title="Editar credenciales de Google Drive"
                                aria-label="Editar cuenta {{ $account->name }}">
                            <i class="ti ti-edit"></i>
                        </button>
                        @endcan

                        @can('eliminar-respaldos')
                        <button type="button"
                                class="btn btn-sm btn-icon btn-danger btn-delete-drive"
                                data-url="{{ route('respaldos.drive.destroy', $account) }}"
                                data-name="{{ $account->name }}"
                                title="Eliminar cuenta Drive"
                                aria-label="Eliminar cuenta {{ $account->name }}">
                            <i class="ti ti-trash"></i>
                        </button>
                        @endcan
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="5" class="text-center py-5">
                    <div class="mb-2">
                        <i class="ti ti-brand-google-drive text-secondary" style="font-size: 2.5rem;"></i>
                    </div>
                    <h4 class="mb-1">No hay cuentas de Google Drive configuradas</h4>
                    <p class="text-secondary mb-3">
                        Registre las credenciales OAuth 2.0 de cualquier cuenta de Google Drive para subir sus respaldos automáticamente a la carpeta que elija.
                    </p>
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <button type="button" class="btn btn-outline-info fw-semibold" data-bs-toggle="modal" data-bs-target="#modal-drive-guide">
                            <i class="ti ti-help-circle me-1"></i> Ver Guía OAuth 2.0
                        </button>
                        @can('crear-respaldos')
                        <button type="button" class="btn btn-success fw-bold btn-open-new-drive-trigger">
                            <i class="ti ti-plus me-1"></i> AGREGAR CUENTA DRIVE
                        </button>
                        @endcan
                    </div>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 px-3">
    <div class="text-secondary small" id="drive-pagination-info">
        Mostrando {{ $driveAccounts->count() > 0 ? '1 a ' . $driveAccounts->count() : '0' }} de {{ $driveAccounts->count() }} registro(s)
    </div>
    <div id="drive-pagination-controls"></div>
</div>

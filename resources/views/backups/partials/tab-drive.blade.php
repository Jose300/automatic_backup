<div class="p-3 border-bottom bg-light-subtle d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div>
        <div class="fw-bold text-dark">
            <i class="ti ti-brand-google-drive text-success me-1"></i>
            Listado de Cuentas de Google Drive
        </div>
        <div class="text-secondary small">
            Registra tantas cuentas de Google Drive como necesites; luego podrás elegir cualquiera de ellas y su carpeta destino en cada proyecto de respaldo.
        </div>
    </div>
</div>

<div tabindex="0" role="region" aria-label="Listado de cuentas de Google Drive configuradas" class="table-responsive">
    <table class="table table-vcenter card-table table-hover">
        <thead>
            <tr>
                <th>Nombre Identificativo</th>
                <th>Cuenta Google Conectada</th>
                <th>Carpeta por Defecto</th>
                <th>Proyectos</th>
                <th>Estado</th>
                <th class="text-center w-1">Acciones</th>
            </tr>
        </thead>
        <tbody>
            @forelse($driveAccounts as $account)
            @php $badge = $account->status_badge; @endphp
            <tr>
                <td>
                    <div class="fw-bold">{{ $account->name }}</div>
                    <div class="text-secondary small font-monospace">Client ID: {{ $account->masked_client_id }}</div>
                </td>
                <td>
                    @if($account->google_email)
                        <div class="fw-medium">
                            <i class="ti ti-mail text-primary me-1"></i>{{ $account->google_email }}
                        </div>
                    @else
                        <span class="text-secondary small">Pendiente de autorización con Google</span>
                    @endif
                    @if($account->last_tested_at)
                        <div class="text-secondary small">Verificada {{ $account->last_tested_at->diffForHumans() }}</div>
                    @endif
                </td>
                <td>
                    @if($account->default_folder_id)
                        <div class="fw-medium small">
                            <i class="ti ti-folder text-warning me-1"></i>
                            {{ $account->default_folder_name ?: 'Carpeta configurada' }}
                        </div>
                        <div class="text-secondary small font-monospace">{{ $account->default_folder_id }}</div>
                    @else
                        <span class="text-secondary small">Raíz de Mi Unidad</span>
                    @endif
                </td>
                <td>
                    <span class="badge bg-blue-lt text-blue">{{ $account->projects_count }} proyecto(s)</span>
                </td>
                <td>
                    <span class="badge {{ $badge['class'] }}">
                        <i class="ti {{ $badge['icon'] }} me-1"></i>{{ $badge['label'] }}
                    </span>
                    @if($account->last_test_status === 'error' && $account->last_test_message)
                        <div class="text-danger small mt-1 text-truncate" style="max-width: 220px;" title="{{ $account->last_test_message }}">
                            {{ $account->last_test_message }}
                        </div>
                    @endif
                </td>
                <td class="text-center">
                    <div class="btn-list flex-nowrap justify-content-center">
                        @can('editar-respaldos')
                        <a href="{{ route('respaldos.drive.connect', $account) }}"
                           target="_blank"
                           rel="opener"
                           class="btn btn-sm btn-success fw-bold"
                           title="Autorizar o cambiar la cuenta de Google en una nueva pestaña">
                            <i class="ti ti-brand-google me-1"></i>
                            {{ $account->isAuthorized() ? 'Reconectar' : 'Conectar Google' }}
                        </a>
                        @endcan

                        @can('ejecutar-respaldos')
                        <button type="button"
                                class="btn btn-icon btn-outline-primary btn-test-drive"
                                data-url="{{ route('respaldos.drive.test', $account) }}"
                                data-name="{{ $account->name }}"
                                title="Probar conexión con Google Drive y carpeta"
                                aria-label="Probar conexión de {{ $account->name }}">
                            <i class="ti ti-plug-connected"></i>
                        </button>
                        @endcan

                        @if($account->isAuthorized())
                        <button type="button"
                                class="btn btn-icon btn-outline-secondary btn-browse-drive-folders"
                                data-account-id="{{ $account->id }}"
                                data-account-name="{{ $account->name }}"
                                title="Explorar y crear carpetas en esta cuenta Drive"
                                aria-label="Explorar carpetas de {{ $account->name }}">
                            <i class="ti ti-folder-search"></i>
                        </button>
                        @endif

                        @can('editar-respaldos')
                        <button type="button"
                                class="btn btn-icon btn-primary btn-edit-drive"
                                data-edit-url="{{ route('respaldos.drive.edit', $account) }}"
                                data-update-url="{{ route('respaldos.drive.update', $account) }}"
                                title="Editar credenciales de Google Drive"
                                aria-label="Editar cuenta {{ $account->name }}">
                            <i class="ti ti-edit"></i>
                        </button>
                        @endcan

                        @can('eliminar-respaldos')
                        <button type="button"
                                class="btn btn-icon btn-danger btn-delete-item"
                                data-url="{{ route('respaldos.drive.destroy', $account) }}"
                                data-name="{{ $account->name }}"
                                data-entity="la cuenta de Google Drive"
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
                <td colspan="6" class="text-center py-5">
                    <div class="mb-2">
                        <i class="ti ti-brand-google-drive text-secondary" style="font-size: 2.5rem;"></i>
                    </div>
                    <h4 class="mb-1">No hay cuentas de Google Drive configuradas</h4>
                    <p class="text-secondary mb-3">
                        Registre las credenciales OAuth 2.0 de cualquier cuenta de Google Drive para subir sus respaldos automáticamente a la carpeta que elija.
                    </p>
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-outline-info fw-semibold" data-bs-toggle="modal" data-bs-target="#modal-drive-guide">
                            <i class="ti ti-help-circle me-1"></i> Ver Guía OAuth 2.0
                        </button>
                        @can('crear-respaldos')
                        <button type="button" class="btn btn-success fw-bold" id="btn-open-new-drive-empty">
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

<div class="p-3 border-bottom bg-light-subtle">
    <search>
        <form action="{{ route('respaldos.index') }}" method="GET" class="row g-2 align-items-center">
            <input type="hidden" name="tab" value="proyectos">
            <div class="col-md-6 col-lg-5">
                <label for="search-project-input" class="visually-hidden">Buscar proyecto, host SSH o base de datos</label>
                <div class="input-icon">
                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                    <input type="search"
                           id="search-project-input"
                           name="search_project"
                           class="form-control form-control-sm"
                           value="{{ request('search_project') }}"
                           placeholder="Buscar por nombre de proyecto, IP SSH o base de datos..."
                           autocorrect="off"
                           autocapitalize="none"
                           spellcheck="false">
                </div>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="ti ti-filter me-1"></i> Filtrar
                </button>
                @if(request()->filled('search_project'))
                    <a href="{{ route('respaldos.index', ['tab' => 'proyectos']) }}" class="btn btn-danger btn-sm ms-1">
                        <i class="ti ti-x me-1"></i> Limpiar
                    </a>
                @endif
            </div>
        </form>
    </search>
</div>

<div tabindex="0" role="region" aria-label="Listado de proyectos de respaldo de bases de datos" class="table-responsive">
    <table class="table table-vcenter card-table table-hover projects-compact-table mb-0">
        <thead>
            <tr>
                <th>Proyecto / BD</th>
                <th>Conexión SSH</th>
                <th>Destinos</th>
                <th>Programación</th>
                <th>Estado / Último</th>
                <th class="text-center w-1">Acciones</th>
            </tr>
        </thead>
        <tbody>
            @forelse($projects as $project)
            <tr data-project-id="{{ $project->id }}">
                <td>
                    <div class="d-flex align-items-center gap-1 flex-wrap">
                        <span class="fw-bold text-dark text-truncate" style="max-width: 150px;" title="{{ $project->name }}">{{ $project->name }}</span>
                        <span class="badge {{ $project->engine_meta['class'] }}">{{ $project->engine_meta['label'] }}</span>
                        @if(!$project->is_active)
                            <span class="badge bg-secondary-lt text-secondary">Inactivo</span>
                        @endif
                    </div>
                    <div class="font-monospace text-primary small text-truncate" style="max-width: 210px;" title="Base de datos: {{ $project->db_name }}">
                        <i class="ti ti-database me-1"></i>{{ $project->db_name === '*' ? 'Todas (*)' : $project->db_name }}
                    </div>
                    @if($project->description)
                        <div class="text-secondary text-truncate" style="font-size: 0.74rem; max-width: 210px;" title="{{ $project->description }}">
                            {{ $project->description }}
                        </div>
                    @endif
                </td>
                <td class="ssh-connection-cell">
                    <div class="d-flex align-items-center gap-1">
                        <span class="font-monospace small fw-semibold text-truncate" style="max-width: 155px;" title="{{ $project->ssh_host }}:{{ $project->ssh_port }}">
                            {{ $project->ssh_host }}:{{ $project->ssh_port }}
                        </span>
                        <button type="button"
                                class="btn btn-sm btn-ghost-secondary p-1 lh-1 btn-toggle-ssh-details"
                                aria-expanded="false"
                                aria-label="Mostrar datos de acceso de {{ $project->name }}"
                                title="Mostrar datos de acceso">
                            <i class="ti ti-eye"></i>
                        </button>
                    </div>
                    <div class="ssh-details-masked text-secondary" style="font-size: 0.74rem;">
                        <i class="ti ti-lock me-1"></i>•••••••• • ••••••••
                    </div>
                    <div class="ssh-details-revealed d-none">
                        <div class="text-secondary" style="font-size: 0.75rem;">
                            <i class="ti ti-user me-1"></i>{{ $project->ssh_username }}
                            <span class="badge bg-secondary-lt text-secondary ms-1">{{ $project->ssh_auth_type === 'private_key' ? 'Llave' : 'Clave' }}</span>
                        </div>
                        <div class="text-secondary font-monospace text-truncate" style="font-size: 0.72rem; max-width: 175px;" title="BD: {{ $project->db_host }}:{{ $project->db_port }} ({{ $project->db_username }})">
                            {{ $project->db_host }}:{{ $project->db_port }} ({{ $project->db_username }})
                        </div>
                    </div>
                </td>
                <td>
                    @if($project->driveAccount)
                        <div class="d-flex align-items-center gap-1">
                            <i class="ti ti-brand-google-drive text-success"></i>
                            <span class="fw-medium small text-truncate" style="max-width: 150px;" title="{{ $project->driveAccount->name }}">{{ $project->driveAccount->name }}</span>
                        </div>
                        <div class="text-secondary text-truncate" style="font-size: 0.74rem; max-width: 170px;">
                            @if($project->drive_folder_name)
                                <i class="ti ti-folder me-1"></i>{{ $project->drive_folder_name }}
                            @elseif($project->drive_folder_id)
                                <i class="ti ti-folder me-1"></i><span class="font-monospace">{{ \Illuminate\Support\Str::limit($project->drive_folder_id, 18) }}</span>
                            @elseif($project->driveAccount->default_folder_name)
                                <i class="ti ti-folder me-1"></i>{{ $project->driveAccount->default_folder_name }}
                            @else
                                <i class="ti ti-folder me-1"></i>Raíz Mi Unidad
                            @endif
                        </div>
                    @endif

                    @if($project->send_email && $project->email_recipients)
                        <div class="d-flex align-items-center gap-1 {{ $project->driveAccount ? 'mt-1' : '' }}">
                            <i class="ti ti-mail text-primary"></i>
                            <span class="text-truncate" style="font-size: 0.74rem; max-width: 155px;" title="{{ $project->email_recipients }}">
                                {{ $project->email_recipients }}
                            </span>
                        </div>
                    @endif

                    @if(!$project->driveAccount && !$project->send_email)
                        @if($project->keep_local_copy)
                            <span class="badge bg-blue-lt text-blue">
                                <i class="ti ti-device-floppy me-1"></i>Solo local
                            </span>
                        @else
                            <span class="badge bg-yellow-lt text-yellow">
                                <i class="ti ti-alert-circle me-1"></i>Sin destino
                            </span>
                        @endif
                    @endif
                </td>
                <td>
                    <div class="d-flex align-items-center gap-2">
                        @can('editar-respaldos')
                        <label class="form-check form-switch m-0" title="Activar o pausar tarea automática">
                            <input class="form-check-input toggle-schedule-switch"
                                   type="checkbox"
                                   data-url="{{ route('respaldos.proyectos.toggle-schedule', $project) }}"
                                   {{ $project->schedule_enabled ? 'checked' : '' }}
                                   aria-label="Activar respaldo automático para {{ $project->name }}">
                        </label>
                        @endcan
                        <div>
                            <div class="small fw-semibold schedule-summary-text">{{ $project->schedule_summary }}</div>
                            <div class="text-secondary next-run-text" style="font-size: 0.73rem;">
                                @if($project->schedule_enabled && $project->next_run_at)
                                    Próx: {{ $project->next_run_at->format('d/m H:i') }}
                                @else
                                    Bajo demanda
                                @endif
                            </div>
                        </div>
                    </div>
                </td>
                <td>
                    <div class="mb-1 connection-status-container">
                        @if($project->last_connection_status === 'ok')
                            <span class="badge bg-success text-white fw-semibold" title="Verificada {{ $project->last_connection_checked_at?->diffForHumans() }}">
                                <i class="ti ti-wifi me-1"></i>En línea
                            </span>
                        @elseif($project->last_connection_status === 'error')
                            <span class="badge bg-danger text-white fw-semibold" title="{{ $project->last_connection_message }}">
                                <i class="ti ti-wifi-off me-1"></i>Con Error
                            </span>
                        @else
                            <span class="badge bg-secondary-lt text-secondary">Sin probar</span>
                        @endif
                    </div>

                    <div class="last-execution-container">
                        @if($project->latestExecution)
                            @php $exec = $project->latestExecution; $badge = $exec->status_badge; @endphp
                            <div class="d-flex align-items-center gap-1 flex-wrap" style="font-size: 0.73rem;">
                                <span class="badge {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                                <span class="text-secondary">{{ $exec->created_at->format('d/m H:i') }}</span>
                                @if($exec->drive_web_view_link)
                                    <a href="{{ $exec->drive_web_view_link }}" target="_blank" rel="noopener noreferrer" class="text-primary" title="Abrir respaldo en Google Drive">
                                        <i class="ti ti-external-link"></i>
                                    </a>
                                @endif
                            </div>
                        @else
                            <div class="text-secondary" style="font-size: 0.73rem;">Sin ejecuciones</div>
                        @endif
                    </div>
                </td>
                <td class="text-center">
                    <div class="btn-list flex-nowrap justify-content-center">
                        @can('ejecutar-respaldos')
                        <button type="button"
                                class="btn btn-sm btn-icon btn-success btn-test-project"
                                data-url="{{ route('respaldos.proyectos.test', $project) }}"
                                data-name="{{ $project->name }}"
                                title="Comprobar conexión SSH y base de datos remota"
                                aria-label="Comprobar conexión de {{ $project->name }}">
                            <i class="ti ti-wifi"></i>
                        </button>
                        <button type="button"
                                class="btn btn-sm btn-icon btn-success btn-run-project"
                                data-url="{{ route('respaldos.proyectos.run', $project) }}"
                                data-name="{{ $project->name }}"
                                title="Ejecutar respaldo manual ahora"
                                aria-label="Ejecutar respaldo manual de {{ $project->name }}">
                            <i class="ti ti-player-play"></i>
                        </button>
                        @endcan

                        @can('editar-respaldos')
                        <button type="button"
                                class="btn btn-sm btn-icon btn-primary btn-edit-project"
                                data-edit-url="{{ route('respaldos.proyectos.edit', $project) }}"
                                data-update-url="{{ route('respaldos.proyectos.update', $project) }}"
                                title="Editar proyecto"
                                aria-label="Editar {{ $project->name }}">
                            <i class="ti ti-edit"></i>
                        </button>
                        @endcan

                        @can('eliminar-respaldos')
                        <button type="button"
                                class="btn btn-sm btn-icon btn-danger btn-delete-item"
                                data-url="{{ route('respaldos.proyectos.destroy', $project) }}"
                                data-name="{{ $project->name }}"
                                data-entity="el proyecto de respaldo"
                                title="Eliminar proyecto"
                                aria-label="Eliminar {{ $project->name }}">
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
                        <i class="ti ti-database-off text-secondary" style="font-size: 2.5rem;"></i>
                    </div>
                    <h4 class="mb-1">Aún no hay proyectos de respaldo registrados</h4>
                    <p class="text-secondary mb-3">
                        Agregue su primer proyecto indicando las credenciales SSH, la base de datos remota, el destino (Google Drive y/o correo) y la hora programada.
                    </p>
                    @can('crear-respaldos')
                    <button type="button" class="btn btn-success fw-bold" id="btn-open-new-project-empty">
                        <i class="ti ti-plus me-1"></i> REGISTRAR PRIMER PROYECTO
                    </button>
                    @endcan
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

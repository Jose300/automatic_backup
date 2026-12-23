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
                           class="form-control"
                           value="{{ request('search_project') }}"
                           placeholder="Buscar por nombre de proyecto, IP SSH o base de datos..."
                           autocorrect="off"
                           autocapitalize="none"
                           spellcheck="false">
                </div>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary">
                    <i class="ti ti-filter me-1"></i> Filtrar
                </button>
                @if(request()->filled('search_project'))
                    <a href="{{ route('respaldos.index', ['tab' => 'proyectos']) }}" class="btn btn-danger ms-1">
                        <i class="ti ti-x me-1"></i> Limpiar
                    </a>
                @endif
            </div>
        </form>
    </search>
</div>

<div tabindex="0" role="region" aria-label="Listado de proyectos de respaldo de bases de datos" class="table-responsive">
    <table class="table table-vcenter card-table table-hover">
        <thead>
            <tr>
                <th>Proyecto / Motor</th>
                <th>Conexión SSH</th>
                <th>Base de Datos Remota</th>
                <th>Destino Google Drive</th>
                <th>Programación</th>
                <th>Estado Conexión</th>
                <th>Último Respaldo</th>
                <th class="text-center w-1">Acciones</th>
            </tr>
        </thead>
        <tbody>
            @forelse($projects as $project)
            <tr>
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <span class="fw-bold text-dark">{{ $project->name }}</span>
                        <span class="badge {{ $project->engine_meta['class'] }}">{{ $project->engine_meta['label'] }}</span>
                        @if(!$project->is_active)
                            <span class="badge bg-secondary-lt text-secondary">Inactivo</span>
                        @endif
                    </div>
                    @if($project->description)
                        <div class="text-secondary small text-truncate" style="max-width: 240px;" title="{{ $project->description }}">
                            {{ $project->description }}
                        </div>
                    @endif
                </td>
                <td>
                    <div class="font-monospace small fw-semibold">{{ $project->ssh_host }}:{{ $project->ssh_port }}</div>
                    <div class="text-secondary small">
                        <i class="ti ti-user me-1"></i>{{ $project->ssh_username }}
                        <span class="badge bg-secondary-lt text-secondary ms-1">
                            {{ $project->ssh_auth_type === 'private_key' ? 'Llave' : 'Clave' }}
                        </span>
                    </div>
                </td>
                <td>
                    <div class="fw-semibold font-monospace small">{{ $project->db_name === '*' ? 'Todas (*)' : $project->db_name }}</div>
                    <div class="text-secondary small font-monospace">
                        {{ $project->db_host }}:{{ $project->db_port }} ({{ $project->db_username }})
                    </div>
                </td>
                <td>
                    @if($project->driveAccount)
                        <div class="d-flex align-items-center gap-1">
                            <i class="ti ti-brand-google-drive text-success"></i>
                            <span class="fw-medium small">{{ $project->driveAccount->name }}</span>
                        </div>
                        <div class="text-secondary small">
                            @if($project->drive_folder_name)
                                <i class="ti ti-folder me-1"></i>{{ $project->drive_folder_name }}
                            @elseif($project->drive_folder_id)
                                <i class="ti ti-folder me-1"></i><span class="font-monospace">{{ \Illuminate\Support\Str::limit($project->drive_folder_id, 18) }}</span>
                            @elseif($project->driveAccount->default_folder_name)
                                <i class="ti ti-folder me-1"></i>{{ $project->driveAccount->default_folder_name }} (Def.)
                            @else
                                <i class="ti ti-folder me-1"></i>Raíz Mi Unidad
                            @endif
                        </div>
                    @else
                        <span class="badge bg-yellow-lt text-yellow">
                            <i class="ti ti-alert-circle me-1"></i>Sin Drive
                        </span>
                        @if($project->keep_local_copy)
                            <div class="text-secondary small mt-1">Solo copia local</div>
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
                            <div class="text-secondary small next-run-text">
                                @if($project->schedule_enabled && $project->next_run_at)
                                    Próx: {{ $project->next_run_at->format('d/m/Y h:i A') }}
                                @else
                                    Ejecución bajo demanda
                                @endif
                            </div>
                        </div>
                    </div>
                </td>
                <td>
                    @if($project->last_connection_status === 'ok')
                        <span class="badge bg-green-lt text-green">
                            <i class="ti ti-plug-connected me-1"></i>Verificada
                        </span>
                        <div class="text-secondary small mt-1">
                            {{ $project->last_connection_checked_at?->diffForHumans() }}
                        </div>
                    @elseif($project->last_connection_status === 'error')
                        <span class="badge bg-red-lt text-red" title="{{ $project->last_connection_message }}">
                            <i class="ti ti-plug-off me-1"></i>Con Error
                        </span>
                        <div class="text-danger small mt-1 text-truncate" style="max-width: 170px;" title="{{ $project->last_connection_message }}">
                            {{ $project->last_connection_message }}
                        </div>
                    @else
                        <span class="badge bg-secondary-lt text-secondary">Sin probar</span>
                    @endif
                </td>
                <td>
                    @if($project->latestExecution)
                        @php $exec = $project->latestExecution; $badge = $exec->status_badge; @endphp
                        <span class="badge {{ $badge['class'] }}">
                            <i class="ti {{ $badge['icon'] }} me-1"></i>{{ $badge['label'] }}
                        </span>
                        <div class="text-secondary small mt-1">
                            {{ $exec->created_at->format('d/m H:i') }}
                            @if($exec->file_size_bytes)
                                · {{ $exec->formatted_size }}
                            @endif
                        </div>
                        @if($exec->drive_web_view_link)
                            <a href="{{ $exec->drive_web_view_link }}" target="_blank" rel="noopener noreferrer" class="small text-primary">
                                <i class="ti ti-external-link me-1"></i>Ver en Drive
                            </a>
                        @endif
                    @else
                        <span class="text-secondary small">Sin ejecuciones</span>
                    @endif
                </td>
                <td class="text-center">
                    <div class="btn-list flex-nowrap justify-content-center">
                        @can('ejecutar-respaldos')
                        <button type="button"
                                class="btn btn-icon btn-outline-primary btn-test-project"
                                data-url="{{ route('respaldos.proyectos.test', $project) }}"
                                data-name="{{ $project->name }}"
                                title="Comprobar conexión SSH y base de datos remota"
                                aria-label="Comprobar conexión de {{ $project->name }}">
                            <i class="ti ti-plug-connected"></i>
                        </button>
                        <button type="button"
                                class="btn btn-icon btn-success btn-run-project"
                                data-url="{{ route('respaldos.proyectos.run', $project) }}"
                                data-name="{{ $project->name }}"
                                title="Ejecutar respaldo manual ahora"
                                aria-label="Ejecutar respaldo manual de {{ $project->name }}">
                            <i class="ti ti-player-play"></i>
                        </button>
                        @endcan

                        @can('editar-respaldos')
                        <button type="button"
                                class="btn btn-icon btn-primary btn-edit-project"
                                data-edit-url="{{ route('respaldos.proyectos.edit', $project) }}"
                                data-update-url="{{ route('respaldos.proyectos.update', $project) }}"
                                title="Editar proyecto"
                                aria-label="Editar {{ $project->name }}">
                            <i class="ti ti-edit"></i>
                        </button>
                        @endcan

                        @can('eliminar-respaldos')
                        <button type="button"
                                class="btn btn-icon btn-danger btn-delete-item"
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
                <td colspan="8" class="text-center py-5">
                    <div class="mb-2">
                        <i class="ti ti-database-off text-secondary" style="font-size: 2.5rem;"></i>
                    </div>
                    <h4 class="mb-1">Aún no hay proyectos de respaldo registrados</h4>
                    <p class="text-secondary mb-3">
                        Agregue su primer proyecto indicando las credenciales SSH, la base de datos remota, la cuenta de Google Drive y la hora programada.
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

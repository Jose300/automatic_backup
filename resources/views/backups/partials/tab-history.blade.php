<div class="p-3 border-bottom bg-light-subtle">
    <search>
        <form action="{{ route('respaldos.index') }}" method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="historial">
            <div class="col-md-4">
                <label for="history-project-filter" class="form-label small fw-bold mb-1">Proyecto</label>
                <select id="history-project-filter" name="history_project_id" class="form-select form-select-sm">
                    <option value="">Todos los proyectos</option>
                    @foreach($projects as $p)
                        <option value="{{ $p->id }}" {{ (string) request('history_project_id') === (string) $p->id ? 'selected' : '' }}>
                            {{ $p->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="history-status-filter" class="form-label small fw-bold mb-1">Estado</label>
                <select id="history-status-filter" name="history_status" class="form-select form-select-sm">
                    <option value="all">Todos</option>
                    <option value="success" {{ request('history_status') === 'success' ? 'selected' : '' }}>Completado</option>
                    <option value="failed" {{ request('history_status') === 'failed' ? 'selected' : '' }}>Fallido</option>
                    <option value="running" {{ request('history_status') === 'running' ? 'selected' : '' }}>En ejecución</option>
                </select>
            </div>
            <div class="col-md-2">
                <label for="history-trigger-filter" class="form-label small fw-bold mb-1">Origen</label>
                <select id="history-trigger-filter" name="history_trigger" class="form-select form-select-sm">
                    <option value="all">Todos</option>
                    <option value="manual" {{ request('history_trigger') === 'manual' ? 'selected' : '' }}>Manual</option>
                    <option value="scheduled" {{ request('history_trigger') === 'scheduled' ? 'selected' : '' }}>Automático</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="ti ti-filter me-1"></i> Filtrar
                </button>
                <a href="{{ route('respaldos.index', ['tab' => 'historial']) }}" class="btn btn-danger btn-sm">
                    <i class="ti ti-x me-1"></i> Limpiar
                </a>
            </div>
        </form>
    </search>
</div>

<div tabindex="0" role="region" aria-label="Historial de ejecuciones de respaldos" class="table-responsive">
    <table class="table table-vcenter card-table table-hover">
        <thead>
            <tr>
                <th>Fecha y Hora</th>
                <th>Proyecto</th>
                <th>Origen</th>
                <th>Estado</th>
                <th>Archivo / Tamaño</th>
                <th>Duración</th>
                <th>Entrega (Drive / Correo)</th>
                <th class="text-center w-1">Acciones</th>
            </tr>
        </thead>
        <tbody>
            @forelse($executions as $exec)
            @php $badge = $exec->status_badge; @endphp
            <tr>
                <td>
                    <div class="fw-medium">{{ $exec->created_at->format('d/m/Y') }}</div>
                    <div class="text-secondary small">{{ $exec->created_at->format('h:i:s A') }}</div>
                </td>
                <td>
                    <div class="fw-bold">{{ $exec->project?->name ?? 'Proyecto eliminado' }}</div>
                    <div class="text-secondary small">
                        {{ $exec->triggeredByUser?->name ?? 'Planificador Automático' }}
                    </div>
                </td>
                <td>
                    @if($exec->trigger_type === 'scheduled')
                        <span class="badge bg-azure-lt text-azure">
                            <i class="ti ti-clock me-1"></i>Automático
                        </span>
                    @else
                        <span class="badge bg-purple-lt text-purple">
                            <i class="ti ti-hand-click me-1"></i>Manual
                        </span>
                    @endif
                </td>
                <td>
                    <span class="badge {{ $badge['class'] }}">
                        <i class="ti {{ $badge['icon'] }} me-1"></i>{{ $badge['label'] }}
                    </span>
                    @if($exec->error_message)
                        <div class="text-danger small mt-1 text-truncate" style="max-width: 210px;" title="{{ $exec->error_message }}">
                            {{ $exec->error_message }}
                        </div>
                    @endif
                </td>
                <td>
                    @if($exec->file_name)
                        <div class="font-monospace small text-truncate" style="max-width: 230px;" title="{{ $exec->file_name }}">
                            {{ $exec->file_name }}
                        </div>
                        <div class="text-secondary small">{{ $exec->formatted_size }}</div>
                    @else
                        <span class="text-secondary small">—</span>
                    @endif
                </td>
                <td>
                    <span class="text-secondary small">
                        {{ $exec->duration_seconds !== null ? $exec->duration_seconds . ' s' : '—' }}
                    </span>
                </td>
                <td>
                    <div class="d-flex flex-column gap-1">
                        @if($exec->drive_web_view_link)
                            <a href="{{ $exec->drive_web_view_link }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-success py-0 px-2">
                                <i class="ti ti-brand-google-drive me-1"></i>Abrir en Drive
                            </a>
                        @endif
                        @if($exec->email_sent)
                            <span class="badge bg-blue-lt text-blue" title="Enviado a: {{ $exec->email_recipients }}">
                                <i class="ti ti-mail-check me-1"></i>Correo enviado
                            </span>
                        @elseif($exec->email_error)
                            <span class="badge bg-red-lt text-red" title="{{ $exec->email_error }}">
                                <i class="ti ti-mail-x me-1"></i>Error correo
                            </span>
                        @endif
                        @if(!$exec->drive_web_view_link && !$exec->email_sent && !$exec->email_error)
                            <span class="text-secondary small">—</span>
                        @endif
                    </div>
                </td>
                <td class="text-center">
                    <div class="btn-list flex-nowrap justify-content-center">
                        <button type="button"
                                class="btn btn-icon btn-outline-primary btn-view-execution"
                                data-url="{{ route('respaldos.ejecuciones.show', $exec) }}"
                                title="Ver log detallado y diagnóstico"
                                aria-label="Ver detalle de ejecución #{{ $exec->id }}">
                            <i class="ti ti-terminal-2"></i>
                        </button>
                        @if($exec->local_path)
                        <a href="{{ route('respaldos.ejecuciones.download', $exec) }}"
                           class="btn btn-icon btn-outline-success"
                           title="Descargar copia local"
                           aria-label="Descargar copia local #{{ $exec->id }}">
                            <i class="ti ti-download"></i>
                        </a>
                        @endif
                        @can('eliminar-respaldos')
                        <button type="button"
                                class="btn btn-icon btn-danger btn-delete-item"
                                data-url="{{ route('respaldos.ejecuciones.destroy', $exec) }}"
                                data-name="ejecución #{{ $exec->id }}"
                                data-entity="el registro de historial"
                                title="Eliminar del historial"
                                aria-label="Eliminar registro #{{ $exec->id }}">
                            <i class="ti ti-trash"></i>
                        </button>
                        @endcan
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8" class="text-center py-5 text-secondary">
                    <i class="ti ti-history-off d-block mb-2" style="font-size: 2.2rem;"></i>
                    No existen ejecuciones de respaldos registradas con los filtros seleccionados.
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($executions->hasPages())
<div class="card-footer d-flex align-items-center">
    <p class="m-0 text-secondary small">
        Mostrando {{ $executions->firstItem() }} a {{ $executions->lastItem() }} de {{ $executions->total() }} registros
    </p>
    <div class="pagination m-0 ms-auto">
        {{ $executions->appends(['tab' => 'historial'])->links() }}
    </div>
</div>
@endif

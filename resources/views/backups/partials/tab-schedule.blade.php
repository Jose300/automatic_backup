<div class="p-4">
    {{-- Estado del Motor Planificador --}}
    <div class="alert {{ $schedulerOnline ? 'alert-success' : 'alert-warning' }} d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4" role="status">
        <div class="d-flex align-items-center gap-3">
            <i class="ti {{ $schedulerOnline ? 'ti-circle-check' : 'ti-clock-exclamation' }} fs-1"></i>
            <div>
                <h4 class="alert-title mb-1">
                    @if($schedulerOnline)
                        Planificador Automático Activo
                    @else
                        Planificador Automático Pendiente de Activación en el Servidor
                    @endif
                </h4>
                <div class="small">
                    @if($lastHeartbeat)
                        Último pulso detectado: <strong>{{ $lastHeartbeat->format('d/m/Y h:i:s A') }}</strong> ({{ $lastHeartbeat->diffForHumans() }}).
                    @else
                        Aún no se ha registrado ninguna ejecución automática del planificador. Configure el Programador de Tareas de Windows o Cron en Linux usando los comandos de abajo.
                    @endif
                </div>
            </div>
        </div>
        @can('ejecutar-respaldos')
        <button type="button" class="btn btn-success fw-bold" id="btn-run-scheduler-tick">
            <i class="ti ti-player-play me-1"></i> EVALUAR TAREAS PROGRAMADAS AHORA
        </button>
        @endcan
    </div>

    {{-- Tareas programadas activas --}}
    <h3 class="mb-3 fw-bold">
        <i class="ti ti-calendar-event text-primary me-1"></i>
        Tareas Automáticas Configuradas ({{ $scheduledProjects->count() }})
    </h3>

    <div tabindex="0" role="region" aria-label="Listado de tareas automáticas programadas" class="table-responsive border rounded mb-4">
        <table class="table table-vcenter card-table mb-0">
            <thead>
                <tr>
                    <th>Proyecto</th>
                    <th>Base de Datos</th>
                    <th>Frecuencia / Hora</th>
                    <th>Expresión Cron</th>
                    <th>Zona Horaria</th>
                    <th>Próxima Ejecución</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                @forelse($scheduledProjects as $sp)
                <tr>
                    <td class="fw-bold">{{ $sp->name }}</td>
                    <td class="font-monospace small">{{ $sp->db_name }} ({{ $sp->engine_meta['label'] }})</td>
                    <td>{{ $sp->schedule_summary }}</td>
                    <td><code>{{ $sp->toCronExpression() }}</code></td>
                    <td class="small text-secondary">{{ $sp->timezone }}</td>
                    <td>
                        @if($sp->next_run_at)
                            <span class="fw-semibold text-primary">{{ $sp->next_run_at->format('d/m/Y h:i A') }}</span>
                            <div class="text-secondary small">{{ $sp->next_run_at->diffForHumans() }}</div>
                        @else
                            <span class="text-secondary">—</span>
                        @endif
                    </td>
                    <td>
                        @if($sp->is_active)
                            <span class="badge bg-green-lt text-green">Activa</span>
                        @else
                            <span class="badge bg-secondary-lt text-secondary">Proyecto inactivo</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center py-4 text-secondary">
                        No hay proyectos con respaldo automático habilitado. Active el interruptor de programación en cualquier proyecto.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Instrucciones para Windows Task Scheduler y Linux Cron --}}
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card border h-100">
                <div class="card-header bg-light-subtle">
                    <h4 class="card-title mb-0">
                        <i class="ti ti-brand-windows text-primary me-1"></i>
                        Activación Automática en Windows (Laragon / Task Scheduler)
                    </h4>
                </div>
                <div class="card-body d-flex flex-column gap-3">
                    <p class="text-secondary small mb-0">
                        Para que Windows ejecute automáticamente sus respaldos a la hora programada aunque cierre el navegador, cree la tarea programada con un solo comando en PowerShell/CMD (como Administrador):
                    </p>
                    @php
                        $windowsCmd = 'schtasks /create /tn "AutomaticBackupScheduler" /tr "\"' . $phpBinary . '\" \"' . $artisanPath . '\" schedule:run" /sc minute /mo 1 /f';
                    @endphp
                    <div class="code-snippet-box" id="win-schtasks-cmd">{{ $windowsCmd }}</div>
                    <div class="d-flex flex-wrap gap-2 mt-auto">
                        <button type="button" class="btn btn-outline-primary btn-sm btn-copy-target" data-copy-target="#win-schtasks-cmd">
                            <i class="ti ti-copy me-1"></i> Copiar Comando schtasks
                        </button>
                        <a href="{{ route('respaldos.scheduler.download-bat') }}" class="btn btn-success btn-sm fw-bold">
                            <i class="ti ti-download me-1"></i> Descargar Script .BAT
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card border h-100">
                <div class="card-header bg-light-subtle">
                    <h4 class="card-title mb-0">
                        <i class="ti ti-terminal text-success me-1"></i>
                        Activación Automática en Linux (VPS / CloudPanel / Crontab)
                    </h4>
                </div>
                <div class="card-body d-flex flex-column gap-3">
                    <p class="text-secondary small mb-0">
                        Si despliega este sistema en un servidor Linux, agregue la siguiente línea en <code>crontab -e</code> para que Laravel evalúe y dispare cada respaldo exactamente a su hora programada:
                    </p>
                    @php
                        $linuxCron = '* * * * * cd /ruta/a/automatic_backup && php artisan schedule:run >> /dev/null 2>&1';
                    @endphp
                    <div class="code-snippet-box" id="linux-cron-cmd">{{ $linuxCron }}</div>
                    <div class="d-flex flex-wrap gap-2 mt-auto">
                        <button type="button" class="btn btn-outline-primary btn-sm btn-copy-target" data-copy-target="#linux-cron-cmd">
                            <i class="ti ti-copy me-1"></i> Copiar Línea Crontab
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

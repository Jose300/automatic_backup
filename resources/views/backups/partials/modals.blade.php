{{-- ===================================================================== --}}
{{-- 1. MODAL CREAR / EDITAR PROYECTO DE RESPALDO                          --}}
{{-- ===================================================================== --}}
<div class="modal modal-blur fade" id="modal-project" tabindex="-1" role="dialog" aria-labelledby="modal-project-title" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg backup-project-modal modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header py-3">
                <h5 class="modal-title fw-bold" id="modal-project-title">Nuevo Proyecto de Respaldo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="project-form" class="backup-modal-form" action="{{ route('respaldos.proyectos.store') }}" method="POST" aria-labelledby="modal-project-title">
                @csrf
                <input type="hidden" name="project_id" id="project-id-input" value="">

                <div class="modal-body">
                    {{-- Alerta de errores de validación --}}
                    <div id="project-alert-error" class="alert alert-danger d-none mb-3" role="alert" aria-live="assertive">
                        <div class="d-flex">
                            <div><i class="ti ti-alert-triangle icon alert-icon"></i></div>
                            <div>
                                <h4 class="alert-title">Corrija los siguientes errores:</h4>
                                <ul id="project-error-list" class="mb-0 small"></ul>
                            </div>
                        </div>
                    </div>

                    {{-- Panel inline de resultado de prueba de conexión dentro del modal --}}
                    <div id="project-inline-diagnostic" class="d-none mb-3" aria-live="polite"></div>

                    {{-- SECCIÓN 1: Información del Proyecto --}}
                    <fieldset class="backup-fieldset">
                        <legend><i class="ti ti-folder-cog me-1"></i> 1. Datos del Proyecto</legend>
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label for="proj-name" class="form-label required">Nombre del Proyecto</label>
                                <input type="text" id="proj-name" name="name" class="form-control" placeholder="Ej: JJSystem Producción" required>
                            </div>
                            <div class="col-md-3">
                                <label for="proj-db-engine" class="form-label required text-nowrap">Motor de BD</label>
                                <select id="proj-db-engine" name="db_engine" class="form-select" required>
                                    <option value="mariadb" selected>MariaDB</option>
                                    <option value="mysql">MySQL</option>
                                    <option value="postgresql">PostgreSQL</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="proj-is-active" class="form-label">Estado del Proyecto</label>
                                <select id="proj-is-active" name="is_active" class="form-select">
                                    <option value="1" selected>Activo</option>
                                    <option value="0">Inactivo</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label for="proj-description" class="form-label">Descripción / Notas</label>
                                <input type="text" id="proj-description" name="description" class="form-control" placeholder="Opcional: servidor cliente, ambiente producción, observaciones...">
                            </div>
                        </div>
                    </fieldset>

                    {{-- SECCIÓN 2: Conexión SSH (equivalente a pestaña SSH en DBeaver) --}}
                    <fieldset class="backup-fieldset">
                        <legend><i class="ti ti-terminal-2 me-1"></i> 2. Conexión SSH (Acceso al Servidor)</legend>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="proj-ssh-host" class="form-label required">Host / IP SSH</label>
                                <input type="text" id="proj-ssh-host" name="ssh_host" class="form-control font-monospace" placeholder="Ej: 23.158.233.64" autocorrect="off" autocapitalize="none" spellcheck="false" required>
                            </div>
                            <div class="col-md-2">
                                <label for="proj-ssh-port" class="form-label required">Puerto SSH</label>
                                <input type="text" id="proj-ssh-port" name="ssh_port" class="form-control font-monospace" inputmode="numeric" value="22" placeholder="22" required>
                            </div>
                            <div class="col-md-3">
                                <label for="proj-ssh-username" class="form-label required">Usuario SSH</label>
                                <input type="text" id="proj-ssh-username" name="ssh_username" class="form-control font-monospace" placeholder="Ej: root" autocorrect="off" autocapitalize="none" spellcheck="false" required>
                            </div>
                            <div class="col-md-3">
                                <label for="proj-ssh-auth-type" class="form-label required text-nowrap">Autenticación</label>
                                <select id="proj-ssh-auth-type" name="ssh_auth_type" class="form-select" required>
                                    <option value="password" selected>Contraseña</option>
                                    <option value="private_key">Llave Privada SSH</option>
                                </select>
                            </div>

                            <div class="col-md-8" id="ssh-password-wrapper">
                                <label for="proj-ssh-password" class="form-label required" id="proj-ssh-password-label">Contraseña SSH</label>
                                <div class="input-group">
                                    <input type="password" id="proj-ssh-password" name="ssh_password" class="form-control font-monospace" autocomplete="new-password" placeholder="Contraseña del usuario SSH">
                                    <button type="button" class="btn btn-outline-secondary toggle-secret-btn" aria-pressed="false" aria-label="Mostrar contraseña SSH">
                                        <i class="ti ti-eye"></i>
                                    </button>
                                </div>
                                <small class="form-hint d-none" id="ssh-password-edit-hint">Deje en blanco para conservar la contraseña SSH guardada.</small>
                            </div>

                            <div class="col-md-4" id="ssh-timeout-wrapper">
                                <label for="proj-ssh-timeout" class="form-label">Timeout SSH (seg.)</label>
                                <input type="text" id="proj-ssh-timeout" name="ssh_timeout" class="form-control" inputmode="numeric" value="15">
                            </div>

                            <div class="col-12 d-none" id="ssh-private-key-wrapper">
                                <div class="row g-3">
                                    <div class="col-md-8">
                                        <label for="proj-ssh-private-key" class="form-label required" id="proj-ssh-key-label">Clave Privada SSH (OpenSSH / PEM)</label>
                                        <textarea id="proj-ssh-private-key" name="ssh_private_key" rows="4" class="form-control font-monospace small" placeholder="-----BEGIN OPENSSH PRIVATE KEY-----&#10;...&#10;-----END OPENSSH PRIVATE KEY-----" spellcheck="false"></textarea>
                                        <small class="form-hint d-none" id="ssh-key-edit-hint">Deje en blanco para conservar la clave privada guardada.</small>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="proj-ssh-passphrase" class="form-label">Passphrase (Opcional)</label>
                                        <div class="input-group">
                                            <input type="password" id="proj-ssh-passphrase" name="ssh_passphrase" class="form-control font-monospace" autocomplete="new-password" placeholder="Si la llave tiene clave">
                                            <button type="button" class="btn btn-outline-secondary toggle-secret-btn" aria-pressed="false" aria-label="Mostrar passphrase">
                                                <i class="ti ti-eye"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </fieldset>

                    {{-- SECCIÓN 3: Base de Datos Remota (equivalente a pestaña General en DBeaver) --}}
                    <fieldset class="backup-fieldset">
                        <legend><i class="ti ti-database me-1"></i> 3. Base de Datos Remota (desde el Servidor SSH)</legend>
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label for="proj-db-host" class="form-label required">Host de BD</label>
                                <input type="text" id="proj-db-host" name="db_host" class="form-control font-monospace" value="127.0.0.1" placeholder="127.0.0.1" autocorrect="off" autocapitalize="none" spellcheck="false" required>
                                <small class="form-hint">Normalmente <code>127.0.0.1</code> o <code>localhost</code></small>
                            </div>
                            <div class="col-md-2">
                                <label for="proj-db-port" class="form-label required">Puerto BD</label>
                                <input type="text" id="proj-db-port" name="db_port" class="form-control font-monospace" inputmode="numeric" value="3306" required>
                            </div>
                            <div class="col-md-3">
                                <label for="proj-db-username" class="form-label required">Usuario BD</label>
                                <input type="text" id="proj-db-username" name="db_username" class="form-control font-monospace" placeholder="Ej: db_jjsystem o root" autocorrect="off" autocapitalize="none" spellcheck="false" required>
                            </div>
                            <div class="col-md-4">
                                <label for="proj-db-password" class="form-label">Contraseña BD</label>
                                <div class="input-group">
                                    <input type="password" id="proj-db-password" name="db_password" class="form-control font-monospace" autocomplete="new-password" placeholder="Contraseña del usuario BD">
                                    <button type="button" class="btn btn-outline-secondary toggle-secret-btn" aria-pressed="false" aria-label="Mostrar contraseña de BD">
                                        <i class="ti ti-eye"></i>
                                    </button>
                                </div>
                                <small class="form-hint d-none" id="db-password-edit-hint">Deje en blanco para conservar la contraseña BD guardada.</small>
                            </div>

                            <div class="col-md-8">
                                <label for="proj-db-name" class="form-label required">Nombre de la Base de Datos</label>
                                <div class="input-group">
                                    <input type="text" id="proj-db-name" name="db_name" class="form-control font-monospace" placeholder="Nombre exacto de la BD (o * para todas)" list="remote-db-datalist" autocorrect="off" autocapitalize="none" spellcheck="false" required>
                                    <datalist id="remote-db-datalist"></datalist>
                                    <button type="button" class="btn btn-outline-primary" id="btn-list-remote-dbs" title="Consultar bases de datos disponibles vía SSH">
                                        <i class="ti ti-list-search me-1"></i> Listar BDs
                                    </button>
                                </div>
                                <small class="form-hint">Pulse <strong>Listar BDs</strong> para detectar automáticamente las bases de datos en el servidor remoto.</small>
                            </div>

                            <div class="col-md-4 d-flex align-items-center pt-md-3">
                                <label class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" id="proj-compress-gzip" name="compress_gzip" value="1" checked>
                                    <span class="form-check-label fw-medium">Comprimir respaldo (.sql.gz)</span>
                                </label>
                            </div>
                        </div>
                    </fieldset>

                    {{-- SECCIÓN 4: Destinos de Entrega (Google Drive y/o Correo Electrónico) --}}
                    <fieldset class="backup-fieldset">
                        <legend><i class="ti ti-send me-1"></i> 4. Destinos de Entrega (Google Drive y/o Correo Electrónico)</legend>
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label for="proj-drive-account" class="form-label">Cuenta de Google Drive (Opcional)</label>
                                <select id="proj-drive-account" name="drive_account_id" class="form-select">
                                    <option value="">-- No guardar en Google Drive --</option>
                                    @foreach($driveAccounts as $acc)
                                        <option value="{{ $acc->id }}">
                                            {{ $acc->name }} {{ $acc->google_email ? '(' . $acc->google_email . ')' : '(Pendiente OAuth)' }}
                                        </option>
                                    @endforeach
                                </select>
                                <small class="form-hint">
                                    <a href="{{ route('drive.index') }}" class="text-primary">Administrar o agregar cuentas en Google Drive →</a>
                                </small>
                            </div>
                            <div class="col-md-7">
                                <label for="proj-drive-folder-id" class="form-label">Carpeta Destino en Drive (Opcional)</label>
                                <div class="input-group">
                                    <input type="text" id="proj-drive-folder-id" name="drive_folder_id" class="form-control font-monospace" placeholder="Ej: BackupsServidor/inversiones_kombi o URL de Drive" autocorrect="off" autocapitalize="none" spellcheck="false">
                                    <input type="hidden" id="proj-drive-folder-name" name="drive_folder_name" value="">
                                    <button type="button" class="btn btn-outline-primary" id="btn-pick-project-drive-folder">
                                        <i class="ti ti-folder-search me-1"></i> Elegir Carpeta
                                    </button>
                                </div>
                                <small class="form-hint" id="proj-drive-folder-label-hint">Acepta ruta (ej: <code>BackupsServidor/inversiones_kombi</code>), URL completa de Drive, ID o el botón «Elegir Carpeta».</small>
                            </div>

                            <div class="col-12">
                                <hr class="my-1">
                            </div>

                            <div class="col-md-5 d-flex align-items-center">
                                <label class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" id="proj-send-email" name="send_email" value="1">
                                    <span class="form-check-label fw-bold text-dark">
                                        <i class="ti ti-mail text-primary me-1"></i>Enviar respaldo por correo electrónico
                                    </span>
                                </label>
                            </div>
                            <div class="col-md-7" id="email-recipients-wrapper">
                                <label for="proj-email-recipients" class="form-label" id="proj-email-recipients-label">Correo(s) Destinatario(s)</label>
                                <input type="text" id="proj-email-recipients" name="email_recipients" class="form-control" placeholder="Ej: correo@empresa.com (separe varios con coma)" autocorrect="off" autocapitalize="none" spellcheck="false">
                                <small class="form-hint">Adjunta el respaldo automáticamente (hasta 20 MB) o envía el enlace de Google Drive si es mayor.</small>
                            </div>

                            <div class="col-md-4">
                                <label for="proj-retention-count" class="form-label">Retención (respaldos a conservar)</label>
                                <input type="text" id="proj-retention-count" name="retention_count" class="form-control" inputmode="numeric" value="7">
                                <small class="form-hint"><code>0</code> = conservar todos sin eliminar antiguos.</small>
                            </div>
                            <div class="col-md-8 d-flex align-items-center pt-md-3">
                                <label class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" id="proj-keep-local" name="keep_local_copy" value="1">
                                    <span class="form-check-label fw-medium">Mantener también una copia local en el servidor</span>
                                </label>
                            </div>
                        </div>
                    </fieldset>

                    {{-- SECCIÓN 5: Programación Automática --}}
                    <fieldset class="backup-fieldset mb-0">
                        <legend><i class="ti ti-clock-check me-1"></i> 5. Programación Automática (Tarea Programada)</legend>
                        <div class="row g-3 align-items-end">
                            <div class="col-12">
                                <label class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" id="proj-schedule-enabled" name="schedule_enabled" value="1">
                                    <span class="form-check-label fw-bold text-dark">Habilitar respaldo automático programado</span>
                                </label>
                            </div>

                            <div class="col-md-3 schedule-config-col">
                                <label for="proj-schedule-frequency" class="form-label">Frecuencia</label>
                                <select id="proj-schedule-frequency" name="schedule_frequency" class="form-select">
                                    <option value="daily" selected>Diario</option>
                                    <option value="weekly">Semanal</option>
                                    <option value="monthly">Mensual</option>
                                    <option value="custom_cron">Cron Personalizado</option>
                                </select>
                            </div>

                            <div class="col-md-3 schedule-config-col" id="schedule-time-wrapper">
                                <label for="proj-schedule-time" class="form-label">Hora Programada</label>
                                <input type="time" id="proj-schedule-time" name="schedule_time" class="form-control" value="02:00">
                            </div>

                            <div class="col-md-3 schedule-config-col d-none" id="schedule-dow-wrapper">
                                <label for="proj-schedule-dow" class="form-label">Día de la Semana</label>
                                <select id="proj-schedule-dow" name="schedule_day_of_week" class="form-select">
                                    <option value="0">Domingo</option>
                                    <option value="1" selected>Lunes</option>
                                    <option value="2">Martes</option>
                                    <option value="3">Miércoles</option>
                                    <option value="4">Jueves</option>
                                    <option value="5">Viernes</option>
                                    <option value="6">Sábado</option>
                                </select>
                            </div>

                            <div class="col-md-3 schedule-config-col d-none" id="schedule-dom-wrapper">
                                <label for="proj-schedule-dom" class="form-label">Día del Mes (1-28)</label>
                                <input type="text" id="proj-schedule-dom" name="schedule_day_of_month" class="form-control" inputmode="numeric" value="1">
                            </div>

                            <div class="col-md-5 schedule-config-col d-none" id="schedule-cron-wrapper">
                                <label for="proj-schedule-cron" class="form-label">Expresión Cron (5 campos)</label>
                                <input type="text" id="proj-schedule-cron" name="schedule_cron" class="form-control font-monospace" placeholder="0 2 * * *" autocorrect="off" autocapitalize="none" spellcheck="false">
                            </div>

                            <div class="col-md-3 schedule-config-col">
                                <label for="proj-timezone" class="form-label">Zona Horaria</label>
                                <select id="proj-timezone" name="timezone" class="form-select">
                                    <option value="America/Caracas" selected>America/Caracas (UTC-4)</option>
                                    <option value="America/Bogota">America/Bogota (UTC-5)</option>
                                    <option value="America/Mexico_City">America/Mexico_City (UTC-6)</option>
                                    <option value="America/New_York">America/New_York (EST/EDT)</option>
                                    <option value="America/Argentina/Buenos_Aires">America/Buenos_Aires (UTC-3)</option>
                                    <option value="America/Santiago">America/Santiago</option>
                                    <option value="Europe/Madrid">Europe/Madrid</option>
                                    <option value="UTC">UTC</option>
                                </select>
                            </div>
                        </div>
                    </fieldset>
                </div>

                <div class="modal-footer d-flex flex-wrap gap-2">
                    @can('ejecutar-respaldos')
                    <button type="button" class="btn btn-outline-primary fw-bold me-auto" id="btn-test-draft-connection">
                        <i class="ti ti-plug-connected me-1"></i> COMPROBAR CONEXIÓN SSH Y BD
                    </button>
                    @endcan
                    <button type="button" class="btn btn-danger fw-bold" data-bs-dismiss="modal">CERRAR</button>
                    <button type="submit" class="btn btn-success fw-bold" id="btn-save-project">GUARDAR PROYECTO</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ===================================================================== --}}
{{-- 2. MODAL DETALLE Y LOG DE EJECUCIÓN DE RESPALDO                       --}}
{{-- ===================================================================== --}}
<div class="modal modal-blur fade" id="modal-execution-log" tabindex="-1" role="dialog" aria-labelledby="modal-execution-log-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="modal-execution-log-title">Detalle de Ejecución de Respaldo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="modal-execution-log-body">
                {{-- Cargado dinámicamente --}}
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger fw-bold ms-auto" data-bs-dismiss="modal">CERRAR</button>
            </div>
        </div>
    </div>
</div>

{{-- ===================================================================== --}}
{{-- MODAL DIAGNÓSTICO DETALLADO DE CONEXIÓN SSH / BD / DRIVE              --}}
{{-- ===================================================================== --}}
<div class="modal modal-blur fade" id="modal-diagnostic" tabindex="-1" role="dialog" aria-labelledby="modal-diagnostic-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="modal-diagnostic-title">Diagnóstico de Conexión Remota</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="modal-diagnostic-body" aria-live="polite">
                {{-- Renderizado dinámicamente por backups.js --}}
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger fw-bold ms-auto" data-bs-dismiss="modal">CERRAR</button>
            </div>
        </div>
    </div>
</div>

{{-- ===================================================================== --}}
{{-- MODAL CREAR / EDITAR CUENTA GOOGLE DRIVE                              --}}
{{-- ===================================================================== --}}
<div class="modal modal-blur fade" id="modal-drive" tabindex="-1" role="dialog" aria-labelledby="modal-drive-title" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header py-3">
                <h5 class="modal-title fw-bold" id="modal-drive-title">Configurar Cuenta de Google Drive</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="drive-form" class="backup-modal-form" action="{{ route('respaldos.drive.store') }}" method="POST" aria-labelledby="modal-drive-title">
                @csrf
                <div class="modal-body">
                    <div id="drive-alert-error" class="alert alert-danger d-none mb-3" role="alert" aria-live="assertive">
                        <ul id="drive-error-list" class="mb-0 small"></ul>
                    </div>

                    <div class="alert alert-info small mb-3">
                        <div class="fw-bold mb-1"><i class="ti ti-info-circle me-1"></i>URI de Redirección Autorizada (Google Cloud Console):</div>
                        <div class="d-flex align-items-center gap-2">
                            <code class="flex-fill user-select-all" id="drive-redirect-uri-code">{{ $oauthRedirectUri }}</code>
                            <button type="button" class="btn btn-sm btn-outline-primary btn-copy-target" data-copy-target="#drive-redirect-uri-code">
                                <i class="ti ti-copy"></i> Copiar
                            </button>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label for="drive-name" class="form-label required">Nombre Identificativo</label>
                            <input type="text" id="drive-name" name="name" class="form-control" placeholder="Ej: Drive Personal Respaldos / Drive Cliente X" required>
                        </div>
                        <div class="col-md-6">
                            <label for="drive-client-id" class="form-label required" id="drive-client-id-label">Google OAuth Client ID</label>
                            <input type="text" id="drive-client-id" name="client_id" class="form-control font-monospace" placeholder="xxxx.apps.googleusercontent.com" autocorrect="off" autocapitalize="none" spellcheck="false">
                            <small class="form-hint d-none" id="drive-client-id-hint">Deje en blanco para conservar el Client ID guardado.</small>
                        </div>
                        <div class="col-md-6">
                            <label for="drive-client-secret" class="form-label required" id="drive-client-secret-label">Google OAuth Client Secret</label>
                            <div class="input-group">
                                <input type="password" id="drive-client-secret" name="client_secret" class="form-control font-monospace" autocomplete="new-password" placeholder="GOCSPX-...">
                                <button type="button" class="btn btn-outline-secondary toggle-secret-btn" aria-pressed="false" aria-label="Mostrar Client Secret">
                                    <i class="ti ti-eye"></i>
                                </button>
                            </div>
                            <small class="form-hint d-none" id="drive-client-secret-hint">Deje en blanco para conservar el Client Secret guardado.</small>
                        </div>
                        <div class="col-md-6">
                            <label for="drive-default-folder-id" class="form-label">Carpeta por Defecto (Opcional)</label>
                            <input type="text" id="drive-default-folder-id" name="default_folder_id" class="form-control font-monospace" placeholder="Ej: BackupsServidor o URL/ID de Drive" autocorrect="off" autocapitalize="none" spellcheck="false">
                            <small class="form-hint">Acepta ruta (ej: <code>BackupsServidor</code>), URL o ID de carpeta.</small>
                        </div>
                        <div class="col-md-6">
                            <label for="drive-default-folder-name" class="form-label">Etiqueta de Carpeta (Opcional)</label>
                            <input type="text" id="drive-default-folder-name" name="default_folder_name" class="form-control" placeholder="Ej: BackupsServidor">
                            <small class="form-hint">Nombre descriptivo para identificarla en el listado.</small>
                        </div>
                        <div class="col-12">
                            <label for="drive-refresh-token" class="form-label">Refresh Token Manual (Opcional — si prefiere no usar el botón Conectar Google)</label>
                            <input type="password" id="drive-refresh-token" name="refresh_token" class="form-control font-monospace" autocomplete="new-password" placeholder="Se obtiene automáticamente al pulsar «Conectar Google»">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger fw-bold ms-auto" data-bs-dismiss="modal">CERRAR</button>
                    <button type="submit" class="btn btn-success fw-bold" id="btn-save-drive">GUARDAR CUENTA</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ===================================================================== --}}
{{-- MODAL GUÍA PASO A PASO OAUTH 2.0 GOOGLE DRIVE                         --}}
{{-- ===================================================================== --}}
<div class="modal modal-blur fade" id="modal-drive-guide" tabindex="-1" role="dialog" aria-labelledby="modal-drive-guide-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="modal-drive-guide-title">
                    <i class="ti ti-brand-google-drive text-success me-1"></i>
                    Cómo Conectar Cualquier Cuenta de Google Drive (OAuth 2.0)
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <ol class="d-flex flex-column gap-3 ps-3 mb-0">
                    <li>
                        <strong>Crear o abrir un proyecto en Google Cloud Console:</strong><br>
                        Ingrese a <a href="https://console.cloud.google.com/" target="_blank" rel="noopener noreferrer">console.cloud.google.com</a> y seleccione o cree un proyecto (ej: <em>Automatic Backup</em>).
                    </li>
                    <li>
                        <strong>Habilitar la API de Google Drive:</strong><br>
                        Vaya a <em>APIs y servicios → Biblioteca</em>, busque <strong>Google Drive API</strong> y pulse <strong>Habilitar</strong>.
                    </li>
                    <li>
                        <strong>Configurar la Pantalla de Consentimiento OAuth:</strong><br>
                        En <em>APIs y servicios → Pantalla de consentimiento de OAuth</em>, seleccione tipo <strong>Externo</strong>, complete el nombre de la aplicación y agregue su correo en <em>Usuarios de prueba</em> (o publique la app para que los tokens no caduquen cada 7 días).
                    </li>
                    <li>
                        <strong>Crear Credenciales OAuth 2.0 (Aplicación Web):</strong><br>
                        En <em>Credenciales → Crear credenciales → ID de cliente de OAuth → Aplicación web</em>, agregue en <strong>URI de redirección autorizados</strong> exactamente esta dirección:
                        <div class="mt-2 d-flex align-items-center gap-2 p-2 bg-light rounded border">
                            <code class="flex-fill user-select-all" id="guide-redirect-uri-code">{{ $oauthRedirectUri }}</code>
                            <button type="button" class="btn btn-sm btn-outline-primary btn-copy-target" data-copy-target="#guide-redirect-uri-code">
                                <i class="ti ti-copy me-1"></i> Copiar
                            </button>
                        </div>
                        <div class="text-secondary small mt-1">
                            <strong>Nota en entorno local (Laragon):</strong> Google Cloud requiere <code>http://localhost/...</code> o <code>http://127.0.0.1/...</code> (no acepta dominios <code>.test</code> como URI de redirección).
                        </div>
                    </li>
                    <li>
                        <strong>Guardar y Autorizar en este sistema:</strong><br>
                        Copie el <strong>Client ID</strong> y el <strong>Client Secret</strong>, cree la cuenta aquí y haga clic en el botón verde <strong>Conectar Google</strong>. Podrá iniciar sesión con <strong>cualquier cuenta de Google</strong> y luego seleccionarla en cada proyecto de respaldo.
                    </li>
                </ol>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger fw-bold ms-auto" data-bs-dismiss="modal">CERRAR</button>
            </div>
        </div>
    </div>
</div>

{{-- ===================================================================== --}}
{{-- MODAL EXPLORADOR Y SELECTOR DE CARPETAS GOOGLE DRIVE                  --}}
{{-- ===================================================================== --}}
<div class="modal modal-blur fade" id="modal-drive-folders" tabindex="-1" role="dialog" aria-labelledby="modal-drive-folders-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="modal-drive-folders-title">
                    <i class="ti ti-folder-search text-primary me-1"></i>
                    Carpetas en Google Drive
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-7">
                        <div class="input-group input-group-sm">
                            <input type="search" id="drive-folder-search" class="form-control" placeholder="Buscar carpeta por nombre...">
                            <button type="button" class="btn btn-outline-primary" id="btn-search-drive-folders">
                                <i class="ti ti-search"></i> Buscar
                            </button>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <div class="input-group input-group-sm">
                            <input type="text" id="drive-new-folder-name" class="form-control" placeholder="Nueva carpeta...">
                            <button type="button" class="btn btn-success fw-semibold" id="btn-create-drive-folder">
                                <i class="ti ti-folder-plus me-1"></i> Crear
                            </button>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between mb-2">
                    <div class="small text-secondary" id="drive-folder-breadcrumb">Ubicación: <strong>Raíz de Mi Unidad</strong></div>
                    <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="btn-drive-folder-root">
                        <i class="ti ti-arrow-up me-1"></i> Volver a Raíz
                    </button>
                </div>

                <div id="drive-folders-list" class="list-group" aria-live="polite">
                    {{-- Cargado vía AJAX --}}
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger fw-bold ms-auto" data-bs-dismiss="modal">CERRAR</button>
            </div>
        </div>
    </div>
</div>

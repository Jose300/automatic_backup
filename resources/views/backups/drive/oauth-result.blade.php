<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - Google Drive</title>
    <link href="https://cdn.jsdelivr.net/npm/@tabler/core@latest/dist/css/tabler.min.css" rel="stylesheet"/>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
</head>
<body class="d-flex flex-column bg-light" style="min-height: 100vh;">
    <div class="page page-center my-auto py-4">
        <div class="container-tight">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4 text-center">
                    <div class="mb-3">
                        @if($success)
                            <span class="avatar avatar-lg rounded-circle bg-green-lt text-green">
                                <i class="ti ti-circle-check fs-1"></i>
                            </span>
                        @else
                            <span class="avatar avatar-lg rounded-circle bg-red-lt text-red">
                                <i class="ti ti-alert-triangle fs-1"></i>
                            </span>
                        @endif
                    </div>

                    <h2 class="fw-bold mb-2">{{ $title }}</h2>
                    <p class="text-secondary mb-4">{{ $message }}</p>

                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                        <button type="button" class="btn btn-danger fw-bold" id="btn-close-tab">
                            <i class="ti ti-x me-1"></i> CERRAR PESTAÑA
                        </button>
                        <a href="{{ $returnUrl }}" class="btn btn-success fw-bold">
                            <i class="ti ti-brand-google-drive me-1"></i> IR A GOOGLE DRIVE
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const payload = {
                type: 'drive-oauth-complete',
                success: @json((bool) $success),
                message: @json($message),
            };

            try {
                if (window.opener && !window.opener.closed) {
                    window.opener.postMessage(payload, '*');
                }
            } catch (e) {
                // Cross-origin opener notification fallback
            }

            document.getElementById('btn-close-tab')?.addEventListener('click', function () {
                window.close();
            });

            @if($success)
            setTimeout(function () {
                if (window.opener && !window.opener.closed) {
                    window.close();
                }
            }, 2500);
            @endif
        })();
    </script>
</body>
</html>

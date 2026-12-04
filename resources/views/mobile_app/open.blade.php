<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    @if($platform === 'ios')
        <meta name="apple-itunes-app" content="app-id=6759019905">
    @endif
    <title>Abrir Seguridad Vial</title>
    <link rel="icon" href="{{ asset('icon.ico') }}">
    <style>
        :root {
            color-scheme: light;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            --blue: #0b4f9c;
            --blue-dark: #073b75;
            --ink: #172033;
            --muted: #5f6b7a;
            --line: #dce4ef;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            padding: 24px;
            color: var(--ink);
            background:
                radial-gradient(circle at top, rgba(42, 125, 225, .22), transparent 38%),
                #f4f7fb;
        }

        .card {
            width: min(100%, 470px);
            padding: 32px 24px 24px;
            border: 1px solid rgba(220, 228, 239, .9);
            border-radius: 24px;
            background: rgba(255, 255, 255, .96);
            box-shadow: 0 24px 70px rgba(23, 32, 51, .14);
            text-align: center;
        }

        .logo {
            width: 78px;
            height: 78px;
            padding: 8px;
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 10px 28px rgba(11, 79, 156, .18);
            object-fit: contain;
        }

        h1 {
            margin: 20px 0 10px;
            font-size: clamp(1.55rem, 6vw, 2rem);
            line-height: 1.15;
        }

        p {
            margin: 0 auto;
            max-width: 36ch;
            color: var(--muted);
            line-height: 1.55;
        }

        .status {
            min-height: 24px;
            margin-top: 18px;
            color: var(--blue-dark);
            font-size: .94rem;
            font-weight: 650;
        }

        .actions {
            display: grid;
            gap: 12px;
            margin-top: 16px;
        }

        .button {
            display: inline-flex;
            min-height: 50px;
            align-items: center;
            justify-content: center;
            padding: 12px 18px;
            border: 0;
            border-radius: 14px;
            background: var(--blue);
            color: #fff;
            font: inherit;
            font-weight: 750;
            text-decoration: none;
            cursor: pointer;
        }

        .button:active { transform: translateY(1px); }

        .button.secondary {
            border: 1px solid var(--line);
            background: #fff;
            color: var(--blue-dark);
        }

        .store-links {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 10px 16px;
            margin-top: 20px;
            font-size: .9rem;
        }

        .store-links a, .logout {
            color: var(--blue-dark);
            text-underline-offset: 3px;
        }

        .divider {
            height: 1px;
            margin: 24px 0 18px;
            background: var(--line);
        }

        .logout-form { margin: 0; }

        .logout {
            border: 0;
            background: transparent;
            font: inherit;
            font-size: .9rem;
            cursor: pointer;
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <main class="card">
        <img class="logo" src="{{ asset('icon.ico') }}" alt="Seguridad Vial">
        <h1>Continúa en Seguridad Vial</h1>
        <p>Las cuentas de Perito de la Unidad de Siniestros deben usar la app cuando ingresan desde un celular.</p>

        @if($platform)
            <div id="launch-status" class="status" role="status" aria-live="polite">
                Abriendo la aplicación…
            </div>
            <div class="actions">
                <a id="open-app" class="button" href="{{ $launchUrl }}">Abrir Seguridad Vial</a>
                <a class="button secondary" href="{{ $fallbackUrl }}">Instalar o actualizar la app</a>
            </div>
        @else
            <div class="status">Elige la tienda de tu celular.</div>
        @endif

        <div class="store-links">
            @if($platform !== 'ios')
                <a href="{{ $androidStoreUrl }}">Google Play</a>
                <a href="{{ $androidDownloadUrl }}" download>Descargar APK</a>
            @endif
            @if($platform !== 'android')
                <a href="{{ $iosStoreUrl }}">App Store</a>
            @endif
        </div>

        <div class="divider"></div>

        <form class="logout-form" method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="logout" type="submit">Cerrar sesión y usar otra cuenta</button>
        </form>
    </main>

    @if($platform)
        <script>
            (() => {
                const platform = @json($platform);
                const launchUrl = @json($launchUrl);
                const fallbackUrl = @json($fallbackUrl);
                const openButton = document.getElementById('open-app');
                const status = document.getElementById('launch-status');
                let fallbackTimer = null;

                const cancelFallback = () => {
                    if (fallbackTimer !== null) {
                        window.clearTimeout(fallbackTimer);
                        fallbackTimer = null;
                    }
                };

                const openApp = () => {
                    cancelFallback();
                    status.textContent = 'Abriendo la aplicación…';

                    if (platform === 'ios') {
                        window.location.href = launchUrl;
                        fallbackTimer = window.setTimeout(() => {
                            if (!document.hidden) {
                                window.location.replace(fallbackUrl);
                            }
                        }, 1800);
                        return;
                    }

                    window.location.href = launchUrl;
                };

                document.addEventListener('visibilitychange', () => {
                    if (document.hidden) cancelFallback();
                });
                window.addEventListener('pagehide', cancelFallback);
                window.addEventListener('pageshow', () => {
                    cancelFallback();
                    status.textContent = 'Si la app no se abrió, toca el botón para intentarlo de nuevo.';
                });

                openButton.addEventListener('click', (event) => {
                    event.preventDefault();
                    openApp();
                });

                window.setTimeout(openApp, 120);
            })();
        </script>
    @endif
</body>
</html>

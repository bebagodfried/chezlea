<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @php($appName = filled(config('app.name')) && config('app.name') !== 'Laravel' ? config('app.name') : 'Chez Léa')

        <title>{{ $appName }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600&display=swap" rel="stylesheet" />

        <style>
            :root {
                color-scheme: light;
                --bg: #f6f7f5;
                --surface: #ffffff;
                --text: #1f2a1f;
                --muted: #5f6d5f;
                --border: #dfe6df;
                --accent: #2f7d4f;
                --accent-soft: #eaf4ee;
            }

            * {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 24px;
                font-family: "Instrument Sans", ui-sans-serif, system-ui, -apple-system, sans-serif;
                background: linear-gradient(180deg, #f8faf7 0%, var(--bg) 100%);
                color: var(--text);
            }

            .card {
                width: min(100%, 640px);
                background: var(--surface);
                border: 1px solid var(--border);
                border-radius: 16px;
                padding: 40px 32px;
                box-shadow: 0 10px 30px rgba(31, 42, 31, 0.04);
            }

            .eyebrow {
                margin: 0 0 12px;
                font-size: 13px;
                font-weight: 600;
                letter-spacing: 0.08em;
                text-transform: uppercase;
                color: var(--accent);
            }

            h1 {
                margin: 0;
                font-size: clamp(32px, 5vw, 44px);
                line-height: 1.1;
                font-weight: 600;
            }

            .lead {
                margin: 16px 0 0;
                font-size: 17px;
                line-height: 1.7;
                color: var(--muted);
                max-width: 38rem;
            }

            .status {
                margin-top: 28px;
                display: inline-flex;
                align-items: center;
                gap: 10px;
                padding: 10px 14px;
                border-radius: 999px;
                background: var(--accent-soft);
                color: #245f3c;
                font-size: 14px;
                font-weight: 500;
            }

            .dot {
                width: 9px;
                height: 9px;
                border-radius: 50%;
                background: #3a9a61;
                box-shadow: 0 0 0 4px rgba(58, 154, 97, 0.12);
                flex-shrink: 0;
            }

            .footer {
                margin-top: 32px;
                padding-top: 20px;
                border-top: 1px solid var(--border);
                font-size: 14px;
                color: var(--muted);
            }

            @media (max-width: 480px) {
                .card {
                    padding: 28px 22px;
                }
            }
        </style>
    </head>
    <body>
        <main class="card">
            <p class="eyebrow">Restaurant</p>
            <h1>{{ $appName }}</h1>
            <p class="lead">
                Bienvenue sur l'interface d'accueil de {{ $appName }}. Cette application centralise la gestion du restaurant.
            </p>

            <div class="status" aria-label="État du service">
                <span class="dot" aria-hidden="true"></span>
                Service disponible
            </div>

            <p class="footer">
                Commandes, inventaire, caisse et rapports au même endroit.
            </p>
        </main>
    </body>
</html>

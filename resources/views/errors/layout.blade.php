@php
    // UI-P1-4 (audit E-01): one KPJaya error page for 403, 404, 419, 500 and 503. Plain Blade, not Inertia, because
    // permission middleware and missing routes fail before the Inertia app and its shared data exist.
    $appearance = request()->cookie('appearance', 'system');
    $appearance = in_array($appearance, ['light', 'dark', 'system'], true) ? $appearance : 'system';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-appearance="{{ $appearance }}" @class(['dark' => $appearance === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title') — KPJaya</title>
        <style>
            html {
                color-scheme: light;
                background: #f5f5f7;
                color: #1d1d1f;
                font-family: ui-sans-serif, system-ui, sans-serif;
                --muted: #6e6e73;
                --card: #fff;
            }
            html[data-appearance="dark"] {
                color-scheme: dark;
                background: #0a0a0a;
                color: #f5f5f7;
                --muted: #a1a1a6;
                --card: #1c1c1e;
            }
            @media (prefers-color-scheme: dark) {
                html[data-appearance="system"] {
                    color-scheme: dark;
                    background: #0a0a0a;
                    color: #f5f5f7;
                    --muted: #a1a1a6;
                    --card: #1c1c1e;
                }
            }
            * { box-sizing: border-box; }
            body { margin: 0; }
            main {
                display: flex;
                align-items: center;
                justify-content: center;
                min-height: 100vh;
                min-height: 100dvh;
                padding: 24px;
            }
            .card {
                width: 100%;
                max-width: 440px;
                padding: 32px;
                border-radius: 24px;
                background: var(--card);
                text-align: center;
            }
            .code { margin: 0; font-size: 14px; font-weight: 600; color: var(--muted); }
            h1 { margin: 8px 0 0; font-size: 22px; line-height: 1.3; font-weight: 600; }
            p { margin: 8px 0 0; font-size: 15px; line-height: 1.5; color: var(--muted); }
            .back {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-height: 44px;
                margin-top: 24px;
                padding: 0 20px;
                border-radius: 999px;
                background: #006ae0;
                color: #fff;
                font-size: 15px;
                font-weight: 600;
                text-decoration: none;
            }
            .back:focus-visible { outline: 2px solid #007aff; outline-offset: 2px; }
        </style>
    </head>
    <body>
        <main>
            <div class="card">
                <p class="code">@yield('code')</p>
                <h1>@yield('title')</h1>
                <p>@yield('message')</p>
                <a class="back" href="/my-day">Back to My day</a>
            </div>
        </main>
    </body>
</html>

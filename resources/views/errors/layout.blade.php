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
                --ink: #1d1d1f;
                --muted: #6e6e73;
                --card: #fff;
            }
            html[data-appearance="dark"] {
                color-scheme: dark;
                background: #0b0b0d;
                color: #f5f5f7;
                --ink: #f5f5f7;
                --muted: #a1a1a6;
                --card: #141416;
            }
            @media (prefers-color-scheme: dark) {
                html[data-appearance="system"] {
                    color-scheme: dark;
                    background: #0b0b0d;
                    color: #f5f5f7;
                    --ink: #f5f5f7;
                --muted: #a1a1a6;
                    --card: #141416;
                }
            }
            * { box-sizing: border-box; }
            body { margin: 0; }
            main {
                position: relative;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                min-height: 100vh;
                min-height: 100dvh;
                padding: 80px 16px 32px;
            }
            .brand {
                position: absolute;
                top: 24px;
                left: 24px;
                display: flex;
                align-items: center;
                gap: 12px;
                font-size: 18px;
                font-weight: 600;
            }
            .brand img { border-radius: 50%; }
            .clock { margin-bottom: 20px; text-align: center; font-weight: 500; color: var(--muted); }
            .clock b { display: block; font-size: 72px; line-height: 1; font-weight: 700; letter-spacing: -.05em; font-variant-numeric: tabular-nums; color: var(--ink); }
            .card {
                width: 100%;
                max-width: 430px;
                padding: 28px;
                border-radius: 24px;
                background: var(--card);
            }
            .code { margin: 0; font-size: 14px; font-weight: 600; color: var(--muted); }
            h1 { margin: 4px 0 0; font-size: 24px; line-height: 1.3; font-weight: 600; }
            p { margin: 8px 0 0; font-size: 15px; line-height: 1.5; color: var(--muted); }
            .back {
                display: flex;
                align-items: center;
                justify-content: center;
                min-height: 48px;
                margin-top: 24px;
                padding: 0 20px;
                border-radius: 999px;
                background: #006ae0;
                color: #fff;
                font-size: 16px;
                font-weight: 600;
                text-decoration: none;
            }
            .back:focus-visible { outline: 2px solid #007aff; outline-offset: 2px; }
        </style>
    </head>
    <body>
        <main>
            <div class="brand"><img src="/kp-mark-56.png" alt="" width="36" height="36">KPJaya</div>
            <div class="clock"><b id="time">{{ now('Asia/Kuala_Lumpur')->format('H:i') }}</b><span id="date">{{ now('Asia/Kuala_Lumpur')->format('l, j F') }}</span></div>
            <div class="card">
                <p class="code">@yield('code')</p>
                <h1>@yield('title')</h1>
                <p>@yield('message')</p>
                <a class="back" href="/my-day">Back to My day</a>
            </div>
        </main>
        <script>
            (function tick() {
                var now = new Date();
                var clinic = function (options) {
                    options.timeZone = 'Asia/Kuala_Lumpur';
                    return new Intl.DateTimeFormat('en-GB', options).format(now);
                };
                document.getElementById('time').textContent = clinic({ hour: '2-digit', minute: '2-digit' });
                document.getElementById('date').textContent = clinic({ weekday: 'long', day: 'numeric', month: 'long' });
                setTimeout(tick, 1000);
            })();
        </script>
    </body>
</html>

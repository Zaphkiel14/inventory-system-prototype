{{--
Shared frame for the plain-language error pages. Self-contained on purpose: no Livewire, no database, no auth,
no @vite (the asset manifest may be missing) and never any exception details.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') | {{ config('app.name', 'Inventory') }}</title>
    <style>
        :root { color-scheme: light dark; --bg: #fafafa; --card: #fff; --text: #262626; --muted: #525252; --line: #e5e5e5; --brand: #059669; --brand-text: #fff; }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #171717; --card: #262626; --text: #fafafa; --muted: #d4d4d4; --line: #404040; --brand: #10b981; --brand-text: #052e1f; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1rem;
            background: var(--bg); color: var(--text); font-family: "Instrument Sans", ui-sans-serif, system-ui, sans-serif; line-height: 1.5; }
        main { width: 100%; max-width: 30rem; padding: 2rem 1.5rem; background: var(--card); border: 1px solid var(--line); border-radius: 0.75rem; }
        .code { margin: 0 0 0.5rem; font-size: 0.875rem; font-weight: 600; color: var(--muted); letter-spacing: 0.04em; }
        h1 { margin: 0 0 0.75rem; font-size: 1.5rem; line-height: 1.25; }
        p { margin: 0 0 1.5rem; color: var(--muted); }
        .actions { display: flex; flex-wrap: wrap; gap: 0.75rem; }
        a.button { display: inline-block; padding: 0.625rem 1rem; border-radius: 0.5rem; background: var(--brand); color: var(--brand-text);
            font-weight: 600; font-size: 0.875rem; text-decoration: none; }
        a.link { display: inline-block; padding: 0.625rem 0.25rem; color: var(--text); font-size: 0.875rem; font-weight: 500; }
        a:focus-visible { outline: 3px solid var(--brand); outline-offset: 2px; }
    </style>
</head>
<body>
    <main>
        <p class="code">@yield('code')</p>
        <h1>@yield('heading')</h1>
        <p>@yield('message')</p>
        <div class="actions">
            @hasSection('actions')
                @yield('actions')
            @else
                <a class="button" href="{{ url('/dashboard') }}">Go to the dashboard</a>
                <a class="link" href="{{ url('/') }}">Go to the home page</a>
            @endif
        </div>
    </main>
</body>
</html>

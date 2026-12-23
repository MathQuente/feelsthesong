{{--
    The error screens. They stand alone on purpose, with no database, session, Vite build or script:
    they must draw when the rest does not. The colours are copies of app.css and festive.css.
--}}
@php
    $theme = \App\Support\Theme::resolve(request()->cookie(\App\Support\Theme::COOKIE));
    $bar = function (int $i): int {
        $envelope = exp(-(($i - 23.5) / 17) ** 2);

        return (int) round(6 + 94 * $envelope * (0.3 + 0.7 * abs(sin($i * 0.43) * cos($i * 0.17 + 1))));
    };
@endphp
<!DOCTYPE html>
<html lang="pt-BR" data-theme="{{ $theme }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>@yield('title') - FeelsTheSong</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
{{ rescue(fn () => app(\Illuminate\Foundation\Vite::class)->fonts(), '', false) }}
<style>
:root{--page:#fdfdfc;--raised:#f5f5f4;--ink:#1b1b18;--muted:#706f6c;--brand:#2f5bea;--on-brand:#fff;--action:var(--brand);--on-action:var(--on-brand);color-scheme:light dark}
:root[data-theme='light']{color-scheme:light}
:root[data-theme='dark']{--page:#0a0a0a;--raised:#262626;--ink:#ededec;--muted:#a1a09a;--brand:#7c9bff;--on-brand:#0a0a0a;color-scheme:dark}
@media (prefers-color-scheme:dark){:root[data-theme='system']{--page:#0a0a0a;--raised:#262626;--ink:#ededec;--muted:#a1a09a;--brand:#7c9bff;--on-brand:#0a0a0a}}
:root[data-theme='natal']{--page:#0d1f17;--raised:#1d3b2d;--ink:#f4efe3;--muted:#a9bfb2;--brand:#ecc667;--action:#c4303d;--on-action:#ffffff;color-scheme:dark}
:root[data-theme='anonovo']{--page:#0a1026;--raised:#1c2750;--ink:#f7f4ea;--muted:#aab4d4;--brand:#f2d27a;--action:#f2d27a;--on-action:#1c1503;color-scheme:dark}
:root[data-theme='carnaval']{--page:#1d0b33;--raised:#3a1b5e;--ink:#fbf3ff;--muted:#c6b0e0;--brand:#ffd23f;--action:#c4147a;--on-action:#ffffff;color-scheme:dark}
*{box-sizing:border-box;margin:0;padding:0}
html,body{overflow-x:clip}
body{min-height:100vh;min-height:100dvh;display:flex;flex-direction:column;padding:24px;background:var(--page);color:var(--ink);font-family:'Instrument Sans',ui-sans-serif,system-ui,sans-serif;line-height:1.5}
a:focus-visible{outline:2px solid var(--brand);outline-offset:3px}
.brand{align-self:flex-start;display:flex;align-items:center;min-height:44px;border-radius:8px}
.brand img{height:28px}
main{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:24px 0 40px}
.wave{width:100%;max-width:560px;height:120px;display:flex;align-items:center;gap:4px}
.wave i{flex:1;max-width:6px;border-radius:99px;background:color-mix(in oklab,var(--brand) 45%,transparent)}
.code{flex:none;padding:0 16px;font-size:3.5rem;font-weight:700;letter-spacing:-.02em;font-variant-numeric:tabular-nums;line-height:1}
h1{margin-top:24px;font-size:clamp(1.6rem,6vw,2.75rem);line-height:1.1;letter-spacing:-.02em;text-wrap:balance;max-width:18ch;overflow-wrap:anywhere}
.text{margin-top:12px;max-width:38ch;color:var(--muted);text-wrap:pretty}
.actions{margin-top:32px;display:flex;flex-direction:column;align-items:center;gap:8px}
.actions a{display:inline-flex;align-items:center;justify-content:center;white-space:nowrap;text-decoration:none;transition:background-color .15s,scale .15s}
.primary{min-height:52px;padding:0 28px;border-radius:12px;background:var(--action);color:var(--on-action);font-weight:600}
.primary:hover{background:color-mix(in oklab,var(--action),var(--ink) 14%)}
.quiet{min-height:44px;padding:0 12px;border-radius:8px;color:var(--muted)}
.quiet:hover{color:var(--ink);background:var(--raised)}
@media (prefers-reduced-motion:no-preference){.actions a:active{scale:.98}}
@media (max-width:460px){.code{font-size:2.5rem;padding:0 10px}.wave{height:88px;gap:3px}.wave i:nth-child(odd){display:none}}
</style>
</head>
<body>
<a class="brand" href="/">
    <picture>
        @if ($theme === 'system')
            <source media="(prefers-color-scheme: dark)" srcset="/brand/logo-dark.svg">
        @endif
        <img src="/brand/{{ in_array($theme, ['system', 'light'], true) ? 'logo' : 'logo-dark' }}.svg" alt="FeelsTheSong, início">
    </picture>
</a>
<main>
    <div class="wave">
        @for ($i = 0; $i < 48; $i++)
            @if ($i === 24)
                <span class="code">@yield('code')</span>
            @endif
            <i style="height:{{ $bar($i) }}%" aria-hidden="true"></i>
        @endfor
    </div>
    <h1>@yield('title')</h1>
    <p class="text">@yield('message')</p>
    <div class="actions">@yield('actions')</div>
</main>
</body>
</html>

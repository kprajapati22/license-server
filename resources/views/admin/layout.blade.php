<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin') · License server</title>
    <style>
        :root { --bg:#f6f7f9; --card:#fff; --text:#1f2430; --muted:#6b7280; --line:#e5e7eb; --brand:#4f46e5; --brand-d:#4338ca; --ok:#047857; --ok-bg:#ecfdf5; --warn:#b45309; --warn-bg:#fffbeb; --bad:#b91c1c; --bad-bg:#fef2f2; }
        @media (prefers-color-scheme: dark) { :root { --bg:#0f1117; --card:#171a23; --text:#e5e7eb; --muted:#9ca3af; --line:#2a2f3c; --brand:#818cf8; --brand-d:#6366f1; --ok:#34d399; --ok-bg:#06281f; --warn:#fbbf24; --warn-bg:#2a1f06; --bad:#f87171; --bad-bg:#2d1111; } }
        * { box-sizing:border-box; }
        body { margin:0; font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; background:var(--bg); color:var(--text); }
        a { color:var(--brand); text-decoration:none; } a:hover { text-decoration:underline; }
        header { background:var(--card); border-bottom:1px solid var(--line); }
        .bar { max-width:1100px; margin:0 auto; padding:0 20px; display:flex; align-items:center; gap:24px; height:56px; }
        .bar strong { font-size:15px; }
        nav { display:flex; gap:4px; flex:1; }
        nav a { color:var(--muted); padding:6px 10px; border-radius:6px; }
        nav a.on, nav a:hover { color:var(--text); background:var(--bg); text-decoration:none; }
        main { max-width:1100px; margin:24px auto; padding:0 20px; }
        h1 { font-size:20px; margin:0 0 16px; } h2 { font-size:16px; margin:0 0 12px; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:18px; margin-bottom:20px; }
        .grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:16px; margin-bottom:20px; }
        .stat .n { font-size:24px; font-weight:600; } .muted { color:var(--muted); } .small { font-size:12px; }
        table { width:100%; border-collapse:collapse; } th, td { text-align:left; padding:9px 10px; border-bottom:1px solid var(--line); vertical-align:top; }
        th { font-size:12px; text-transform:uppercase; letter-spacing:.03em; color:var(--muted); font-weight:600; }
        tr:last-child td { border-bottom:0; }
        .badge { display:inline-block; padding:1px 8px; border-radius:999px; font-size:12px; font-weight:500; background:var(--bg); color:var(--muted); border:1px solid var(--line); }
        .badge.ok { background:var(--ok-bg); color:var(--ok); border-color:transparent; } .badge.warn { background:var(--warn-bg); color:var(--warn); border-color:transparent; } .badge.bad { background:var(--bad-bg); color:var(--bad); border-color:transparent; }
        .btn { display:inline-block; border:1px solid var(--line); background:var(--card); color:var(--text); padding:6px 12px; border-radius:6px; font:inherit; cursor:pointer; }
        .btn:hover { background:var(--bg); text-decoration:none; } .btn.primary { background:var(--brand); border-color:var(--brand); color:#fff; } .btn.primary:hover { background:var(--brand-d); }
        .btn.danger { color:var(--bad); } .btn.sm { padding:3px 9px; font-size:13px; }
        form.inline { display:inline; }
        label { display:block; font-weight:500; margin-bottom:4px; } .field { margin-bottom:14px; }
        input[type=text], input[type=email], input[type=password], input[type=number], select, textarea { width:100%; padding:8px 10px; border:1px solid var(--line); border-radius:6px; background:var(--card); color:var(--text); font:inherit; }
        textarea { font-family:ui-monospace,Consolas,monospace; font-size:12px; }
        .filters { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px; } .filters input[type=text] { flex:1; min-width:220px; width:auto; } .filters select { width:auto; }
        .flash { padding:10px 14px; border-radius:8px; margin-bottom:16px; background:var(--ok-bg); color:var(--ok); }
        .errors { padding:10px 14px; border-radius:8px; margin-bottom:16px; background:var(--bad-bg); color:var(--bad); }
        .help { font-size:12px; color:var(--muted); margin-top:4px; }
        code, .mono { font-family:ui-monospace,Consolas,monospace; font-size:13px; }
        .pagination { display:flex; gap:6px; list-style:none; padding:0; margin:14px 0 0; } .pagination li > * { display:inline-block; padding:4px 10px; border:1px solid var(--line); border-radius:6px; } .pagination .disabled { opacity:.5; }
        .right { text-align:right; } .row { display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:16px; } .row h1 { margin:0; }
        dl { display:grid; grid-template-columns:160px 1fr; gap:6px 16px; margin:0; } dt { color:var(--muted); }
        @media (max-width:700px) { .bar { flex-wrap:wrap; height:auto; padding:10px 20px; } table { display:block; overflow-x:auto; } dl { grid-template-columns:1fr; } }
    </style>
</head>
<body>
@auth
<header>
    <div class="bar">
        <strong>License server</strong>
        <nav>
            <a href="{{ route('admin.dashboard') }}" @class(['on' => request()->routeIs('admin.dashboard')])>Dashboard</a>
            <a href="{{ route('admin.licenses.index') }}" @class(['on' => request()->routeIs('admin.licenses.*')])>Licenses</a>
            <a href="{{ route('admin.products.index') }}" @class(['on' => request()->routeIs('admin.products.*')])>Products</a>
            <a href="{{ route('admin.releases.index') }}" @class(['on' => request()->routeIs('admin.releases.*')])>Releases</a>
            <a href="{{ route('admin.activity') }}" @class(['on' => request()->routeIs('admin.activity')])>Activity</a>
        </nav>
        <a href="{{ route('admin.account') }}" class="muted small">{{ auth()->user()->email }}</a>
        <form method="post" action="{{ route('admin.logout') }}" class="inline">@csrf<button class="btn sm">Sign out</button></form>
    </div>
</header>
@endauth
<main>
    @auth
        @if (! auth()->user()->hasTwoFactor() && ! request()->routeIs('admin.account'))
            <div class="errors" style="background:var(--warn-bg);color:var(--warn)">Two-factor sign-in is off: a stolen password alone opens this panel. <a href="{{ route('admin.account') }}">Turn it on</a>.</div>
        @endif
    @endauth
    @if (session('status'))<div class="flash">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="errors">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    @yield('content')
</main>
</body>
</html>

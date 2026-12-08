<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ app_identity() }} Database Update</title>
    <style>
        body{font-family:system-ui,sans-serif;background:#f5f6fa;color:#222;margin:0;padding:32px}.card{max-width:850px;margin:auto;background:#fff;border-radius:10px;padding:28px;box-shadow:0 4px 18px #0001}.notice{padding:12px 14px;border-radius:6px;margin:14px 0}.ok{background:#e9f8ee;color:#175b2b}.error{background:#fdecec;color:#8b1d1d;white-space:pre-wrap}.meta{color:#666}.actions{display:flex;gap:10px;flex-wrap:wrap;margin:20px 0}button{border:0;border-radius:5px;background:#6842c2;color:#fff;padding:10px 16px;cursor:pointer}button.secondary{background:#59636e}code{font-size:.9em}li{margin:.35em 0}
    </style>
</head>
<body>
<main class="card">
    <h1>Database update</h1>
    <p class="meta">Environment: <strong>{{ $environment }}</strong></p>

    @if(session('maintenance_success'))<div class="notice ok">{{ session('maintenance_success') }}</div>@endif
    @if(session('maintenance_error'))<div class="notice error">{{ session('maintenance_error') }}</div>@endif
    @if($statusError)<div class="notice error">Migration status could not be read: {{ $statusError }}</div>@endif

    @if(!$statusError && count($pendingMigrations) === 0)
        <div class="notice ok">The database is up to date. No migrations are pending.</div>
    @elseif(!$statusError)
        <p><strong>{{ count($pendingMigrations) }}</strong> migration(s) pending:</p>
        <ul>@foreach($pendingMigrations as $migration)<li><code>{{ $migration }}</code></li>@endforeach</ul>
    @endif

    <div class="actions">
        <form method="post" action="{{ route('maintenance.migrate.run') }}">@csrf<button type="submit">Run database update</button></form>
        <form method="post" action="{{ route('maintenance.clear') }}">@csrf<button class="secondary" type="submit">Clear application caches</button></form>
        @if($environment === 'local')
            <form method="post" action="{{ route('maintenance.debug', ['status' => 'true']) }}">@csrf<button class="secondary" type="submit">Enable local debug</button></form>
            <form method="post" action="{{ route('maintenance.debug', ['status' => 'false']) }}">@csrf<button class="secondary" type="submit">Disable local debug</button></form>
        @endif
    </div>
    <p class="meta">The update runs only after this CSRF-protected form is submitted. Production access requires an active administrator account.</p>
</main>
</body>
</html>

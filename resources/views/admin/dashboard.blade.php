@extends('admin.layout')
@section('title', 'Dashboard')
@section('content')
<h1>Dashboard</h1>

<div class="grid">
    @forelse ($products as $product)
        <div class="card stat" style="margin:0">
            <div class="row" style="margin-bottom:8px">
                <strong>{{ $product->name }}</strong>
                @if ($product->isPreLaunch())<span class="badge warn">Pre-launch</span>@else<span class="badge ok">Item {{ $product->envato_item_id }}</span>@endif
            </div>
            <div class="n">{{ number_format($product->live_installs) }}</div>
            <div class="muted small">live installs</div>
            <div class="small" style="margin-top:8px">
                {{ number_format($product->licenses_count) }} licenses
                @if ($product->revoked_count) · <span style="color:var(--bad)">{{ $product->revoked_count }} revoked</span>@endif
                · latest release {{ $product->latest_release ?? 'none' }}
            </div>
            @if ($product->isPreLaunch())
                <div class="small" style="margin-top:8px"><a href="{{ route('admin.products.edit', $product) }}">Set the Envato item id</a> once the item is approved.</div>
            @endif
        </div>
    @empty
        <div class="card">No products yet. <a href="{{ route('admin.products.create') }}">Add one</a>.</div>
    @endforelse
</div>

<div class="card">
    <h2>Latest activity</h2>
    @if ($recent->isEmpty())
        <p class="muted" style="margin:0">No installs have activated yet.</p>
    @else
    <table>
        <thead><tr><th>Domain</th><th>Product</th><th>Buyer</th><th>Version</th><th>Last seen</th><th>Status</th></tr></thead>
        <tbody>
        @foreach ($recent as $activation)
            <tr>
                <td><a href="{{ route('admin.licenses.show', $activation->license_id) }}">{{ $activation->domain }}</a>@if ($activation->is_local) <span class="badge">local</span>@endif</td>
                <td>{{ $activation->license?->product?->name ?? '–' }}</td>
                <td>{{ $activation->license?->buyer ?? '–' }}</td>
                <td>{{ $activation->app_version ?? '–' }}</td>
                <td class="muted">{{ ($activation->last_seen_at ?? $activation->updated_at)?->diffForHumans() }}</td>
                <td>@if ($activation->deactivated_at)<span class="badge">released</span>@else<span class="badge ok">active</span>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</div>
@endsection

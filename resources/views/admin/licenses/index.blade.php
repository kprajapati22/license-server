@extends('admin.layout')
@section('title', 'Licenses')
@section('content')
<h1>Licenses</h1>

<form method="get" class="filters">
    <input type="text" name="q" value="{{ $q }}" placeholder="Last 4 characters of the code, full code, buyer or domain">
    <select name="product">
        <option value="">All products</option>
        @foreach ($products as $product)<option value="{{ $product->id }}" @selected($productId === $product->id)>{{ $product->name }}</option>@endforeach
    </select>
    <select name="status">
        <option value="">Any status</option>
        <option value="active" @selected($status === 'active')>Active</option>
        <option value="revoked" @selected($status === 'revoked')>Revoked</option>
    </select>
    <button class="btn primary">Search</button>
    @if ($q !== '' || $productId || $status)<a class="btn" href="{{ route('admin.licenses.index') }}">Clear</a>@endif
</form>

<div class="card">
    @if ($licenses->isEmpty())
        <p class="muted" style="margin:0">{{ $q !== '' ? 'No license matches that search.' : 'No licenses yet. They appear here when an install activates a purchase code.' }}</p>
    @else
    <table>
        <thead><tr><th>Code</th><th>Product</th><th>Buyer</th><th>Type</th><th>Support until</th><th>Active domains</th><th>Status</th></tr></thead>
        <tbody>
        @foreach ($licenses as $license)
            <tr>
                <td><a class="mono" href="{{ route('admin.licenses.show', $license) }}">…{{ $license->code_hint }}</a></td>
                <td>{{ $license->product?->name ?? '–' }}</td>
                <td>{{ $license->buyer ?? '–' }}</td>
                <td>{{ $license->license_type ?? '–' }}</td>
                <td>@if ($license->supported_until){{ $license->supported_until->toDateString() }}@if ($license->supported_until->isPast()) <span class="badge warn">expired</span>@endif @else – @endif</td>
                <td>{{ $license->activations->map(fn ($a) => $a->domain.($a->is_local ? ' (local)' : ''))->implode(', ') ?: '–' }}</td>
                <td>@if ($license->isRevoked())<span class="badge bad">revoked</span>@else<span class="badge ok">active</span>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    {{ $licenses->links('pagination::simple-default') }}
    @endif
</div>
@endsection

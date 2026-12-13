@extends('admin.layout')
@section('title', 'License …'.$license->code_hint)
@section('content')
<div class="row">
    <h1>License <span class="mono">…{{ $license->code_hint }}</span> @if ($license->isRevoked())<span class="badge bad">revoked</span>@else<span class="badge ok">active</span>@endif</h1>
    <a href="{{ route('admin.licenses.index') }}">← All licenses</a>
</div>

<div class="card">
    <dl>
        <dt>Product</dt><dd>{{ $license->product?->name ?? '–' }}</dd>
        <dt>Buyer (Envato)</dt><dd>{{ $license->buyer ?? '–' }}</dd>
        <dt>License type</dt><dd>{{ $license->license_type ?? '–' }}</dd>
        <dt>Sold</dt><dd>{{ $license->sold_at?->toDateString() ?? '–' }}</dd>
        <dt>Support until</dt><dd>{{ $license->supported_until?->toDateString() ?? '–' }}@if ($license->supported_until?->isPast()) <span class="badge warn">expired</span>@endif</dd>
        <dt>Last checked with Envato</dt><dd>{{ $license->verified_at?->diffForHumans() ?? '–' }}</dd>
        @if ($license->isRevoked())<dt>Revoked</dt><dd>{{ $license->revoked_at->toDayDateTimeString() }}</dd>@endif
    </dl>
    <div style="margin-top:16px">
        @if ($license->isRevoked())
            <form method="post" action="{{ route('admin.licenses.restore', $license) }}" class="inline">@csrf<button class="btn">Restore license</button></form>
        @else
            <form method="post" action="{{ route('admin.licenses.revoke', $license) }}" class="inline" onsubmit="return confirm('Revoke this license? Its installs stop getting checks and updates.')">@csrf<button class="btn danger">Revoke license</button></form>
        @endif
    </div>
</div>

<div class="card">
    <h2>Domains</h2>
    @if ($license->activations->isEmpty())
        <p class="muted" style="margin:0">Not activated anywhere.</p>
    @else
    <table>
        <thead><tr><th>Domain</th><th>Version</th><th>Activated</th><th>Last seen</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @foreach ($license->activations as $activation)
            <tr>
                <td>{{ $activation->domain }}@if ($activation->is_local) <span class="badge">local</span>@endif</td>
                <td>{{ $activation->app_version ?? '–' }}</td>
                <td class="muted">{{ $activation->created_at?->toDateString() }}</td>
                <td class="muted">{{ $activation->last_seen_at?->diffForHumans() ?? '–' }}</td>
                <td>@if ($activation->deactivated_at)<span class="badge">released {{ $activation->deactivated_at->toDateString() }}</span>@else<span class="badge ok">active</span>@endif</td>
                <td class="right">
                    @unless ($activation->deactivated_at)
                        <form method="post" action="{{ route('admin.licenses.release', [$license, $activation]) }}" class="inline" onsubmit="return confirm(@js('Release '.$activation->domain.'? That install shows the license as inactive, and the code can be activated on another domain.'))">@csrf<button class="btn sm">Release domain</button></form>
                    @endunless
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</div>

<div class="card">
    <h2>Note</h2>
    <form method="post" action="{{ route('admin.licenses.note', $license) }}">
        @csrf
        <div class="field"><textarea name="note" rows="3" maxlength="255" style="font-family:inherit;font-size:14px" placeholder="Support history, refund, anything to remember">{{ old('note', $license->note) }}</textarea></div>
        <button class="btn">Save note</button>
    </form>
</div>
@endsection

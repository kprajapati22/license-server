@extends('admin.layout')
@section('title', 'Activity')
@section('content')
<h1>Activity</h1>

<form method="get" class="filters">
    <input type="text" name="q" value="{{ $q }}" placeholder="License (…abcd), buyer, product, email or IP">
    <select name="group">
        <option value="">Everything</option>
        @foreach ($groups as $key => $label)
            <option value="{{ $key }}" @selected($group === $key)>{{ $label }}</option>
        @endforeach
    </select>
    <button class="btn">Filter</button>
</form>

<div class="card" style="padding:0">
    <table>
        <thead><tr><th>When</th><th>Who</th><th>What</th><th>Details</th><th>IP</th></tr></thead>
        <tbody>
        @forelse ($actions as $action)
            <tr>
                <td class="small" title="{{ $action->created_at }} UTC">{{ $action->created_at->diffForHumans() }}</td>
                <td class="small">{{ $action->actor }}</td>
                <td>
                    <span @class(['badge', 'bad' => str_contains($action->action, 'failed') || in_array($action->action, ['license.revoked', '2fa.disabled', '2fa.reset'], true), 'ok' => $action->action === 'login'])>{{ $action->action }}</span>
                    <div class="small">{{ $action->subject }}</div>
                </td>
                <td class="small mono">@if ($action->details)@foreach ($action->details as $key => $value){{ $key }}: {{ is_scalar($value) || $value === null ? var_export($value, true) : json_encode($value) }}<br>@endforeach @endif</td>
                <td class="small mono">{{ $action->ip }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">Nothing recorded yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $actions->links('pagination::simple-default') }}
@endsection

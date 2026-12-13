@extends('admin.layout')
@section('title', 'Releases')
@section('content')
<h1>Releases</h1>

<form method="get" class="filters">
    <select name="product" onchange="this.form.submit()">
        <option value="">All products</option>
        @foreach ($products as $product)<option value="{{ $product->id }}" @selected($productId === $product->id)>{{ $product->name }}</option>@endforeach
    </select>
    <noscript><button class="btn">Filter</button></noscript>
</form>

<div class="card">
    @if ($releases->isEmpty())
        <p class="muted" style="margin:0">No releases uploaded yet.</p>
    @else
    <table>
        <thead><tr><th>Product</th><th>Version</th><th>Size</th><th>Min PHP</th><th>Uploaded</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @foreach ($releases as $release)
            <tr>
                <td>{{ $release->product?->name ?? '–' }}</td>
                <td class="mono"><strong>{{ $release->version }}</strong></td>
                <td>{{ number_format($release->size / 1048576, 1) }} MB</td>
                <td>{{ $release->min_php ?? '–' }}</td>
                <td class="muted">{{ $release->created_at?->toDateString() }}</td>
                <td>@if ($release->published_at)<span class="badge ok">offered since {{ $release->published_at->toDateString() }}</span>@else<span class="badge">draft</span>@endif</td>
                <td class="right">
                    @if ($release->published_at)
                        <form method="post" action="{{ route('admin.releases.unpublish', $release) }}" class="inline" onsubmit="return confirm(@js('Stop offering '.$release->version.' to installs?'))">@csrf<button class="btn sm danger">Withdraw</button></form>
                    @else
                        <form method="post" action="{{ route('admin.releases.publish', $release) }}" class="inline" onsubmit="return confirm(@js('Offer '.$release->version.' to every install of '.$release->product?->name.'?'))">@csrf<button class="btn sm primary">Publish</button></form>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    {{ $releases->links('pagination::simple-default') }}
    @endif
</div>
<p class="muted small">Upload a signed release zip on the server with <code>php artisan release:add</code>; it checks the signature and adds the release here as a draft.</p>
@endsection

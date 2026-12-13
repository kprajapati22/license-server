@extends('admin.layout')
@section('title', 'Products')
@section('content')
<div class="row">
    <h1>Products</h1>
    <a class="btn primary" href="{{ route('admin.products.create') }}">Add product</a>
</div>

<div class="card">
    @if ($products->isEmpty())
        <p class="muted" style="margin:0">No products yet.</p>
    @else
    <table>
        <thead><tr><th>Name</th><th>Slug</th><th>Envato item</th><th>Signing key</th><th>Licenses</th><th>Releases</th><th></th></tr></thead>
        <tbody>
        @foreach ($products as $product)
            <tr>
                <td><strong>{{ $product->name }}</strong></td>
                <td class="mono">{{ $product->slug }}</td>
                <td>@if ($product->isPreLaunch())<span class="badge warn">pre-launch</span>@else<a href="https://codecanyon.net/item/-/{{ $product->envato_item_id }}" target="_blank" rel="noopener">{{ $product->envato_item_id }}</a>@endif</td>
                <td>{{ $product->public_key ? 'own' : 'default' }}</td>
                <td><a href="{{ route('admin.licenses.index', ['product' => $product->id]) }}">{{ number_format($product->licenses_count) }}</a></td>
                <td><a href="{{ route('admin.releases.index', ['product' => $product->id]) }}">{{ number_format($product->releases_count) }}</a></td>
                <td class="right"><a class="btn sm" href="{{ route('admin.products.edit', $product) }}">Edit</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</div>
<p class="muted small">Pre-launch: the item isn't on sale yet, so purchase codes are not checked and installs continue as "unverified". Set the Envato item id as soon as the item is approved.</p>
@endsection

@extends('admin.layout')
@section('title', $product->exists ? 'Edit '.$product->name : 'Add product')
@section('content')
<div class="row">
    <h1>{{ $product->exists ? 'Edit '.$product->name : 'Add product' }}</h1>
    <a href="{{ route('admin.products.index') }}">← Products</a>
</div>

<div class="card" style="max-width:680px">
    <form method="post" action="{{ $product->exists ? route('admin.products.update', $product) : route('admin.products.store') }}">
        @csrf
        @if ($product->exists) @method('PUT') @endif

        <div class="field">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" value="{{ old('name', $product->name) }}" required maxlength="100">
        </div>

        <div class="field">
            <label for="slug">Slug</label>
            @if ($product->exists)
                <input type="text" id="slug" value="{{ $product->slug }}" disabled>
                <div class="help">Installs send this name, so it can't change.</div>
            @else
                <input type="text" id="slug" name="slug" value="{{ old('slug') }}" required maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="e.g. rankpilot-ai">
                <div class="help">The name installs send (the product's <code>license.product</code> config). Lowercase letters, numbers and dashes.</div>
            @endif
        </div>

        <div class="field">
            <label for="envato_item_id">Envato item id</label>
            <input type="number" id="envato_item_id" name="envato_item_id" value="{{ old('envato_item_id', $product->envato_item_id) }}" min="1" placeholder="Empty = pre-launch">
            <div class="help">The number at the end of the CodeCanyon item URL. Leave empty while the item isn't on sale: purchase codes are then not checked and installs continue as "unverified".</div>
        </div>

        <div class="field">
            <label for="public_key">Release signing key (public, PEM)</label>
            <textarea id="public_key" name="public_key" rows="5" placeholder="-----BEGIN PUBLIC KEY-----">{{ old('public_key') }}</textarea>
            <div class="help">
                Currently: {{ $product->public_key ? 'this product\'s own key' : 'the server\'s default key' }}. Leave empty to keep it.
                @if ($product->public_key)
                    <label style="font-weight:400;margin-top:6px"><input type="checkbox" name="default_key" value="1"> Use the server's default key instead</label>
                @endif
            </div>
        </div>

        <button class="btn primary">{{ $product->exists ? 'Save' : 'Add product' }}</button>
    </form>
</div>
@endsection

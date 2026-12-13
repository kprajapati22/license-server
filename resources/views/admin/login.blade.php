@extends('admin.layout')
@section('title', 'Sign in')
@section('content')
<div class="card" style="max-width:380px;margin:60px auto">
    <h1>License server</h1>
    <form method="post" action="{{ route('admin.login') }}">
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
        </div>
        <div class="field"><label class="muted" style="font-weight:400"><input type="checkbox" name="remember" value="1"> Keep me signed in</label></div>
        <button class="btn primary" style="width:100%">Sign in</button>
    </form>
</div>
@endsection

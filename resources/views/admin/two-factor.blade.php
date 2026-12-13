@extends('admin.layout')
@section('title', 'Two-factor sign-in')
@section('content')
<div class="card" style="max-width:380px;margin:60px auto">
    <h1>Enter your code</h1>
    <p class="muted">Open your authenticator app and type the 6-digit code for the license server.</p>
    <form method="post" action="{{ route('admin.two-factor') }}">
        @csrf
        <div class="field">
            <label for="code">Code</label>
            <input type="text" id="code" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" autofocus>
        </div>
        <button class="btn primary" style="width:100%">Sign in</button>
        <details style="margin-top:16px">
            <summary class="muted small" style="cursor:pointer">Lost your phone? Use a recovery code</summary>
            <div class="field" style="margin-top:10px">
                <label for="recovery_code">Recovery code</label>
                <input type="text" id="recovery_code" name="recovery_code" autocomplete="off" placeholder="xxxxx-xxxxx">
                <div class="help">Each recovery code works once.</div>
            </div>
        </details>
    </form>
    <p style="margin-top:12px"><a href="{{ route('admin.login') }}" class="muted small">Cancel</a></p>
</div>
@endsection

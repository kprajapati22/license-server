@extends('admin.layout')
@section('title', 'Account')
@section('content')
<h1>Account</h1>

<div class="card">
    <dl>
        <dt>Name</dt><dd>{{ $user->name }}</dd>
        <dt>Email</dt><dd>{{ $user->email }}</dd>
        <dt>Last sign-in</dt><dd>{{ $user->last_login_at?->diffForHumans() ?? 'never' }}</dd>
    </dl>
    <p class="help" style="margin-top:12px">Change the password on the server: <code>php artisan admin:create {{ $user->email }}</code></p>
</div>

<div class="card">
    <div class="row">
        <h2 style="margin:0">Two-factor sign-in</h2>
        @if ($user->hasTwoFactor())<span class="badge ok">On</span>@else<span class="badge warn">Off</span>@endif
    </div>

    @if ($recoveryCodes)
        <div class="card" style="background:var(--warn-bg);border-color:transparent">
            <strong>Recovery codes</strong>
            <p class="small">Each one signs you in once without your phone. Keep them in your password manager; they are not shown again.</p>
            <pre class="mono" style="margin:0;columns:2">@foreach ($recoveryCodes as $code){{ $code }}
@endforeach</pre>
        </div>
    @endif

    @if ($user->hasTwoFactor())
        <p>After your password, the panel asks for a code from your authenticator app. Turned on {{ $user->two_factor_confirmed_at->diffForHumans() }}; {{ $recoveryLeft }} recovery codes left.</p>
        <div class="grid" style="margin:0">
            <form method="post" action="{{ route('admin.account.recovery-codes') }}">
                @csrf
                <div class="field"><label for="pw1">Password</label><input type="password" id="pw1" name="password" required autocomplete="current-password"></div>
                <button class="btn">Make new recovery codes</button>
            </form>
            <form method="post" action="{{ route('admin.account.two-factor.disable') }}" onsubmit="return confirm('Turn off two-factor sign-in? Then a password alone opens the panel.')">
                @csrf @method('delete')
                <div class="field"><label for="pw2">Password</label><input type="password" id="pw2" name="password" required autocomplete="current-password"></div>
                <button class="btn danger">Turn off</button>
            </form>
        </div>
    @elseif ($setupSecret)
        <ol>
            <li>Scan this with an authenticator app (Google Authenticator, Authy, 1Password, Microsoft Authenticator).
                <div style="background:#fff;width:216px;padding:8px;border-radius:8px;margin:10px 0;line-height:0">{!! $qr !!}</div>
                <div class="help">Can't scan? Enter this key: <code style="user-select:all">{{ chunk_split($setupSecret, 4, ' ') }}</code></div>
            </li>
            <li style="margin-top:12px">Type the 6-digit code the app shows:
                <form method="post" action="{{ route('admin.account.two-factor.confirm') }}" style="max-width:260px;margin-top:8px">
                    @csrf
                    <div class="field"><input type="text" name="code" inputmode="numeric" maxlength="7" autocomplete="one-time-code" autofocus required></div>
                    <button class="btn primary">Turn on</button>
                </form>
            </li>
        </ol>
        <form method="post" action="{{ route('admin.account.two-factor.cancel') }}">@csrf<button class="btn sm">Cancel</button></form>
    @else
        <p>With two-factor sign-in, a stolen password is not enough: the panel also asks for a code from your phone. This panel can revoke licenses and publish updates to every install, so turn it on.</p>
        <form method="post" action="{{ route('admin.account.two-factor.start') }}">@csrf<button class="btn primary">Set up two-factor sign-in</button></form>
    @endif
</div>
@endsection

<?php

use App\Models\AdminAction;
use App\Models\License;
use App\Models\Product;
use App\Models\User;
use App\Services\HealthCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PragmaRX\Google2FA\Google2FA;

const SEC_PASSWORD = 'correct-horse-battery';

beforeEach(function () {
    $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => SEC_PASSWORD]);
    $this->google2fa = new Google2FA;
});

function enableTwoFactor(User $user): string
{
    $secret = (new Google2FA)->generateSecretKey(32);
    $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => ['aaaaa-bbbbb', 'ccccc-ddddd'], 'two_factor_confirmed_at' => now()])->save();

    return $secret;
}

function passwordStep($test)
{
    return $test->post('/admin/login', ['email' => 'admin@example.com', 'password' => SEC_PASSWORD]);
}

// --- Two-factor sign-in -------------------------------------------------

it('asks for the code after the password, and signs in only with a right one', function () {
    $secret = enableTwoFactor($this->admin);

    passwordStep($this)->assertRedirect('/admin/two-factor');
    $this->assertGuest();
    $this->get('/admin')->assertRedirect('/admin/login');

    $this->post('/admin/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post('/admin/two-factor', ['code' => $this->google2fa->getCurrentOtp($secret)])->assertRedirect('/admin');
    $this->assertAuthenticatedAs($this->admin);

    expect(AdminAction::orderBy('id')->pluck('action')->all())->toBe(['login.2fa_failed', 'login'])
        ->and(AdminAction::latest('id')->first()->details)->toBe(['with' => 'authenticator app']);
});

it('refuses a code that was already used', function () {
    $secret = enableTwoFactor($this->admin);
    $code = $this->google2fa->getCurrentOtp($secret);

    passwordStep($this);
    $this->post('/admin/two-factor', ['code' => $code])->assertRedirect('/admin');
    $this->post('/admin/logout');

    passwordStep($this);
    $this->post('/admin/two-factor', ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('signs in with a recovery code once', function () {
    enableTwoFactor($this->admin);

    passwordStep($this);
    $this->post('/admin/two-factor', ['recovery_code' => 'AAAAA-BBBBB'])->assertRedirect('/admin/account');
    $this->assertAuthenticatedAs($this->admin);
    expect($this->admin->fresh()->two_factor_recovery_codes)->toBe(['ccccc-ddddd']);
    $this->post('/admin/logout');

    passwordStep($this);
    $this->post('/admin/two-factor', ['recovery_code' => 'aaaaa-bbbbb'])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('closes the code step after a few minutes and after too many tries', function () {
    $secret = enableTwoFactor($this->admin);

    passwordStep($this);
    $this->travel(6)->minutes();
    $this->post('/admin/two-factor', ['code' => $this->google2fa->getCurrentOtp($secret)])->assertRedirect('/admin/login');
    $this->assertGuest();

    passwordStep($this);
    foreach (range(1, 5) as $i) {
        $this->post('/admin/two-factor', ['code' => '000000']);
    }
    $this->post('/admin/two-factor', ['code' => $this->google2fa->getCurrentOtp($secret)])
        ->assertSessionHasErrors(['code' => 'Too many attempts. Try again in 60 seconds.']);
    $this->assertGuest();
});

it('cannot reach the code step without the password', function () {
    enableTwoFactor($this->admin);

    $this->get('/admin/two-factor')->assertRedirect('/admin/login');
    $this->post('/admin/two-factor', ['code' => '123456'])->assertRedirect('/admin/login');
    $this->assertGuest();
});

it('turns two-factor sign-in on with a confirming code, and shows recovery codes once', function () {
    $this->actingAs($this->admin)->get('/admin')->assertSee('Two-factor sign-in is off');

    $this->post('/admin/account/two-factor')->assertRedirect('/admin/account');
    $secret = session('admin.2fa_setup');
    $this->get('/admin/account')->assertSee('<svg', false)->assertSee(chunk_split($secret, 4, ' '));

    $this->post('/admin/account/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
    expect($this->admin->fresh()->hasTwoFactor())->toBeFalse();

    $this->post('/admin/account/two-factor/confirm', ['code' => $this->google2fa->getCurrentOtp($secret)])->assertRedirect('/admin/account');
    $codes = session('recovery_codes');
    expect($codes)->toHaveCount(8)
        ->and($this->admin->fresh()->hasTwoFactor())->toBeTrue();

    $this->get('/admin/account')->assertSee($codes[0]);
    $this->get('/admin/account')->assertDontSee($codes[0]);
    $this->get('/admin')->assertDontSee('Two-factor sign-in is off');

    // Stored encrypted, never in plain text.
    $row = DB::table('users')->find($this->admin->id);
    expect($row->two_factor_secret)->not->toContain($secret)
        ->and($row->two_factor_recovery_codes)->not->toContain($codes[0]);
});

it('needs the password to turn it off or make new recovery codes', function () {
    enableTwoFactor($this->admin);
    $this->actingAs($this->admin);

    $this->post('/admin/account/recovery-codes', ['password' => 'wrong'])->assertSessionHasErrors('password');
    $this->post('/admin/account/recovery-codes', ['password' => SEC_PASSWORD])->assertRedirect('/admin/account');
    expect($this->admin->fresh()->two_factor_recovery_codes)->toHaveCount(8)->not->toContain('aaaaa-bbbbb');

    $this->delete('/admin/account/two-factor', ['password' => 'wrong'])->assertSessionHasErrors('password');
    expect($this->admin->fresh()->hasTwoFactor())->toBeTrue();
    $this->delete('/admin/account/two-factor', ['password' => SEC_PASSWORD])->assertRedirect('/admin/account');
    expect($this->admin->fresh()->hasTwoFactor())->toBeFalse()
        ->and(AdminAction::orderBy('id')->pluck('action')->all())->toBe(['2fa.recovery_codes', '2fa.disabled']);
});

it('turns two-factor sign-in off from the server for a lost phone', function () {
    enableTwoFactor($this->admin);

    $this->artisan('admin:2fa-reset', ['email' => 'Admin@Example.com'])->assertSuccessful();

    expect($this->admin->fresh()->hasTwoFactor())->toBeFalse()
        ->and(AdminAction::first()->only('action', 'actor'))->toBe(['action' => '2fa.reset', 'actor' => 'Server command']);
    passwordStep($this)->assertRedirect('/admin');
});

// --- Action log ---------------------------------------------------------

it('records license changes without the purchase code, and shows them', function () {
    $product = Product::create(['slug' => 'rankpilot-ai', 'name' => 'RankPilot AI']);
    $code = '9f8e7d6c-1a2b-1a2b-1a2b-1a2b3c4dabcd';
    $license = License::create([
        'product_id' => $product->id, 'code_hash' => License::hashCode($code), 'code_hint' => 'abcd',
        'buyer' => 'kim_buys', 'license_type' => 'Regular License', 'item_id' => 1, 'verified_at' => now(),
    ]);

    $this->actingAs($this->admin)->post("/admin/licenses/{$license->id}/revoke");
    $this->post("/admin/licenses/{$license->id}/restore");

    $actions = AdminAction::orderBy('id')->get();
    expect($actions->pluck('action')->all())->toBe(['license.revoked', 'license.restored'])
        ->and($actions[0]->subject)->toBe('RankPilot AI license …abcd (kim_buys)')
        ->and($actions[0]->actor)->toBe('admin@example.com')
        ->and($actions->toJson())->not->toContain($code)->not->toContain(License::hashCode($code));

    $this->get('/admin/activity')->assertOk()->assertSee('license.revoked')->assertSee('…abcd (kim_buys)');
    $this->get('/admin/activity?group=login')->assertOk()->assertDontSee('license.revoked');
    $this->get('/admin/activity?q=kim')->assertSee('license.revoked');
});

it('records failed sign-ins and product changes', function () {
    $this->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'wrong']);
    expect(AdminAction::first()->only('action', 'subject', 'actor'))
        ->toBe(['action' => 'login.failed', 'subject' => 'admin@example.com', 'actor' => 'Not signed in']);

    $this->actingAs($this->admin)->post('/admin/products', ['slug' => 'other-app', 'name' => 'Other App']);
    $product = Product::where('slug', 'other-app')->first();
    $this->put("/admin/products/{$product->id}", ['name' => 'Other App', 'envato_item_id' => 123456]);

    expect(AdminAction::latest('id')->first()->only('action', 'details'))
        ->toBe(['action' => 'product.updated', 'details' => ['envato_item_id' => 123456]]);
});

it('keeps the activity page behind the sign-in', function () {
    $this->get('/admin/activity')->assertRedirect('/admin/login');
    $this->get('/admin/account')->assertRedirect('/admin/login');
});

// --- Error emails and health -------------------------------------------

it('emails a logged error once per hour, without the log context', function () {
    config(['license.alert_email' => 'me@example.com', 'mail.default' => 'array']);
    $sent = fn () => app('mailer')->getSymfonyTransport()->messages();

    Log::error('Envato API error', ['status' => 500, 'token' => 'secret-token-value']);
    Log::error('Envato API error', ['status' => 500]);
    Log::warning('Only a warning');

    expect($sent())->toHaveCount(1);
    $mail = $sent()->first()->getOriginalMessage();
    expect($mail->getTo()[0]->getAddress())->toBe('me@example.com')
        ->and($mail->getSubject())->toContain('Error: Envato API error')
        ->and($mail->getTextBody())->toContain('Message: Envato API error')->not->toContain('secret-token-value');

    $this->travel(61)->minutes();
    Log::error('Envato API error');
    expect($sent())->toHaveCount(2);
});

it('sends no error emails without ALERT_EMAIL, and a test email on request', function () {
    config(['license.alert_email' => '', 'mail.default' => 'array']);
    Log::error('Something broke');
    expect(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(0);
    $this->artisan('alert:test')->assertFailed();

    config(['license.alert_email' => 'me@example.com']);
    $this->artisan('alert:test')->assertSuccessful();
    expect(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('reports the database in the uptime check', function () {
    $this->get('/up')->assertOk();
    app(HealthCheck::class)->run(); // the real check passes

    $this->mock(HealthCheck::class)->shouldReceive('run')->andThrow(new RuntimeException('database down'));
    $this->get('/up')->assertStatus(500);
});

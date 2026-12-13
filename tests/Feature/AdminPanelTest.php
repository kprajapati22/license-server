<?php

use App\Models\Activation;
use App\Models\License;
use App\Models\Product;
use App\Models\Release;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

const ADMIN_CODE = '9f8e7d6c-1a2b-1a2b-1a2b-1a2b3c4dabcd';

beforeEach(function () {
    $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'correct-horse-battery']);
    $this->product = Product::create(['slug' => 'rankpilot-ai', 'name' => 'RankPilot AI']);
    $this->license = License::create([
        'product_id' => $this->product->id, 'code_hash' => License::hashCode(ADMIN_CODE), 'code_hint' => 'abcd',
        'buyer' => 'kim_buys', 'license_type' => 'Regular License', 'item_id' => 1, 'verified_at' => now(),
    ]);
    $this->activation = Activation::create([
        'license_id' => $this->license->id, 'domain' => 'kims-blog.com', 'is_local' => false,
        'token_hash' => hash('sha256', 't'), 'app_version' => '1.0.0', 'last_seen_at' => now(),
    ]);
});

it('keeps every admin page behind the sign-in', function (string $method, string $url) {
    $this->call($method, $url)->assertRedirect('/admin/login');
})->with([
    ['GET', '/admin'], ['GET', '/admin/licenses'], ['GET', '/admin/licenses/1'], ['GET', '/admin/products'],
    ['GET', '/admin/products/create'], ['GET', '/admin/releases'], ['POST', '/admin/licenses/1/revoke'],
    ['POST', '/admin/products'], ['POST', '/admin/releases/1/publish'],
]);

it('signs an admin in and out', function () {
    $this->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'correct-horse-battery'])
        ->assertRedirect('/admin');
    $this->assertAuthenticatedAs($this->admin);
    expect($this->admin->fresh()->last_login_at)->not->toBeNull();

    $this->post('/admin/logout')->assertRedirect('/admin/login');
    $this->assertGuest();
});

it('refuses a wrong password and locks out after 5 tries', function () {
    RateLimiter::clear('admin-login:admin@example.com|127.0.0.1');
    foreach (range(1, 5) as $i) {
        $this->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => 'These details do not match an admin.']);
    }
    $this->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'correct-horse-battery'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('shows the dashboard with live installs per product', function () {
    $this->actingAs($this->admin)->get('/admin')
        ->assertOk()
        ->assertSee('RankPilot AI')
        ->assertSee('Pre-launch')
        ->assertSee('kims-blog.com')
        ->assertSee('kim_buys');
});

it('finds licenses by code ending, full code, buyer and domain', function (string $q) {
    License::create(['product_id' => $this->product->id, 'code_hash' => License::hashCode('other'), 'code_hint' => 'zzzz', 'buyer' => 'someone_else', 'item_id' => 1, 'verified_at' => now()]);

    $this->actingAs($this->admin)->get('/admin/licenses?q='.urlencode($q))
        ->assertOk()->assertSee('…abcd')->assertDontSee('…zzzz');
})->with(['abcd', ADMIN_CODE, 'kim_b', 'kims-blog']);

it('never shows the purchase code itself', function () {
    $this->actingAs($this->admin)->get('/admin/licenses/'.$this->license->id)
        ->assertOk()->assertSee('…abcd')->assertDontSee(ADMIN_CODE)->assertDontSee($this->license->code_hash);
});

it('releases a domain, revokes and restores a license, and saves a note', function () {
    $this->actingAs($this->admin);

    $this->post("/admin/licenses/{$this->license->id}/activations/{$this->activation->id}/release")
        ->assertSessionHas('status');
    expect($this->activation->fresh()->deactivated_at)->not->toBeNull();

    $this->post("/admin/licenses/{$this->license->id}/revoke");
    expect($this->license->fresh()->isRevoked())->toBeTrue();
    $this->post("/admin/licenses/{$this->license->id}/restore");
    expect($this->license->fresh()->isRevoked())->toBeFalse();

    $this->post("/admin/licenses/{$this->license->id}/note", ['note' => 'Refund asked on 2026-12-13']);
    expect($this->license->fresh()->note)->toBe('Refund asked on 2026-12-13');
});

it("won't release another license's activation", function () {
    $other = License::create(['product_id' => $this->product->id, 'code_hash' => License::hashCode('x'), 'code_hint' => 'xxxx', 'item_id' => 1, 'verified_at' => now()]);

    $this->actingAs($this->admin)
        ->post("/admin/licenses/{$other->id}/activations/{$this->activation->id}/release")
        ->assertNotFound();
    expect($this->activation->fresh()->deactivated_at)->toBeNull();
});

it('adds a product in pre-launch and ends pre-launch with the item id', function () {
    $this->actingAs($this->admin);

    $this->post('/admin/products', ['slug' => 'other-plugin', 'name' => 'Other Plugin'])
        ->assertRedirect('/admin/products');
    $product = Product::where('slug', 'other-plugin')->firstOrFail();
    expect($product->isPreLaunch())->toBeTrue();

    $this->put("/admin/products/{$product->id}", ['name' => 'Other Plugin Pro', 'envato_item_id' => '55554444'])
        ->assertSessionHas('status');
    expect($product->fresh())->name->toBe('Other Plugin Pro')->envato_item_id->toBe(55554444)
        ->and($product->fresh()->isPreLaunch())->toBeFalse();

    // Emptying the box puts it back in pre-launch; the slug never changes.
    $this->put("/admin/products/{$product->id}", ['name' => 'Other Plugin Pro', 'envato_item_id' => '', 'slug' => 'renamed']);
    expect($product->fresh())->slug->toBe('other-plugin')->envato_item_id->toBeNull();
});

it('validates products', function () {
    $this->actingAs($this->admin);
    Product::where('id', $this->product->id)->update(['envato_item_id' => 123]);

    $this->post('/admin/products', ['slug' => 'Bad Slug!', 'name' => 'X'])->assertSessionHasErrors('slug');
    $this->post('/admin/products', ['slug' => 'rankpilot-ai', 'name' => 'X'])->assertSessionHasErrors('slug');
    $this->post('/admin/products', ['slug' => 'new-one', 'name' => 'X', 'envato_item_id' => 123])->assertSessionHasErrors('envato_item_id');
    $this->post('/admin/products', ['slug' => 'new-one', 'name' => 'X', 'public_key' => 'not a key'])->assertSessionHasErrors('public_key');
});

it('sets and clears a product signing key', function () {
    $this->actingAs($this->admin);
    $pem = trim(file_get_contents(base_path('tests/Fixtures/other-signing.pub')));

    $this->put("/admin/products/{$this->product->id}", ['name' => 'RankPilot AI', 'public_key' => $pem]);
    expect($this->product->fresh()->public_key)->toBe($pem);

    // An empty box keeps the key.
    $this->put("/admin/products/{$this->product->id}", ['name' => 'RankPilot AI', 'public_key' => '']);
    expect($this->product->fresh()->public_key)->toBe($pem);

    $this->put("/admin/products/{$this->product->id}", ['name' => 'RankPilot AI', 'default_key' => '1']);
    expect($this->product->fresh()->public_key)->toBeNull();
});

it('publishes and withdraws a release', function () {
    $release = Release::create([
        'product_id' => $this->product->id, 'version' => '1.0.1', 'path' => 'releases/rankpilot-ai-1.0.1.zip',
        'size' => 1048576, 'sha256' => str_repeat('a', 64), 'signature' => 'sig',
    ]);
    $this->actingAs($this->admin);

    $this->get('/admin/releases')->assertOk()->assertSee('1.0.1')->assertSee('draft');
    $this->post("/admin/releases/{$release->id}/publish");
    expect($release->fresh()->published_at)->not->toBeNull();
    $this->post("/admin/releases/{$release->id}/unpublish");
    expect($release->fresh()->published_at)->toBeNull();
});

it('creates an admin from the command line, asking for the password', function () {
    $this->artisan('admin:create', ['email' => 'Owner@Example.com'])
        ->expectsQuestion('Password (at least 12 characters)', 'a-long-password-1')
        ->expectsQuestion('Same password again', 'a-long-password-1')
        ->assertSuccessful();

    $this->post('/admin/login', ['email' => 'owner@example.com', 'password' => 'a-long-password-1'])->assertRedirect('/admin');

    $this->artisan('admin:create', ['email' => 'x@example.com'])
        ->expectsQuestion('Password (at least 12 characters)', 'short')
        ->assertFailed();
    expect(User::where('email', 'x@example.com')->exists())->toBeFalse();
});

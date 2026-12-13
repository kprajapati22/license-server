<?php

use App\Models\Activation;
use App\Models\License;
use App\Models\Product;
use App\Models\Release;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;

const CODE = '1a2b3c4d-1a2b-1a2b-1a2b-1a2b3c4d5e6f';
const ITEM = 123456;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config(['license.public_key' => base_path('tests/Fixtures/test-signing.pub')]);
    $this->product = Product::create(['slug' => 'rankpilot-ai', 'name' => 'RankPilot AI', 'envato_item_id' => ITEM]);

    // Envato's answer for the sale lookup; a test can replace it.
    $this->envato = fn () => Http::response([
        'item' => ['id' => ITEM, 'name' => 'RankPilot AI'], 'buyer' => 'kim_buys', 'license' => 'Regular License',
        'sold_at' => '2026-11-01T10:00:00+11:00', 'supported_until' => '2027-05-01T10:00:00+10:00',
    ]);
    Http::fake(['api.envato.com/*' => fn () => ($this->envato)()]);
});

function activate(object $test, string $domain, string $code = CODE): TestResponse
{
    return $test->postJson('/api/v1/licenses/activate', ['purchase_code' => $code, 'domain' => $domain, 'install_id' => '4f1c2a8e-8b6d-4f61-9a39-2d9b8c3e1f00', 'app_version' => '1.0.3']);
}

function creds(string $token, string $domain = 'my-blog.com', array $extra = []): array
{
    return ['purchase_code' => CODE, 'domain' => $domain, 'token' => $token, 'app_version' => '1.0.3', ...$extra];
}

it('activates a real sale on one domain and never stores the code', function () {
    $response = activate($this, 'my-blog.com')->assertOk()
        ->assertJson(['status' => 'active', 'buyer' => 'kim_buys', 'license_type' => 'Regular License']);

    expect($response->json('token'))->toHaveLength(48);
    $license = License::sole();
    expect($license->code_hint)->toBe('5e6f')
        ->and(json_encode(License::all()->toArray()))->not->toContain('1a2b3c4d-')
        ->and(Activation::sole()->token_hash)->toBe(hash('sha256', $response->json('token')));

    Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer test-envato-token') && $r['code'] === CODE);
});

it('refuses codes that are not a sale of this item', function (callable $answer) {
    $this->envato = $answer;

    activate($this, 'my-blog.com')->assertStatus(422)->assertJson(['error' => 'invalid_code']);
    expect(License::count())->toBe(0);
})->with([
    'unknown code' => [fn () => Http::response(['error' => 404], 404)],
    'another item' => [fn () => Http::response(['item' => ['id' => 999], 'buyer' => 'x'])],
]);

it('throttles activation attempts per IP, so codes cannot be guessed', function () {
    foreach (range(1, 10) as $i) {
        activate($this, 'my-blog.com');
    }
    activate($this, 'my-blog.com')->assertStatus(429);
});

it('allows one live domain per code, plus local and staging copies', function () {
    $this->withoutMiddleware(ThrottleRequests::class); // many calls from one IP in this test
    activate($this, 'https://www.My-Blog.com/')->assertOk();

    activate($this, 'other-site.com')->assertStatus(409)->assertJson(['error' => 'domain_taken', 'domain' => 'my-blog.com']);
    activate($this, 'localhost')->assertOk();
    activate($this, 'rankpilot.test')->assertOk();
    activate($this, '192.168.1.20')->assertOk();
    activate($this, 'staging.my-blog.com')->assertOk();
    activate($this, 'my-blog.com')->assertOk(); // re-install on the same domain

    expect(Activation::where('is_local', false)->pluck('domain')->all())->toBe(['my-blog.com']);
});

it('lets the buyer move the code: deactivate, then activate elsewhere', function () {
    $token = activate($this, 'my-blog.com')->json('token');

    $this->postJson('/api/v1/licenses/deactivate', creds('wrong'))->assertStatus(403)->assertJson(['error' => 'invalid_token']);
    $this->postJson('/api/v1/licenses/deactivate', creds($token))->assertOk();
    activate($this, 'new-home.com')->assertOk();

    $this->postJson('/api/v1/licenses/check', creds($token))->assertStatus(403)->assertJson(['error' => 'invalid_token']);
});

it('checks an install, and refuses a revoked license', function () {
    $token = activate($this, 'my-blog.com')->json('token');
    $this->postJson('/api/v1/licenses/check', creds($token, extra: ['app_version' => '1.0.4']))->assertOk()->assertJson(['status' => 'active']);
    expect(Activation::sole()->app_version)->toBe('1.0.4');

    Artisan::call('license:revoke', ['code' => CODE]);
    $this->postJson('/api/v1/licenses/check', creds($token))->assertStatus(403)->assertJson(['error' => 'revoked']);
    activate($this, 'my-blog.com')->assertStatus(403)->assertJson(['error' => 'revoked']);
});

it('keeps known licenses working while Envato is down, but needs Envato for new ones', function () {
    activate($this, 'my-blog.com')->assertOk();
    License::query()->update(['verified_at' => now()->subDays(30)]);
    $this->envato = fn () => Http::response('', 500);

    activate($this, 'my-blog.com')->assertOk();
    activate($this, 'my-blog.com', 'ffffffff-1a2b-1a2b-1a2b-1a2b3c4d5e6f')->assertStatus(503)->assertJson(['error' => 'envato_unavailable']);
});

it('revokes a license whose sale disappeared from Envato (refund)', function () {
    activate($this, 'my-blog.com')->assertOk();
    License::query()->update(['verified_at' => now()->subDays(30)]);
    $this->envato = fn () => Http::response([], 404);

    activate($this, 'my-blog.com')->assertStatus(422);
    expect(License::sole()->revoked_at)->not->toBeNull();
});

it('lets support release a code from the command line', function () {
    activate($this, 'my-blog.com')->assertOk();

    Artisan::call('license:release', ['code' => CODE]);

    activate($this, 'new-home.com')->assertOk();
});

// ---- Releases ---------------------------------------------------------------

function signedZip(string $version, string $content = 'zip-bytes', string $slug = 'rankpilot-ai'): string
{
    $zip = sys_get_temp_dir().'/'.$slug.'-'.$version.'-'.bin2hex(random_bytes(3)).'.zip';
    file_put_contents($zip, $content);
    openssl_sign("{$slug}\n{$version}\n".hash('sha256', $content), $sig, (string) file_get_contents(base_path('tests/Fixtures/test-signing.key')), OPENSSL_ALGO_SHA256);
    file_put_contents($zip.'.sig', base64_encode($sig));

    return $zip;
}

it('only accepts release packages signed by the author', function () {
    $zip = signedZip('1.0.4');
    file_put_contents($zip, 'swapped');

    expect(Artisan::call('release:add', ['zip' => $zip, '--ver' => '1.0.4']))->toBe(1)
        ->and(Release::count())->toBe(0);
});

it('offers the newest published release with a short-lived download link', function () {
    $token = activate($this, 'my-blog.com')->json('token');
    Artisan::call('release:add', ['zip' => signedZip('1.0.4', 'v104'), '--ver' => '1.0.4', '--changelog' => 'Fixes']);
    Artisan::call('release:add', ['zip' => signedZip('1.1.0', 'v110'), '--ver' => '1.1.0', '--draft' => true]);

    $update = $this->postJson('/api/v1/updates/latest', creds($token))->assertOk()->json('update');
    expect($update)->toMatchArray(['version' => '1.0.4', 'changelog' => 'Fixes', 'size' => 4, 'sha256' => hash('sha256', 'v104')]);

    $path = parse_url($update['download_url'], PHP_URL_PATH).'?'.parse_url($update['download_url'], PHP_URL_QUERY);
    expect($this->get($path)->assertOk()->streamedContent())->toBe('v104');
    $this->get(parse_url($update['download_url'], PHP_URL_PATH))->assertForbidden(); // unsigned

    // Already on the newest: nothing to offer. Unknown install: refused.
    $this->postJson('/api/v1/updates/latest', creds($token, extra: ['app_version' => '1.0.4']))->assertOk()->assertJson(['update' => null]);
    $this->postJson('/api/v1/updates/latest', creds('wrong'))->assertStatus(403);

    // A released activation cannot use an old link.
    $this->postJson('/api/v1/licenses/deactivate', creds($token))->assertOk();
    $this->get($path)->assertForbidden();
});

// ---- Products ----------------------------------------------------------------

it('lets an install finish while its product is not on sale yet, without asking Envato', function () {
    $this->product->update(['envato_item_id' => null]);

    activate($this, 'reviewer-site.com')->assertStatus(503)->assertJson(['error' => 'not_launched']);

    expect(License::count())->toBe(0)->and(Activation::count())->toBe(0);
    Http::assertNothingSent();
});

it('checks codes per product: a code only works for the item it was bought for', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Product::create(['slug' => 'seo-plugin', 'name' => 'SEO Plugin', 'envato_item_id' => 777]);
    $other = fn (string $path, array $body) => $this->postJson('/api/v1/'.$path, [...$body, 'product' => 'seo-plugin']);

    // A RankPilot sale cannot activate the other product, before or after it is known here.
    $other('licenses/activate', ['purchase_code' => CODE, 'domain' => 'my-blog.com'])->assertStatus(422)->assertJson(['error' => 'invalid_code']);
    expect(License::count())->toBe(0);

    $token = activate($this, 'my-blog.com')->assertOk()->json('token');
    expect(License::sole()->product_id)->toBe($this->product->id);
    $other('licenses/activate', ['purchase_code' => CODE, 'domain' => 'my-blog.com'])->assertStatus(422)->assertJson(['error' => 'invalid_code']);
    $other('licenses/check', creds($token))->assertStatus(422)->assertJson(['error' => 'invalid_code']);
    $other('updates/latest', creds($token))->assertStatus(422);
    expect(License::sole()->revoked_at)->toBeNull();

    // Naming the product explicitly works the same as the default.
    $this->postJson('/api/v1/licenses/check', creds($token, extra: ['product' => 'rankpilot-ai']))->assertOk();

    // A sale of the other item activates the other product.
    $this->envato = fn () => Http::response(['item' => ['id' => 777], 'buyer' => 'lee', 'license' => 'Regular License']);
    $other('licenses/activate', ['purchase_code' => 'ffffffff-1a2b-1a2b-1a2b-1a2b3c4d5e6f', 'domain' => 'shop.com'])->assertOk();
    expect(License::where('code_hint', '5e6f')->pluck('product_id')->sort()->values()->all())->toBe([$this->product->id, Product::where('slug', 'seo-plugin')->value('id')]);
});

it('refuses an unknown product', function () {
    $this->postJson('/api/v1/licenses/activate', ['purchase_code' => CODE, 'domain' => 'my-blog.com', 'product' => 'nope'])
        ->assertStatus(422)->assertJson(['error' => 'unknown_product']);
    Http::assertNothingSent();
});

it('keeps releases apart per product: own versions, own signature, own downloads', function () {
    $other = Product::create(['slug' => 'seo-plugin', 'name' => 'SEO Plugin', 'envato_item_id' => 777]);
    $token = activate($this, 'my-blog.com')->json('token');

    // The same version number can exist for both products.
    expect(Artisan::call('release:add', ['zip' => signedZip('1.0.4', 'rp104'), '--ver' => '1.0.4']))->toBe(0)
        ->and(Artisan::call('release:add', ['zip' => signedZip('2.0.0', 'seo200', 'seo-plugin'), '--ver' => '2.0.0', '--product' => 'seo-plugin']))->toBe(0)
        ->and(Artisan::call('release:add', ['zip' => signedZip('1.0.4', 'seo104', 'seo-plugin'), '--ver' => '1.0.4', '--product' => 'seo-plugin']))->toBe(0);
    // A package signed for one product is refused for another.
    expect(Artisan::call('release:add', ['zip' => signedZip('3.0.0', 'x', 'rankpilot-ai'), '--ver' => '3.0.0', '--product' => 'seo-plugin']))->toBe(1)
        ->and(Release::count())->toBe(3);

    // RankPilot installs only see RankPilot releases.
    expect($this->postJson('/api/v1/updates/latest', creds($token))->json('update.version'))->toBe('1.0.4');
    expect(Storage::disk('local')->exists('releases/seo-plugin-2.0.0.zip'))->toBeTrue();

    // A signed link for another product's release is refused.
    $foreign = URL::temporarySignedRoute('updates.download', now()->addMinutes(5), [
        'release' => Release::where('product_id', $other->id)->where('version', '2.0.0')->value('id'),
        'activation' => Activation::sole()->id,
    ]);
    $this->get(parse_url($foreign, PHP_URL_PATH).'?'.parse_url($foreign, PHP_URL_QUERY))->assertForbidden();
});

it('signs products with their own key when they have one', function () {
    Product::create(['slug' => 'seo-plugin', 'name' => 'SEO Plugin', 'envato_item_id' => 777]);
    $key = (string) file_get_contents(base_path('tests/Fixtures/other-signing.key'));
    Artisan::call('product:save', ['slug' => 'seo-plugin', 'name' => 'SEO Plugin', '--public-key' => base_path('tests/Fixtures/other-signing.pub')]);

    // The default key no longer works for it; its own key does.
    expect(Artisan::call('release:add', ['zip' => signedZip('2.0.0', 'a', 'seo-plugin'), '--product' => 'seo-plugin']))->toBe(1);
    $zip = sys_get_temp_dir().'/seo-plugin-2.0.0-'.bin2hex(random_bytes(3)).'.zip';
    file_put_contents($zip, 'b');
    openssl_sign("seo-plugin\n2.0.0\n".hash('sha256', 'b'), $sig, $key, OPENSSL_ALGO_SHA256);
    file_put_contents($zip.'.sig', base64_encode($sig));
    expect(Artisan::call('release:add', ['zip' => $zip, '--product' => 'seo-plugin']))->toBe(0);
});

it('adds and changes products from the command line', function () {
    expect(Artisan::call('product:save', ['slug' => 'SEO-Plugin', 'name' => 'SEO Plugin']))->toBe(0);
    $product = Product::where('slug', 'seo-plugin')->sole();
    expect($product->isPreLaunch())->toBeTrue();

    expect(Artisan::call('product:save', ['slug' => 'seo-plugin', 'name' => 'SEO Plugin Pro', '--item' => '777']))->toBe(0)
        ->and($product->fresh()->only('name', 'envato_item_id'))->toBe(['name' => 'SEO Plugin Pro', 'envato_item_id' => 777]);

    // An item id belongs to one product; bad input changes nothing.
    expect(Artisan::call('product:save', ['slug' => 'rankpilot-ai', 'name' => 'RankPilot AI', '--item' => '777']))->toBe(1)
        ->and(Artisan::call('product:save', ['slug' => 'bad slug!', 'name' => 'X']))->toBe(1)
        ->and(Artisan::call('product:save', ['slug' => 'seo-plugin', 'name' => 'SEO Plugin', '--item' => 'abc']))->toBe(1)
        ->and($this->product->fresh()->envato_item_id)->toBe(ITEM);

    expect(Artisan::call('product:save', ['slug' => 'seo-plugin', 'name' => 'SEO Plugin', '--pre-launch' => true]))->toBe(0)
        ->and($product->fresh()->isPreLaunch())->toBeTrue();
});

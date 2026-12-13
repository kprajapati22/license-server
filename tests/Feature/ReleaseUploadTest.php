<?php

use App\Models\Product;
use App\Models\Release;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

const UPLOAD_TOKEN = 'test-upload-token-0123456789abcdef';

beforeEach(function () {
    Storage::fake('local');
    config(['license.public_key' => base_path('tests/Fixtures/test-signing.pub'), 'license.upload_token' => UPLOAD_TOKEN]);
    $this->product = Product::create(['slug' => 'rankpilot-ai', 'name' => 'RankPilot AI']);
});

function sign(string $content, string $version, string $slug = 'rankpilot-ai', string $key = 'test-signing.key'): string
{
    openssl_sign("{$slug}\n{$version}\n".hash('sha256', $content), $sig, (string) file_get_contents(base_path('tests/Fixtures/'.$key)), OPENSSL_ALGO_SHA256);

    return base64_encode($sig);
}

function upload(object $test, array $fields = [], ?string $token = UPLOAD_TOKEN, string $content = 'zip-bytes')
{
    $fields += ['product' => 'rankpilot-ai', 'version' => '1.0.1', 'changelog' => 'Fixes', 'min_php' => '8.2'];
    $fields['signature'] ??= sign($content, ltrim($fields['version'], 'v'), $fields['product']);
    $fields['package'] ??= UploadedFile::fake()->createWithContent('rankpilot-ai-1.0.1.zip', $content);

    return $test->withHeaders(array_filter(['Authorization' => $token !== null ? 'Bearer '.$token : null, 'Accept' => 'application/json']))
        ->post('/api/v1/releases', $fields);
}

it('stores a signed upload as a draft', function () {
    upload($this, ['version' => 'v1.0.1'])->assertCreated()
        ->assertJson(['product' => 'rankpilot-ai', 'version' => '1.0.1', 'status' => 'draft', 'sha256' => hash('sha256', 'zip-bytes')]);

    $release = Release::sole();
    expect($release)->version->toBe('1.0.1')->changelog->toBe('Fixes')->published_at->toBeNull()
        ->and(Storage::disk('local')->get('releases/rankpilot-ai-1.0.1.zip'))->toBe('zip-bytes');
});

it('needs the upload token', function (?string $token) {
    upload($this, token: $token)->assertStatus(401)->assertJson(['error' => 'unauthorized']);
    expect(Release::count())->toBe(0);
})->with(['missing' => null, 'wrong' => 'nope']);

it('is off while no upload token is set', function () {
    config(['license.upload_token' => '']);
    upload($this, token: '')->assertStatus(401);
});

it('refuses a package whose signature does not match', function () {
    upload($this, ['signature' => sign('other-bytes', '1.0.1')])->assertStatus(422)->assertJson(['error' => 'bad_signature']);
    upload($this, ['signature' => sign('zip-bytes', '1.0.2')])->assertStatus(422)->assertJson(['error' => 'bad_signature']);
    upload($this, ['signature' => sign('zip-bytes', '1.0.1', key: 'other-signing.key')])->assertStatus(422);
    expect(Release::count())->toBe(0);
});

it('refuses unknown products and bad versions', function () {
    upload($this, ['product' => 'nope'])->assertStatus(422)->assertJson(['error' => 'unknown_product']);
    upload($this, ['version' => '1.0', 'signature' => 'x'])->assertStatus(422)->assertJson(['error' => 'invalid_version']);
    upload($this, ['package' => null, 'signature' => 'x'])->assertStatus(422);
});

it('replaces a draft but never a published release', function () {
    upload($this, content: 'first')->assertCreated();
    upload($this, content: 'second')->assertCreated();
    expect(Release::sole()->sha256)->toBe(hash('sha256', 'second'));

    Release::sole()->forceFill(['published_at' => now()])->save();
    upload($this, content: 'third')->assertStatus(409)->assertJson(['error' => 'version_exists']);
    expect(Release::sole()->sha256)->toBe(hash('sha256', 'second'));
});

it('accepts long release notes and stores them shortened', function () {
    upload($this, ['changelog' => str_repeat('x', 30000)])->assertCreated();
    expect(mb_strlen(Release::sole()->changelog))->toBe(20000);
});

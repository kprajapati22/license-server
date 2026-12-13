<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/_ip', fn (Request $r) => $r->ip());
});

it('takes the visitor IP from X-Forwarded-For when the request comes from Cloudflare', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '104.23.175.50'])
        ->withHeader('X-Forwarded-For', '203.0.113.7')
        ->get('/_ip')->assertSeeText('203.0.113.7');
});

it('ignores a fake X-Forwarded-For a visitor puts in front of Cloudflare', function () {
    // Cloudflare appends the real client after whatever the client sent.
    $this->withServerVariables(['REMOTE_ADDR' => '172.70.1.1'])
        ->withHeader('X-Forwarded-For', '1.2.3.4, 203.0.113.7')
        ->get('/_ip')->assertSeeText('203.0.113.7');
});

it('ignores X-Forwarded-For from anyone who is not Cloudflare', function () {
    // e.g. a request sent straight to the server's IP address.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
        ->withHeader('X-Forwarded-For', '1.2.3.4')
        ->get('/_ip')->assertSeeText('198.51.100.9');
});

it('rate-limits activation per visitor, not per Cloudflare server', function () {
    $activate = fn (string $client) => $this->withServerVariables(['REMOTE_ADDR' => '104.23.175.50'])
        ->withHeader('X-Forwarded-For', $client)
        ->postJson('/api/v1/licenses/activate', [])->status();

    foreach (range(1, 10) as $i) {
        $activate('203.0.113.7');
    }
    expect($activate('203.0.113.7'))->toBe(429)
        ->and($activate('203.0.113.8'))->not->toBe(429);
});

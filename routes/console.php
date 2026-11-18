<?php

use App\Models\License;
use App\Models\Release;
use App\Services\LicenseManager;
use Illuminate\Support\Facades\Artisan;

/*
| Author support commands (run on the license server):
|   php artisan license:find 5e6f            licenses whose code ends in 5e6f, with their domains
|   php artisan license:release <code>        free a code so the buyer can use it on a new domain
|   php artisan license:revoke <code>         stop a license (refund, abuse); --undo to restore
|   php artisan release:list                  uploaded releases
|   php artisan release:publish 1.0.4         offer a draft release to installs
*/

Artisan::command('license:find {hint : Last 4 characters of the purchase code, or a buyer name}', function (string $hint) {
    $licenses = License::with('activations')
        ->where('code_hint', strtolower($hint))->orWhere('buyer', 'like', '%'.$hint.'%')
        ->limit(20)->get();

    $this->table(['ID', 'Code', 'Buyer', 'Type', 'Support until', 'Revoked', 'Domains (active)'], $licenses->map(fn (License $l) => [
        $l->id, '…'.$l->code_hint, $l->buyer, $l->license_type, $l->supported_until?->toDateString(), $l->revoked_at?->toDateString() ?? '-',
        $l->activations->whereNull('deactivated_at')->map(fn ($a) => $a->domain.($a->is_local ? ' (local)' : ''))->implode(', ') ?: '-',
    ]));
})->purpose('Find licenses by code ending or buyer');

Artisan::command('license:release {code : Full purchase code} {domain? : Only this domain}', function (LicenseManager $manager, string $code, ?string $domain = null) {
    $license = License::findByCode($code);
    if ($license === null) {
        $this->error('Unknown purchase code.');

        return 1;
    }
    $this->info($manager->release($license, $domain).' activation(s) released.');
})->purpose('Free a purchase code so it can be activated on another domain');

Artisan::command('license:revoke {code : Full purchase code} {--undo}', function (string $code) {
    $license = License::findByCode($code);
    if ($license === null) {
        $this->error('Unknown purchase code.');

        return 1;
    }
    $license->forceFill(['revoked_at' => $this->option('undo') ? null : now()])->save();
    $this->info($this->option('undo') ? 'License restored.' : 'License revoked: checks and updates are refused.');
})->purpose('Revoke (or restore) a license');

Artisan::command('release:list', function () {
    $this->table(['Version', 'Size', 'Min PHP', 'Published', 'SHA-256'], Release::orderByDesc('id')->get()->map(fn (Release $r) => [
        $r->version, number_format($r->size / 1048576, 1).' MB', $r->min_php, $r->published_at?->toDateTimeString() ?? 'draft', substr($r->sha256, 0, 12).'…',
    ]));
})->purpose('List uploaded releases');

Artisan::command('release:publish {version} {--unpublish}', function (string $version) {
    $release = Release::where('version', $version)->first();
    if ($release === null) {
        $this->error('No such release.');

        return 1;
    }
    $release->forceFill(['published_at' => $this->option('unpublish') ? null : now()])->save();
    $this->info($this->option('unpublish') ? "{$version} is no longer offered." : "{$version} is now offered to installs.");
})->purpose('Offer (or withdraw) a release');

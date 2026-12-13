<?php

use App\Models\License;
use App\Models\Product;
use App\Models\Release;
use App\Models\User;
use App\Services\AuditLog;
use App\Services\ErrorAlerter;
use App\Services\LicenseManager;
use Illuminate\Support\Facades\Artisan;

/*
| Author support commands (run on the license server):
|   php artisan product:save rankpilot-ai "RankPilot AI" --item=12345678   add a product or change it
|   php artisan product:list                  products, their item ids and counts
|   php artisan license:find 5e6f            licenses whose code ends in 5e6f, with their domains
|   php artisan license:release <code>        free a code so the buyer can use it on a new domain
|   php artisan license:revoke <code>         stop a license (refund, abuse); --undo to restore
|   php artisan release:list [--product=]     uploaded releases
|   php artisan release:publish 1.0.4 [--product=]   offer a draft release to installs
|   php artisan admin:create you@example.com  add a web panel admin (/admin), or set a new password
|   php artisan admin:2fa-reset you@example.com   turn off two-factor sign-in (lost phone and recovery codes)
|   php artisan alert:test                    send a test error email to ALERT_EMAIL
*/

Artisan::command('product:save {slug : Short name installs send, e.g. rankpilot-ai} {name : Display name}
    {--item= : Envato item id (the number in the item URL); leave out while the item is not on sale yet}
    {--pre-launch : Remove the item id again}
    {--public-key= : PEM file with this product\'s release signing key (default: resources/release-signing.pub)}', function (string $slug, string $name) {
    $slug = strtolower(trim($slug));
    if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 60) {
        $this->error('The slug may only contain a-z, 0-9 and dashes, e.g. rankpilot-ai.');

        return 1;
    }

    $product = Product::firstOrNew(['slug' => $slug]);
    $product->name = mb_substr($name, 0, 100);

    if ($this->option('pre-launch')) {
        $product->envato_item_id = null;
    } elseif ($this->option('item') !== null) {
        if (! ctype_digit((string) $this->option('item')) || (int) $this->option('item') === 0) {
            $this->error('--item must be the number from the CodeCanyon item URL.');

            return 1;
        }
        $taken = Product::where('envato_item_id', (int) $this->option('item'))->where('slug', '!=', $slug)->value('slug');
        if ($taken !== null) {
            $this->error("Item {$this->option('item')} already belongs to {$taken}.");

            return 1;
        }
        $product->envato_item_id = (int) $this->option('item');
    }

    if ($this->option('public-key') !== null) {
        $pem = is_file((string) $this->option('public-key')) ? (string) file_get_contents((string) $this->option('public-key')) : '';
        if (openssl_pkey_get_public($pem) === false) {
            $this->error('That file is not a PEM public key.');

            return 1;
        }
        $product->public_key = $pem;
    }

    $isNew = ! $product->exists;
    $product->save();
    if ($isNew || $product->wasChanged()) {
        app(AuditLog::class)->record($isNew ? 'product.created' : 'product.updated', "{$product->name} ({$product->slug})", $isNew
            ? ['envato_item_id' => $product->envato_item_id, 'own_public_key' => $product->public_key !== null]
            : AuditLog::changes($product));
    }
    $this->info("{$product->name} ({$product->slug}) saved: ".($product->isPreLaunch()
        ? 'pre-launch, purchase codes are not checked yet (installs stay "unverified").'
        : "Envato item {$product->envato_item_id}, purchase codes are checked."));
})->purpose('Add a product, or change its name, Envato item id or signing key');

Artisan::command('product:list', function () {
    $this->table(['Slug', 'Name', 'Envato item', 'Signing key', 'Licenses', 'Releases'], Product::withCount(['licenses', 'releases'])->orderBy('slug')->get()->map(fn (Product $p) => [
        $p->slug, $p->name, $p->envato_item_id ?? 'pre-launch', $p->public_key ? 'own' : 'default', $p->licenses_count, $p->releases_count,
    ]));
})->purpose('List products');

Artisan::command('license:find {hint : Last 4 characters of the purchase code, or a buyer name}', function (string $hint) {
    $licenses = License::with(['activations', 'product'])
        ->where('code_hint', strtolower($hint))->orWhere('buyer', 'like', '%'.$hint.'%')
        ->limit(20)->get();

    $this->table(['ID', 'Product', 'Code', 'Buyer', 'Type', 'Support until', 'Revoked', 'Domains (active)'], $licenses->map(fn (License $l) => [
        $l->id, $l->product?->slug ?? '-', '…'.$l->code_hint, $l->buyer, $l->license_type, $l->supported_until?->toDateString(), $l->revoked_at?->toDateString() ?? '-',
        $l->activations->whereNull('deactivated_at')->map(fn ($a) => $a->domain.($a->is_local ? ' (local)' : ''))->implode(', ') ?: '-',
    ]));
})->purpose('Find licenses by code ending or buyer');

Artisan::command('license:release {code : Full purchase code} {domain? : Only this domain}', function (LicenseManager $manager, string $code, ?string $domain = null) {
    $license = License::findByCode($code);
    if ($license === null) {
        $this->error('Unknown purchase code.');

        return 1;
    }
    $count = $manager->release($license, $domain);
    app(AuditLog::class)->record('license.domain_released', AuditLog::licenseLabel($license), ['domain' => $domain ?? 'all', 'count' => $count]);
    $this->info($count.' activation(s) released.');
})->purpose('Free a purchase code so it can be activated on another domain');

Artisan::command('license:revoke {code : Full purchase code} {--undo}', function (string $code) {
    $license = License::findByCode($code);
    if ($license === null) {
        $this->error('Unknown purchase code.');

        return 1;
    }
    $license->forceFill(['revoked_at' => $this->option('undo') ? null : now()])->save();
    app(AuditLog::class)->record($this->option('undo') ? 'license.restored' : 'license.revoked', AuditLog::licenseLabel($license));
    $this->info($this->option('undo') ? 'License restored.' : 'License revoked: checks and updates are refused.');
})->purpose('Revoke (or restore) a license');

Artisan::command('release:list {--product= : Only this product slug}', function () {
    $releases = Release::with('product')
        ->when($this->option('product'), fn ($q, $slug) => $q->whereHas('product', fn ($p) => $p->where('slug', strtolower($slug))))
        ->orderByDesc('id')->get();
    $this->table(['Product', 'Version', 'Size', 'Min PHP', 'Published', 'SHA-256'], $releases->map(fn (Release $r) => [
        $r->product?->slug ?? '-', $r->version, number_format($r->size / 1048576, 1).' MB', $r->min_php, $r->published_at?->toDateTimeString() ?? 'draft', substr($r->sha256, 0, 12).'…',
    ]));
})->purpose('List uploaded releases');

Artisan::command('release:publish {version} {--product= : Product slug (default: the default product)} {--unpublish}', function (string $version) {
    $slug = strtolower((string) ($this->option('product') ?: config('license.default_product')));
    $release = Release::where('version', $version)->whereHas('product', fn ($q) => $q->where('slug', $slug))->first();
    if ($release === null) {
        $this->error('No such release.');

        return 1;
    }
    $release->forceFill(['published_at' => $this->option('unpublish') ? null : now()])->save();
    app(AuditLog::class)->record($this->option('unpublish') ? 'release.unpublished' : 'release.published', "{$release->product?->name} {$release->version}");
    $this->info($this->option('unpublish') ? "{$version} is no longer offered." : "{$version} is now offered to installs.");
})->purpose('Offer (or withdraw) a release');

Artisan::command('admin:create {email} {--name= : Display name (default: the part before @)}', function (string $email) {
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $this->error('That is not an email address.');

        return 1;
    }
    // Asked, not passed as an option, so it never lands in the shell history.
    $password = (string) $this->secret('Password (at least 12 characters)');
    if (mb_strlen($password) < 12) {
        $this->error('The password must have at least 12 characters.');

        return 1;
    }
    if ($password !== (string) $this->secret('Same password again')) {
        $this->error('The passwords do not match.');

        return 1;
    }

    $user = User::firstOrNew(['email' => strtolower($email)]);
    $isNew = ! $user->exists;
    $user->name = $this->option('name') ?: ($user->name ?: strstr($email, '@', true));
    $user->password = $password;
    $user->save();
    app(AuditLog::class)->record($isNew ? 'admin.created' : 'admin.password_set', $user->email);
    $this->info($isNew ? "Admin {$user->email} created: sign in at ".url('/admin') : "New password set for {$user->email}.");
})->purpose('Add a web panel admin, or set a new password for one');

Artisan::command('admin:2fa-reset {email}', function (string $email) {
    $user = User::where('email', strtolower($email))->first();
    if ($user === null) {
        $this->error('No admin with that email.');

        return 1;
    }
    $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
    app(AuditLog::class)->record('2fa.reset', $user->email);
    $this->info("Two-factor sign-in turned off for {$user->email}. Sign in with the password and set it up again (Account).");
})->purpose('Turn off two-factor sign-in for an admin who lost their phone and recovery codes');

Artisan::command('alert:test', function () {
    $to = (string) config('license.alert_email');
    if ($to === '') {
        $this->error('ALERT_EMAIL is not set in .env.');

        return 1;
    }
    app(ErrorAlerter::class)->send($to, 'test', 'Test alert from php artisan alert:test. Error emails work.');
    $this->info("Test email sent to {$to}. Check the inbox (and spam).");
})->purpose('Send a test error email to ALERT_EMAIL');

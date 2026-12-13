<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\ApiError;
use App\Services\AuditLog;
use App\Services\ReleaseStore;
use Illuminate\Console\Command;

/**
 * Publishes a release built by scripts/release.ps1 (which also writes the
 * .sig file with scripts/sign-release.php on the author's computer):
 *
 *   php artisan release:add rankpilot-ai-1.0.4.zip --ver=1.0.4 --changelog=CHANGELOG-1.0.4.md
 *   php artisan release:add other-plugin-2.1.0.zip --product=other-plugin
 *
 * The signature is checked here too, so a wrong or unsigned file never
 * reaches installs. Use --draft to upload without offering it yet.
 */
class AddRelease extends Command
{
    protected $signature = 'release:add {zip : Path to <product>-<version>.zip}
        {--product= : Product slug (default: the default product, rankpilot-ai)}
        {--ver= : Version, e.g. 1.0.4 (default: from the file name)}
        {--signature= : Path to the .sig file (default: <zip>.sig)}
        {--changelog= : Text or Markdown file shown to admins before updating}
        {--min-php=8.2 : Lowest PHP version the release needs}
        {--draft : Store it without offering it to installs}';

    protected $description = 'Upload a signed release package of a product';

    public function handle(ReleaseStore $store): int
    {
        $product = Product::where('slug', strtolower((string) ($this->option('product') ?: config('license.default_product'))))->first();
        if ($product === null) {
            $this->error('Unknown product. Add it first: php artisan product:save <slug> "<name>"');

            return self::FAILURE;
        }

        $zip = (string) $this->argument('zip');
        if (! is_file($zip)) {
            $this->error("File not found: {$zip}");

            return self::FAILURE;
        }

        $version = (string) ($this->option('ver') ?: (preg_match('/(\d+\.\d+\.\d+)/', basename($zip), $m) ? $m[1] : ''));
        if (! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            $this->error('Pass --ver=1.2.3 (it could not be read from the file name).');

            return self::FAILURE;
        }

        $sigFile = (string) ($this->option('signature') ?: $zip.'.sig');
        $signature = is_file($sigFile) ? (string) file_get_contents($sigFile) : '';
        $changelog = $this->option('changelog');
        $changelog = $changelog && is_file($changelog) ? (string) file_get_contents($changelog) : $changelog;

        try {
            $store->store($product, $zip, $version, $signature, $changelog, (string) $this->option('min-php'), (bool) $this->option('draft'));
        } catch (ApiError $e) {
            $this->error($e->getMessage().($e->error === 'bad_signature' ? ' Sign it with scripts/sign-release.php.' : ''));

            return self::FAILURE;
        }

        app(AuditLog::class)->record('release.uploaded', "{$product->name} {$version}", ['status' => $this->option('draft') ? 'draft' : 'published']);
        $this->info("{$product->name} {$version} stored".($this->option('draft') ? ' as a draft.' : ' and offered to installs.'));

        return self::SUCCESS;
    }
}

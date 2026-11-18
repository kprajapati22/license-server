<?php

namespace App\Console\Commands;

use App\Models\Release;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Publishes a release built by scripts/release.ps1 (which also writes the
 * .sig file with scripts/sign-release.php on the author's computer):
 *
 *   php artisan release:add rankpilot-ai-1.0.4.zip --ver=1.0.4 --changelog=CHANGELOG-1.0.4.md
 *
 * The signature is checked here too, so a wrong or unsigned file never
 * reaches installs. Use --draft to upload without offering it yet.
 */
class AddRelease extends Command
{
    protected $signature = 'release:add {zip : Path to rankpilot-ai-<version>.zip}
        {--ver= : Version, e.g. 1.0.4 (default: from the file name)}
        {--signature= : Path to the .sig file (default: <zip>.sig)}
        {--changelog= : Text or Markdown file shown to admins before updating}
        {--min-php=8.2 : Lowest PHP version the release needs}
        {--draft : Store it without offering it to installs}';

    protected $description = 'Upload a signed RankPilot AI release package';

    public function handle(): int
    {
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
        $signature = is_file($sigFile) ? trim((string) file_get_contents($sigFile)) : '';
        $sha256 = (string) hash_file('sha256', $zip);
        $pem = (string) @file_get_contents((string) config('license.public_key'));
        $raw = base64_decode($signature, true);

        if ($raw === false || $raw === '' || $pem === '' || openssl_verify("rankpilot-ai\n{$version}\n{$sha256}", $raw, $pem, OPENSSL_ALGO_SHA256) !== 1) {
            $this->error('The signature does not match this file and version. Sign it with scripts/sign-release.php.');

            return self::FAILURE;
        }

        $changelog = $this->option('changelog');
        $path = 'releases/rankpilot-ai-'.$version.'.zip';
        Storage::disk('local')->put($path, fopen($zip, 'r'));

        Release::updateOrCreate(['version' => $version], [
            'path' => $path,
            'size' => filesize($zip),
            'sha256' => $sha256,
            'signature' => $signature,
            'changelog' => $changelog && is_file($changelog) ? mb_substr((string) file_get_contents($changelog), 0, 20000) : $changelog,
            'min_php' => (string) $this->option('min-php'),
            'published_at' => $this->option('draft') ? null : now(),
        ]);

        $this->info("Release {$version} stored".($this->option('draft') ? ' as a draft.' : ' and offered to installs.'));

        return self::SUCCESS;
    }
}

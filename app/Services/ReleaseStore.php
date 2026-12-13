<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Release;
use Illuminate\Support\Facades\Storage;

/**
 * Stores a signed release package (from release:add or the upload API used
 * by the GitHub release workflow). A package whose signature does not match
 * the product's public key is refused, so neither a stolen upload token nor
 * a stolen server login can push a bad update: installs check it again.
 */
class ReleaseStore
{
    /** @throws ApiError */
    public function store(Product $product, string $zip, string $version, string $signature, ?string $changelog, string $minPhp, bool $draft, bool $replacePublished = true): Release
    {
        if (! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            throw new ApiError('invalid_version', 422, 'The version must look like 1.2.3.');
        }
        if (! preg_match('/^\d+\.\d+(\.\d+)?$/', $minPhp)) {
            throw new ApiError('invalid_min_php', 422, 'The minimum PHP version must look like 8.2.');
        }

        $signature = trim($signature);
        $sha256 = (string) hash_file('sha256', $zip);
        $pem = $product->publicKey();
        $raw = base64_decode($signature, true);
        if ($raw === false || $raw === '' || $pem === '' || openssl_verify($product->signedMessage($version, $sha256), $raw, $pem, OPENSSL_ALGO_SHA256) !== 1) {
            throw new ApiError('bad_signature', 422, 'The signature does not match this file and version.');
        }

        $existing = Release::where('product_id', $product->id)->where('version', $version)->first();
        if ($existing?->published_at !== null && ! $replacePublished) {
            throw new ApiError('version_exists', 409, "{$product->name} {$version} is already published. Release a new version instead.");
        }

        $path = 'releases/'.$product->slug.'-'.$version.'.zip';
        $stream = fopen($zip, 'r');
        Storage::disk('local')->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        return Release::updateOrCreate(['product_id' => $product->id, 'version' => $version], [
            'path' => $path,
            'size' => filesize($zip),
            'sha256' => $sha256,
            'signature' => $signature,
            'changelog' => $changelog !== null ? mb_substr($changelog, 0, 20000) : null,
            'min_php' => $minPhp,
            'published_at' => $draft ? null : ($existing?->published_at ?? now()),
        ]);
    }
}

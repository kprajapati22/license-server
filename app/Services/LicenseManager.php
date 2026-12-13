<?php

namespace App\Services;

use App\Models\Activation;
use App\Models\License;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Activations: one live domain per purchase code (Envato Regular License =
 * one end product). Local/test domains and staging subdomains of the
 * licensed domain are always allowed and never block another domain.
 * A code only works for the product it was bought for.
 */
class LicenseManager
{
    public function __construct(private EnvatoClient $envato) {}

    /**
     * @return array{status: string, token: string, buyer: ?string, license_type: ?string, supported_until: ?string}
     *
     * @throws ApiError
     */
    public function activate(Product $product, string $code, string $domain, ?string $installId, ?string $appVersion): array
    {
        if ($product->isPreLaunch()) {
            // Not on sale yet, so no code can be checked (Envato reviewers have
            // none). A 5xx keeps the install "unverified": it installs and is
            // checked again later, once the item id is set.
            throw new ApiError('not_launched', 503, $product->name.' is not on sale yet; purchase codes are checked after launch.');
        }

        $license = $this->verifiedLicense($product, $code);
        $domain = DomainRules::normalize($domain);
        if (! DomainRules::valid($domain)) {
            throw new ApiError('invalid_domain', 422, 'The domain is not valid.');
        }

        return DB::transaction(function () use ($license, $domain, $installId, $appVersion) {
            // Lock the license row so two installs cannot both take it at once.
            License::whereKey($license->id)->lockForUpdate()->first();

            $live = $license->activations()->active()->where('is_local', false)->first();
            $isLocal = DomainRules::isLocal($domain) || ($live !== null && DomainRules::isStagingOf($domain, $live->domain));

            if (! $isLocal && $live !== null && $live->domain !== $domain) {
                throw new ApiError('domain_taken', 409, 'This purchase code is active on another domain.', ['domain' => $live->domain]);
            }

            $token = Str::random(48);
            Activation::updateOrCreate(
                ['license_id' => $license->id, 'domain' => $domain],
                [
                    'is_local' => $isLocal,
                    'install_id' => $installId,
                    'token_hash' => hash('sha256', $token),
                    'app_version' => $appVersion,
                    'last_seen_at' => now(),
                    'deactivated_at' => null,
                ],
            );

            return [
                'status' => 'active',
                'token' => $token,
                'buyer' => $license->buyer,
                'license_type' => $license->license_type,
                'supported_until' => $license->supported_until?->toIso8601String(),
            ];
        });
    }

    /**
     * The activation behind a request from an install (code + domain + token).
     *
     * @throws ApiError
     */
    public function authenticate(Product $product, string $code, string $domain, string $token, ?string $appVersion = null): Activation
    {
        $license = License::findByCode($code);
        if ($license === null || $license->product_id !== $product->id) {
            throw new ApiError('invalid_code', 422, 'Unknown purchase code.');
        }
        if ($license->isRevoked()) {
            throw new ApiError('revoked', 403, 'This license was revoked.');
        }

        $activation = $license->activations()->active()
            ->where('domain', DomainRules::normalize($domain))
            ->where('token_hash', hash('sha256', $token))
            ->first() ?? throw new ApiError('invalid_token', 403, 'This installation is not activated.');

        $activation->forceFill(['last_seen_at' => now(), 'app_version' => $appVersion ?? $activation->app_version])->save();

        return $activation;
    }

    /** @throws ApiError */
    public function deactivate(Product $product, string $code, string $domain, string $token): void
    {
        $this->authenticate($product, $code, $domain, $token)->forceFill(['deactivated_at' => now()])->save();
    }

    /** Frees a code for another domain (author support action). Returns how many were released. */
    public function release(License $license, ?string $domain = null): int
    {
        return $license->activations()->active()
            ->when($domain, fn ($q) => $q->where('domain', DomainRules::normalize($domain)))
            ->update(['deactivated_at' => now()]);
    }

    /**
     * The license for a code, checked with Envato when new or not checked
     * for a while. A known license stays usable while Envato is down.
     *
     * @throws ApiError
     */
    private function verifiedLicense(Product $product, string $code): License
    {
        $license = License::findByCode($code);
        if ($license !== null && $license->product_id !== $product->id) {
            throw new ApiError('invalid_code', 422, 'This purchase code is not a sale of '.$product->name.'.');
        }
        if ($license?->isRevoked()) {
            throw new ApiError('revoked', 403, 'This license was revoked.');
        }

        if ($license !== null && $license->verified_at->greaterThan(now()->subDays((int) config('license.reverify_days', 7)))) {
            return $license;
        }

        try {
            $sale = $this->envato->sale($code);
        } catch (ApiError $e) {
            if ($license !== null) {
                return $license;
            }
            throw $e;
        }

        if ($sale === null || $sale['item_id'] !== $product->envato_item_id) {
            // Refunded sales disappear from Envato: stop the license too.
            $license?->forceFill(['revoked_at' => now(), 'note' => 'No longer an Envato sale (refunded?)'])->save();
            throw new ApiError('invalid_code', 422, 'This purchase code is not a sale of '.$product->name.'.');
        }

        return License::updateOrCreate(['code_hash' => License::hashCode($code)], [
            'product_id' => $product->id,
            'code_hint' => substr(strtolower(trim($code)), -4),
            'buyer' => $sale['buyer'] !== null ? mb_substr((string) $sale['buyer'], 0, 100) : null,
            'license_type' => $sale['license'] !== null ? mb_substr((string) $sale['license'], 0, 60) : null,
            'item_id' => $sale['item_id'],
            'sold_at' => $sale['sold_at'],
            'supported_until' => $sale['supported_until'],
            'verified_at' => now(),
        ]);
    }
}

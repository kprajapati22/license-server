<?php

namespace App\Models;

use App\Services\ApiError;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something the author sells on Envato, with its own licenses and releases. */
class Product extends Model
{
    protected $fillable = ['slug', 'name', 'envato_item_id', 'public_key'];

    protected function casts(): array
    {
        return ['envato_item_id' => 'integer'];
    }

    /**
     * The product an install asks for; installs that send none are the
     * default product (RankPilot AI 1.0.0 always sends its slug).
     *
     * @throws ApiError
     */
    public static function forRequest(?string $slug): self
    {
        $slug = strtolower(trim((string) ($slug ?: config('license.default_product'))));

        return self::where('slug', $slug)->first()
            ?? throw new ApiError('unknown_product', 422, 'This license server does not know that product.');
    }

    /** Not on sale yet (no Envato item id): purchase codes cannot be checked. */
    public function isPreLaunch(): bool
    {
        return $this->envato_item_id === null;
    }

    /** PEM public key that this product's release packages must be signed with. */
    public function publicKey(): string
    {
        return $this->public_key ?: (string) @file_get_contents((string) config('license.public_key'));
    }

    /** What a release signature covers: "<slug>\n<version>\n<sha256 of the zip>". */
    public function signedMessage(string $version, string $sha256): string
    {
        return "{$this->slug}\n{$version}\n{$sha256}";
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(License::class);
    }

    public function releases(): HasMany
    {
        return $this->hasMany(Release::class);
    }
}

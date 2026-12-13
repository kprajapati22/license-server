<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Release extends Model
{
    protected $fillable = ['product_id', 'version', 'path', 'size', 'sha256', 'signature', 'changelog', 'min_php', 'published_at'];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'size' => 'integer', 'published_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** The product's newest published release above $version, or null. */
    public static function newerThan(Product $product, string $version): ?self
    {
        return self::where('product_id', $product->id)->whereNotNull('published_at')->get()
            ->filter(fn (self $r) => version_compare($r->version, $version, '>'))
            ->sort(fn (self $a, self $b) => version_compare($b->version, $a->version))
            ->first();
    }
}

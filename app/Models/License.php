<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class License extends Model
{
    protected $fillable = ['product_id', 'code_hash', 'code_hint', 'buyer', 'license_type', 'item_id', 'sold_at', 'supported_until', 'verified_at', 'revoked_at', 'note'];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'sold_at' => 'datetime',
            'supported_until' => 'datetime',
            'verified_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function hashCode(string $code): string
    {
        return hash('sha256', strtolower(trim($code)));
    }

    public static function findByCode(string $code): ?self
    {
        return self::where('code_hash', self::hashCode($code))->first();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function activations(): HasMany
    {
        return $this->hasMany(Activation::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}

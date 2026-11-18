<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Release extends Model
{
    protected $fillable = ['version', 'path', 'size', 'sha256', 'signature', 'changelog', 'min_php', 'published_at'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'published_at' => 'datetime'];
    }

    /** The newest published release above $version, or null. */
    public static function newerThan(string $version): ?self
    {
        return self::whereNotNull('published_at')->get()
            ->filter(fn (self $r) => version_compare($r->version, $version, '>'))
            ->sort(fn (self $a, self $b) => version_compare($b->version, $a->version))
            ->first();
    }
}

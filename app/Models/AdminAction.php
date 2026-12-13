<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry of the action log (App\Services\AuditLog). Never holds codes, tokens or passwords. */
class AdminAction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'actor', 'action', 'subject', 'details', 'ip', 'created_at'];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

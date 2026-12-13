<?php

namespace App\Services;

use App\Models\AdminAction;
use App\Models\License;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Records admin actions (panel, server commands, upload API) in admin_actions.
 * Callers pass readable subjects and small details only: never purchase
 * codes, tokens, passwords or 2FA secrets.
 */
class AuditLog
{
    public function record(string $action, ?string $subject = null, array $details = [], ?string $actor = null): AdminAction
    {
        $user = Auth::user();

        return AdminAction::create([
            'user_id' => $user?->id,
            'actor' => mb_substr($actor ?? $user?->email ?? (app()->runningInConsole() ? 'Server command' : 'Unknown'), 0, 120),
            'action' => $action,
            'subject' => $subject !== null ? mb_substr($subject, 0, 255) : null,
            'details' => $details ?: null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * Changed fields of a saved model, for details. Long or secret values
     * (keys, notes) are shown as "changed" only.
     */
    public static function changes(Model $model, array $masked = ['public_key']): array
    {
        $changes = [];
        foreach ($model->getChanges() as $field => $value) {
            if (in_array($field, ['updated_at', 'created_at'], true)) {
                continue;
            }
            $changes[$field] = in_array($field, $masked, true) ? 'changed' : $value;
        }

        return $changes;
    }

    /** "RankPilot AI license …abcd (kim_buys)": enough to find it, without the code. */
    public static function licenseLabel(License $license): string
    {
        $license->loadMissing('product');

        return trim(($license->product?->name ?? 'License').' license …'.$license->code_hint.($license->buyer ? " ({$license->buyer})" : ''));
    }
}

<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Authenticator-app codes (TOTP) and one-time recovery codes for panel admins. */
class TwoFactor
{
    public const RECOVERY_CODES = 8;

    public function __construct(private Google2FA $google2fa) {}

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** QR code for the authenticator app, as inline SVG. */
    public function qrSvg(string $email, string $secret): string
    {
        $url = $this->google2fa->getQRCodeUrl((string) config('app.name', 'License server'), $email, $secret);

        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($url);

        // Inline in HTML: drop the XML declaration.
        return trim((string) preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }

    /**
     * Checks a 6-digit code against a secret (the user's, or one being set
     * up). A code that worked once is refused for the next two minutes, so
     * a code seen over someone's shoulder cannot be used again.
     */
    public function verify(User $user, string $code, ?string $secret = null): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        $secret ??= $user->two_factor_secret;
        if ($secret === null || ! preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        if (! $this->google2fa->verifyKey($secret, $code, 1)) {
            return false;
        }

        return Cache::add('admin-2fa-used:'.$user->id.':'.$code, true, 120);
    }

    /** Uses up a recovery code; each works once. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $code = strtolower(trim($code));
        $codes = $user->two_factor_recovery_codes ?? [];
        foreach ($codes as $i => $stored) {
            if ($code !== '' && hash_equals($stored, $code)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public function newRecoveryCodes(): array
    {
        return array_map(fn () => strtolower(Str::random(5).'-'.Str::random(5)), range(1, self::RECOVERY_CODES));
    }
}

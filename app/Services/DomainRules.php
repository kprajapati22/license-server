<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Test and development domains do not use up a license: localhost, private
 * IP addresses, reserved TLDs (.test, .local, .localhost, .example,
 * .invalid), and staging / dev / test subdomains of the licensed domain.
 */
class DomainRules
{
    private const LOCAL_TLDS = ['test', 'local', 'localhost', 'example', 'invalid'];

    private const STAGING_PREFIXES = ['staging.', 'stage.', 'dev.', 'test.'];

    public static function normalize(string $domain): string
    {
        $host = parse_url(str_contains($domain, '://') ? $domain : 'http://'.$domain, PHP_URL_HOST) ?: $domain;
        $host = Str::lower(trim((string) $host, '[]. '));

        return Str::startsWith($host, 'www.') ? substr($host, 4) : $host;
    }

    public static function isLocal(string $domain): bool
    {
        if ($domain === 'localhost' || $domain === '::1') {
            return true;
        }

        if (filter_var($domain, FILTER_VALIDATE_IP)) {
            return ! filter_var($domain, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return in_array(Str::afterLast($domain, '.'), self::LOCAL_TLDS, true);
    }

    /** staging.example.com is a test copy of example.com. */
    public static function isStagingOf(string $domain, string $licensed): bool
    {
        foreach (self::STAGING_PREFIXES as $prefix) {
            if ($domain === $prefix.$licensed) {
                return true;
            }
        }

        return false;
    }

    public static function valid(string $domain): bool
    {
        return $domain !== '' && strlen($domain) <= 253
            && (filter_var($domain, FILTER_VALIDATE_IP) !== false || preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $domain) === 1);
    }
}

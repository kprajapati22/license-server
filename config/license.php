<?php

return [
    /*
    | Envato personal token of the item's author, with the permission
    | "View your items' sales history". Create it at build.envato.com.
    | It stays on this server only; installs never see it. One token covers
    | every item of the author's account.
    */
    'envato_token' => env('ENVATO_TOKEN', ''),

    /*
    | Products and their Envato item ids are rows in the products table
    | (php artisan product:save). Installs that do not send a product are
    | this one.
    */
    'default_product' => env('LICENSE_DEFAULT_PRODUCT', 'rankpilot-ai'),

    // A sale is checked with Envato again after this many days.
    'reverify_days' => 7,

    /*
    | Default RSA public key that release packages must be signed with
    | (scripts/sign-release.php in the RankPilot repo); a product can have
    | its own key instead (product:save --public-key). release:add refuses
    | a package whose signature does not match, so a stolen server login
    | alone cannot push a bad update: installs check the same signature.
    */
    'public_key' => resource_path('release-signing.pub'),

    /*
    | Secret the GitHub release workflow sends (Authorization: Bearer ...)
    | to upload a signed package as a draft. Empty turns uploads off.
    | Generate one with: php -r "echo bin2hex(random_bytes(32));"
    */
    'upload_token' => env('RELEASE_UPLOAD_TOKEN', ''),

    // Largest package the upload API accepts (KB). PHP's upload_max_filesize
    // and post_max_size must allow it too.
    'upload_max_kb' => (int) env('RELEASE_UPLOAD_MAX_KB', 204800),

    // Download links handed to installs are valid this long.
    'download_minutes' => 30,

    /*
    | Errors the server logs are emailed here (empty: no emails). Needs the
    | MAIL_* settings in .env. The same error is sent once per alert_minutes.
    | Test with: php artisan alert:test
    */
    'alert_email' => env('ALERT_EMAIL', ''),
    'alert_minutes' => (int) env('ALERT_MINUTES', 60),

    /*
    | Proxies whose X-Forwarded-For / -Proto headers are believed, so
    | $request->ip() is the visitor and not the proxy (the per-IP rate limits
    | and the admin login lockout depend on it). Default: Cloudflare's ranges
    | (https://www.cloudflare.com/ips/), as the site is behind Cloudflare.
    | Only these are trusted: the server is also reachable directly by its
    | IP address, where anyone could send a fake X-Forwarded-For.
    | TRUSTED_PROXIES=a,b (comma-separated IPs/CIDRs) replaces the list.
    */
    'trusted_proxies' => env('TRUSTED_PROXIES')
        ? array_map('trim', explode(',', (string) env('TRUSTED_PROXIES')))
        : [
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
            '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        ],
];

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

    // Download links handed to installs are valid this long.
    'download_minutes' => 30,
];

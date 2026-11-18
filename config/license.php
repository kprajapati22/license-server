<?php

return [
    /*
    | Envato personal token of the item's author, with the permission
    | "View your items' sales history". Create it at build.envato.com.
    | It stays on this server only; RankPilot installs never see it.
    */
    'envato_token' => env('ENVATO_TOKEN', ''),

    // The CodeCanyon item id of RankPilot AI (the number in the item URL).
    'envato_item_id' => (int) env('ENVATO_ITEM_ID', 0),

    // A sale is checked with Envato again after this many days.
    'reverify_days' => 7,

    /*
    | RSA public key that every release package must be signed with
    | (scripts/sign-release.php in the RankPilot repo). release:add refuses
    | a package whose signature does not match, so a stolen server login
    | alone cannot push a bad update: installs check the same signature.
    */
    'public_key' => resource_path('release-signing.pub'),

    // Download links handed to installs are valid this long.
    'download_minutes' => 30,
];

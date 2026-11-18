<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response('RankPilot AI license server', 200, ['Content-Type' => 'text/plain']));

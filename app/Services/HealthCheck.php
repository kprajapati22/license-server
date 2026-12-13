<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Run by /up: fails when the database or the release storage is down, not only PHP. */
class HealthCheck
{
    public function run(): void
    {
        DB::select('select 1');
        if (! is_writable(storage_path('app'))) {
            throw new RuntimeException('storage/app is not writable.');
        }
    }
}

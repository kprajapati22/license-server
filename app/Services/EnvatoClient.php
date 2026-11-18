<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Envato Market API: looks up a sale of the author's item by purchase code.
 * https://build.envato.com/api/#market_0_getAuthorSale
 */
class EnvatoClient
{
    /**
     * @return array{buyer: ?string, license: ?string, item_id: int, sold_at: ?string, supported_until: ?string}|null null = not a sale of ours
     *
     * @throws ApiError envato_unavailable when Envato cannot answer right now
     */
    public function sale(string $code): ?array
    {
        $token = (string) config('license.envato_token');
        if ($token === '') {
            Log::error('ENVATO_TOKEN is not set on the license server.');
            throw new ApiError('envato_unavailable', 503, 'The license server is not configured yet.');
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(15)
                ->withUserAgent('RankPilot license server')
                ->get('https://api.envato.com/v3/market/author/sale', ['code' => strtolower(trim($code))]);
        } catch (ConnectionException) {
            throw new ApiError('envato_unavailable', 503, 'Envato could not be reached.');
        }

        // 404: no sale with this code (also for codes of other authors' items).
        if ($response->status() === 404 || $response->status() === 400) {
            return null;
        }

        if (! $response->successful()) {
            // 401/403 = bad token (author must fix), 429/5xx = try later.
            Log::error('Envato API error', ['status' => $response->status()]);
            throw new ApiError('envato_unavailable', 503, 'Envato could not check the code right now.');
        }

        $itemId = (int) $response->json('item.id');
        if ($itemId === 0 || $itemId !== (int) config('license.envato_item_id')) {
            return null; // a real sale, but of another item
        }

        return [
            'buyer' => $response->json('buyer'),
            'license' => $response->json('license'),
            'item_id' => $itemId,
            'sold_at' => $response->json('sold_at'),
            'supported_until' => $response->json('supported_until'),
        ];
    }
}

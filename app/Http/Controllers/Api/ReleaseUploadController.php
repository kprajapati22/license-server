<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ApiError;
use App\Services\AuditLog;
use App\Services\ReleaseStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Upload from the GitHub release workflow (RankPilot repo,
 * .github/workflows/release.yml). Needs the upload token
 * (RELEASE_UPLOAD_TOKEN) and a package signed with the product's key.
 * Always stored as a draft: an admin publishes it in the web panel.
 */
class ReleaseUploadController extends Controller
{
    public function __invoke(Request $request, ReleaseStore $store): JsonResponse
    {
        $token = (string) config('license.upload_token');
        if ($token === '' || ! hash_equals($token, (string) $request->bearerToken())) {
            throw new ApiError('unauthorized', 401, 'A valid upload token is required.');
        }

        $data = $request->validate([
            'product' => ['required', 'string', 'max:60'],
            'version' => ['required', 'string', 'max:20'],
            'package' => ['required', 'file', 'max:'.(int) config('license.upload_max_kb')],
            'signature' => ['required', 'string', 'max:2000'],
            'changelog' => ['nullable', 'string', 'max:500000'], // stored shortened to 20,000 characters
            'min_php' => ['nullable', 'string', 'max:10'],
        ]);

        $product = Product::forRequest($data['product']);
        $release = $store->store(
            $product,
            $request->file('package')->getRealPath(),
            ltrim($data['version'], 'v'),
            $data['signature'],
            $data['changelog'] ?? null,
            $data['min_php'] ?? '8.2',
            draft: true,
            replacePublished: false,
        );

        app(AuditLog::class)->record('release.uploaded', "{$product->name} {$release->version}", [
            'size' => $release->size, 'sha256' => $release->sha256, 'status' => 'draft',
        ], 'Release upload API');

        return response()->json([
            'product' => $product->slug,
            'version' => $release->version,
            'size' => $release->size,
            'sha256' => $release->sha256,
            'status' => 'draft',
            'message' => "{$product->name} {$release->version} uploaded as a draft. Publish it in the admin panel: ".url('/admin/releases'),
        ], 201);
    }
}

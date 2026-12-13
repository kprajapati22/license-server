<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activation;
use App\Models\Product;
use App\Models\Release;
use App\Services\LicenseManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The newest release for an activated install, and its download. */
class UpdateController extends Controller
{
    public function __construct(private LicenseManager $licenses) {}

    public function latest(Request $request): JsonResponse
    {
        $data = LicenseController::credentials($request);
        $product = Product::forRequest($data['product'] ?? null);
        $activation = $this->licenses->authenticate($product, $data['purchase_code'], $data['domain'], $data['token'], $data['app_version'] ?? null);

        $release = Release::newerThan($product, (string) ($data['app_version'] ?? '0.0.0'));
        if ($release === null) {
            return response()->json(['update' => null]);
        }

        return response()->json(['update' => [
            'version' => $release->version,
            'changelog' => (string) $release->changelog,
            'size' => $release->size,
            'sha256' => $release->sha256,
            'signature' => $release->signature,
            'min_php' => $release->min_php,
            'released_at' => $release->published_at?->toIso8601String(),
            'download_url' => URL::temporarySignedRoute('updates.download', now()->addMinutes((int) config('license.download_minutes', 30)), [
                'release' => $release->id,
                'activation' => $activation->id,
            ]),
        ]]);
    }

    /** Signed link from latest(); the activation must still be live. */
    public function download(Release $release, Activation $activation): StreamedResponse
    {
        abort_if($activation->deactivated_at !== null || $activation->license->isRevoked(), 403);
        abort_unless($release->product_id === $activation->license->product_id, 403);
        abort_unless(Storage::disk('local')->exists($release->path), 404);

        return Storage::disk('local')->download($release->path, $release->product->slug.'-'.$release->version.'.zip');
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LicenseManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Called by RankPilot installs: activate, check and release a purchase code. */
class LicenseController extends Controller
{
    public function __construct(private LicenseManager $licenses) {}

    public function activate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'purchase_code' => ['required', 'string', 'regex:/^\s*[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\s*$/i'],
            'domain' => ['required', 'string', 'max:253'],
            'install_id' => ['nullable', 'uuid'],
            'app_version' => ['nullable', 'string', 'max:20'],
        ]);

        return response()->json($this->licenses->activate($data['purchase_code'], $data['domain'], $data['install_id'] ?? null, $data['app_version'] ?? null));
    }

    public function check(Request $request): JsonResponse
    {
        $data = $this->credentials($request);
        $this->licenses->authenticate($data['purchase_code'], $data['domain'], $data['token'], $data['app_version'] ?? null);

        return response()->json(['status' => 'active']);
    }

    public function deactivate(Request $request): JsonResponse
    {
        $data = $this->credentials($request);
        $this->licenses->deactivate($data['purchase_code'], $data['domain'], $data['token']);

        return response()->json(['status' => 'released']);
    }

    /** @return array{purchase_code: string, domain: string, token: string, app_version?: string} */
    public static function credentials(Request $request): array
    {
        return $request->validate([
            'purchase_code' => ['required', 'string', 'max:64'],
            'domain' => ['required', 'string', 'max:253'],
            'token' => ['required', 'string', 'max:100'],
            'app_version' => ['nullable', 'string', 'max:20'],
        ]);
    }
}

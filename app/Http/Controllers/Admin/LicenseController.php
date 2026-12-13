<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activation;
use App\Models\License;
use App\Models\Product;
use App\Services\AuditLog;
use App\Services\LicenseManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Licenses: find a buyer, free a domain, revoke or restore. Only code
 * hashes are stored, so a license is found by its last 4 characters,
 * the buyer's Envato name, a domain, or the full code.
 */
class LicenseController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $productId = $request->integer('product') ?: null;
        $status = $request->query('status');

        $licenses = License::with(['product', 'activations' => fn ($a) => $a->active()])
            ->when($productId, fn ($query) => $query->where('product_id', $productId))
            ->when($status === 'revoked', fn ($query) => $query->whereNotNull('revoked_at'))
            ->when($status === 'active', fn ($query) => $query->whereNull('revoked_at'))
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.$q.'%';
                $query->where(fn ($w) => $w
                    ->where('code_hash', License::hashCode($q))
                    ->orWhere('code_hint', strtolower($q))
                    ->orWhere('buyer', 'like', $like)
                    ->orWhereHas('activations', fn ($a) => $a->where('domain', 'like', $like)));
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.licenses.index', [
            'licenses' => $licenses,
            'products' => Product::orderBy('name')->get(),
            'q' => $q,
            'productId' => $productId,
            'status' => $status,
        ]);
    }

    public function show(License $license): View
    {
        $license->load(['product', 'activations' => fn ($a) => $a->orderByRaw('deactivated_at is not null')->latest('updated_at')]);

        return view('admin.licenses.show', compact('license'));
    }

    /** Frees one domain (activation) so the buyer can install elsewhere. */
    public function release(License $license, Activation $activation, LicenseManager $manager): RedirectResponse
    {
        abort_unless($activation->license_id === $license->id, 404);
        $manager->release($license, $activation->domain);
        app(AuditLog::class)->record('license.domain_released', AuditLog::licenseLabel($license), ['domain' => $activation->domain]);

        return back()->with('status', "{$activation->domain} released: the code can be activated on another domain.");
    }

    public function revoke(License $license): RedirectResponse
    {
        $license->forceFill(['revoked_at' => now()])->save();
        app(AuditLog::class)->record('license.revoked', AuditLog::licenseLabel($license));

        return back()->with('status', 'License revoked: checks and updates are refused.');
    }

    public function restore(License $license): RedirectResponse
    {
        $license->forceFill(['revoked_at' => null])->save();
        app(AuditLog::class)->record('license.restored', AuditLog::licenseLabel($license));

        return back()->with('status', 'License restored.');
    }

    public function note(Request $request, License $license): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $license->forceFill(['note' => $data['note'] ?? null])->save();
        app(AuditLog::class)->record('license.note', AuditLog::licenseLabel($license), ['note' => $data['note'] ?? null]);

        return back()->with('status', 'Note saved.');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Release;
use App\Services\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Releases: offer a draft to installs or withdraw it. Uploading stays a
 * command (release:add), which checks the zip's signature.
 */
class ReleaseController extends Controller
{
    public function index(Request $request): View
    {
        $productId = $request->integer('product') ?: null;
        $releases = Release::with('product')
            ->when($productId, fn ($q) => $q->where('product_id', $productId))
            ->latest('id')->paginate(25)->withQueryString();

        return view('admin.releases.index', [
            'releases' => $releases,
            'products' => Product::orderBy('name')->get(),
            'productId' => $productId,
        ]);
    }

    public function publish(Release $release): RedirectResponse
    {
        $release->forceFill(['published_at' => now()])->save();
        app(AuditLog::class)->record('release.published', "{$release->product->name} {$release->version}");

        return back()->with('status', "{$release->product->name} {$release->version} is now offered to installs.");
    }

    public function unpublish(Release $release): RedirectResponse
    {
        $release->forceFill(['published_at' => null])->save();
        app(AuditLog::class)->record('release.unpublished', "{$release->product->name} {$release->version}");

        return back()->with('status', "{$release->product->name} {$release->version} is no longer offered.");
    }
}

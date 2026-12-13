<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activation;
use App\Models\Product;
use App\Models\Release;
use Illuminate\View\View;

/** Overview: each product's licenses and installs, and the latest activations. */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $products = Product::orderBy('name')
            ->withCount([
                'licenses',
                'licenses as revoked_count' => fn ($q) => $q->whereNotNull('revoked_at'),
            ])
            ->get()
            ->each(function (Product $product) {
                $product->live_installs = Activation::active()->where('is_local', false)
                    ->whereHas('license', fn ($q) => $q->where('product_id', $product->id)->whereNull('revoked_at'))->count();
                $product->latest_release = Release::newerThan($product, '0.0.0')?->version;
            });

        $recent = Activation::with('license.product')->latest('updated_at')->limit(15)->get();

        return view('admin.dashboard', compact('products', 'recent'));
    }
}

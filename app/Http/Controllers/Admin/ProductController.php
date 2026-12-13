<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Products: add one, set its Envato item id (ends pre-launch), name and signing key. */
class ProductController extends Controller
{
    public function index(): View
    {
        $products = Product::withCount(['licenses', 'releases'])->orderBy('name')->get();

        return view('admin.products.index', compact('products'));
    }

    public function create(): View
    {
        return view('admin.products.form', ['product' => new Product]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $product = Product::create($data);
        app(AuditLog::class)->record('product.created', "{$product->name} ({$product->slug})", ['envato_item_id' => $product->envato_item_id, 'own_public_key' => $product->public_key !== null]);

        return redirect()->route('admin.products.index')->with('status', "{$product->name} added".($product->isPreLaunch() ? ' (pre-launch).' : '.'));
    }

    public function edit(Product $product): View
    {
        return view('admin.products.form', compact('product'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);
        $product->update($data);
        if ($product->wasChanged()) {
            app(AuditLog::class)->record('product.updated', "{$product->name} ({$product->slug})", AuditLog::changes($product));
        }

        return redirect()->route('admin.products.index')->with('status', "{$product->name} saved: ".($product->isPreLaunch()
            ? 'pre-launch, purchase codes are not checked yet.'
            : "Envato item {$product->envato_item_id}, purchase codes are checked."));
    }

    /** Same rules as php artisan product:save. The slug cannot change: installs send it. */
    private function validated(Request $request, ?Product $product): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'envato_item_id' => ['nullable', 'integer', 'min:1', 'max:4294967295', Rule::unique('products', 'envato_item_id')->ignore($product?->id)],
            'public_key' => ['nullable', 'string', 'max:5000', function ($attr, $value, $fail) {
                if (openssl_pkey_get_public((string) $value) === false) {
                    $fail('That is not a PEM public key.');
                }
            }],
        ];
        if ($product === null) {
            $rules['slug'] = ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:products,slug'];
        }

        $data = $request->validate($rules, [
            'slug.regex' => 'The slug may only contain a-z, 0-9 and dashes, e.g. rankpilot-ai.',
            'envato_item_id.unique' => 'That item id already belongs to another product.',
        ]);

        $data['envato_item_id'] = $data['envato_item_id'] ?? null;
        // An empty box keeps the current key; "Use the default key" clears it.
        if (blank($data['public_key'] ?? null)) {
            unset($data['public_key']);
        }
        if ($request->boolean('default_key')) {
            $data['public_key'] = null;
        }

        return $data;
    }
}

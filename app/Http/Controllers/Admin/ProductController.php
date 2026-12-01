<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(): View
    {
        $products = Product::with(['tokens' => fn ($q) => $q->orderByDesc('id')])
            ->withCount(['allocatedPartUnits', 'assembledSets'])
            ->orderBy('code')
            ->get();

        return view('admin.products', compact('products'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:products,code'],
            'name' => ['required', 'string', 'max:150'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        Product::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.products.index')->with('success', 'Produk berhasil ditambahkan.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('products', 'code')->ignore($product->id)],
            'name' => ['required', 'string', 'max:150'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $product->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('admin.products.index')->with('success', 'Data produk berhasil diperbarui.');
    }

    public function createToken(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'token_name' => ['required', 'string', 'max:100'],
        ]);

        $newToken = $product->createToken(trim($validated['token_name']));

        return redirect()
            ->route('admin.products.index')
            ->with('generated_token', [
                'product_code' => $product->code,
                'token_name' => $validated['token_name'],
                'plain_text' => $newToken->plainTextToken,
            ]);
    }

    public function revokeToken(Product $product, int $tokenId): RedirectResponse
    {
        $product->tokens()->where('id', $tokenId)->delete();

        return redirect()->route('admin.products.index')->with('success', 'Token API berhasil dicabut.');
    }
}

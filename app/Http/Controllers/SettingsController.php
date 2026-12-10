<?php

namespace App\Http\Controllers;

use App\Enums\ProductSyncMode;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartComposition;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        $makers = Maker::query()
            ->withCount('partUnits')
            ->orderBy('name')
            ->get();

        $products = Product::query()
            ->with(['tokens' => fn ($q) => $q->latest()])
            ->withCount('partUnits')
            ->orderByRaw("CASE WHEN code = 'P9' THEN 0 ELSE 1 END, code")
            ->get();

        $parts = Part::query()
            ->with(['product:id,code', 'componentParts:id,code,name'])
            ->orderBy('product_id')
            ->orderBy('role')
            ->orderByRaw('CAST(code AS UNSIGNED), code')
            ->get();

        $componentOptions = Part::query()
            ->with('product:id,code')
            ->orderBy('product_id')
            ->orderByRaw('CAST(code AS UNSIGNED), code')
            ->get(['id', 'product_id', 'code', 'name', 'role']);

        return view('gudang.settings', [
            'makers' => $makers,
            'parts' => $parts,
            'componentOptions' => $componentOptions,
            'products' => $products,
            'syncModes' => ProductSyncMode::cases(),
        ]);
    }

    public function storeMaker(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:makers,name'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        Maker::create([
            'name' => trim($validated['name']),
            'notes' => isset($validated['notes']) ? trim($validated['notes']) ?: null : null,
            'is_active' => true,
        ]);

        return redirect()->route('admin.settings.index')->with('success', 'Maker ditambahkan.');
    }

    public function updateMaker(Request $request, Maker $maker): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('makers', 'name')->ignore($maker->id)],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $maker->update([
            'name' => trim($validated['name']),
            'notes' => isset($validated['notes']) ? trim($validated['notes']) ?: null : null,
        ]);

        return redirect()->route('admin.settings.index')->with('success', 'Maker diperbarui.');
    }

    public function destroyMaker(Maker $maker): RedirectResponse
    {
        $maker->delete();

        return redirect()->route('admin.settings.index')->with('success', 'Maker dihapus.');
    }

    public function storePart(Request $request): RedirectResponse
    {
        $productId = (int) $request->input('product_id');

        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('parts', 'code')->where(fn ($q) => $q->where('product_id', $productId)),
            ],
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', Rule::in([Part::ROLE_MAIN, Part::ROLE_COMPONENT])],
            'is_composite' => ['nullable', 'boolean'],
            'component_ids' => ['nullable', 'array'],
            'component_ids.*' => ['integer', 'exists:parts,id'],
        ]);

        $isComposite = $request->boolean('is_composite') && $validated['role'] === Part::ROLE_MAIN;

        DB::transaction(function () use ($validated, $isComposite) {
            $part = Part::create([
                'product_id' => (int) $validated['product_id'],
                'code' => trim($validated['code']),
                'name' => trim($validated['name']),
                'role' => $validated['role'],
                'is_composite' => $isComposite,
            ]);

            if ($isComposite && !empty($validated['component_ids'])) {
                $compIds = array_values(array_unique(array_filter(
                    array_map('intval', $validated['component_ids']),
                    fn (int $id) => $id > 0 && $id !== $part->id
                )));

                foreach ($compIds as $compId) {
                    PartComposition::create([
                        'parent_part_id' => $part->id,
                        'component_part_id' => $compId,
                        'qty_per_unit' => 1,
                    ]);
                }
            }
        });

        return redirect()->route('admin.settings.index')->with('success', 'Part katalog ditambahkan.');
    }

    public function updatePart(Request $request, Part $part): RedirectResponse
    {
        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('parts', 'code')
                    ->where(fn ($q) => $q->where('product_id', $part->product_id))
                    ->ignore($part->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', Rule::in([Part::ROLE_MAIN, Part::ROLE_COMPONENT])],
            'is_composite' => ['nullable', 'boolean'],
            'component_ids' => ['nullable', 'array'],
            'component_ids.*' => ['integer', 'exists:parts,id'],
        ]);

        $isComposite = $request->boolean('is_composite') && $validated['role'] === Part::ROLE_MAIN;

        DB::transaction(function () use ($part, $validated, $isComposite) {
            $part->update([
                'code' => trim($validated['code']),
                'name' => trim($validated['name']),
                'role' => $validated['role'],
                'is_composite' => $isComposite,
            ]);

            PartComposition::where('parent_part_id', $part->id)->delete();

            if ($isComposite && !empty($validated['component_ids'])) {
                $compIds = array_values(array_unique(array_filter(
                    array_map('intval', $validated['component_ids']),
                    fn (int $id) => $id > 0 && $id !== $part->id
                )));

                foreach ($compIds as $compId) {
                    PartComposition::create([
                        'parent_part_id' => $part->id,
                        'component_part_id' => $compId,
                        'qty_per_unit' => 1,
                    ]);
                }
            }
        });

        return redirect()->route('admin.settings.index')->with('success', 'Part katalog diperbarui.');
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:products,code'],
            'name' => ['required', 'string', 'max:120'],
            'sync_mode' => ['required', Rule::in(['fa_pull', 'manual_api'])],
            'fa_connection' => ['nullable', 'string', 'max:50'],
        ]);

        Product::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'sync_mode' => $validated['sync_mode'],
            'fa_connection' => trim((string) ($validated['fa_connection'] ?? '')) ?: null,
            'is_active' => true,
        ]);

        return redirect()->route('admin.settings.index')->with('success', 'Produk ditambahkan.');
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('products', 'code')->ignore($product->id)],
            'name' => ['required', 'string', 'max:120'],
            'sync_mode' => ['required', Rule::in(['fa_pull', 'manual_api'])],
            'fa_connection' => ['nullable', 'string', 'max:50'],
        ]);

        $product->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'sync_mode' => $validated['sync_mode'],
            'fa_connection' => trim((string) ($validated['fa_connection'] ?? '')) ?: null,
        ]);

        return redirect()->route('admin.settings.index')->with('success', 'Produk diperbarui.');
    }

    public function destroyProduct(Product $product): RedirectResponse
    {
        if ($product->partUnits()->exists() || $product->parts()->exists()) {
            return redirect()->route('admin.settings.index')->with('error', 'Produk masih memiliki part atau unit.');
        }

        $product->tokens()->delete();
        $product->delete();

        return redirect()->route('admin.settings.index')->with('success', 'Produk dihapus.');
    }

    public function createToken(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'token_name' => ['nullable', 'string', 'max:60'],
        ]);

        $tokenName = trim((string) ($validated['token_name'] ?? '')) ?: 'sync-client';
        $newToken = $product->createToken($tokenName);

        return redirect()->route('admin.settings.index')
            ->with('success', "Token API {$product->code} dibuat.")
            ->with('new_token_plain', $newToken->plainTextToken)
            ->with('new_token_product', $product->code);
    }

    public function revokeToken(Product $product, int $tokenId): RedirectResponse
    {
        $product->tokens()->where('id', $tokenId)->delete();

        return redirect()->route('admin.settings.index')->with('success', 'Token API dicabut.');
    }
}

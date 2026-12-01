<?php

namespace App\Http\Controllers;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartComposition;
use App\Models\Product;
use App\Services\PartQueryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(
        private readonly PartQueryService $partQuery
    ) {
    }

    public function index(): View
    {
        $makers = Maker::query()
            ->withCount('partUnits')
            ->orderBy('name')
            ->get();

        $parts = Part::query()
            ->with('componentParts:id,part_code,name')
            ->orderBy('role')
            ->orderBy('part_code')
            ->get();

        $componentOptions = Part::query()
            ->orderBy('role')
            ->orderBy('part_code')
            ->get(['id', 'part_code', 'name', 'role']);

        $products = Product::query()
            ->with(['tokens' => fn ($q) => $q->latest()])
            ->withCount('partUnits')
            ->orderBy('code')
            ->get();

        return view('gudang.settings', [
            'makers' => $makers,
            'parts' => $parts,
            'componentOptions' => $componentOptions,
            'products' => $products,
        ]);
    }

    public function storeMaker(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:makers,name'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        Maker::create([
            'name' => trim($validated['name']),
            'notes' => isset($validated['notes']) ? trim($validated['notes']) ?: null : null,
        ]);

        return redirect()->route('admin.settings.index')->with('success', 'Maker berhasil ditambahkan.');
    }

    public function updateMaker(Request $request, Maker $maker): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('makers', 'name')->ignore($maker->id)],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $maker->update([
            'name' => trim($validated['name']),
            'notes' => isset($validated['notes']) ? trim($validated['notes']) ?: null : null,
        ]);

        return redirect()->route('admin.settings.index')->with('success', 'Maker berhasil diperbarui.');
    }

    public function destroyMaker(Maker $maker): RedirectResponse
    {
        $maker->delete();

        return redirect()->route('admin.settings.index')->with('success', 'Maker dihapus.');
    }

    public function storePart(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'part_code' => ['required', 'string', 'max:50', 'unique:parts,part_code'],
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', Rule::in([Part::ROLE_MAIN, Part::ROLE_COMPONENT])],
            'is_composite' => ['nullable', 'boolean'],
            'component_ids' => ['nullable', 'array'],
            'component_ids.*' => ['integer', 'exists:parts,id'],
        ]);

        $isComposite = $request->boolean('is_composite') && $validated['role'] === Part::ROLE_MAIN;

        DB::transaction(function () use ($validated, $isComposite) {
            $part = Part::create([
                'part_code' => trim($validated['part_code']),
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
                    ]);
                }
            }
        });

        return redirect()->route('admin.settings.index')->with('success', 'Part katalog berhasil ditambahkan.');
    }

    public function updatePart(Request $request, Part $part): RedirectResponse
    {
        $validated = $request->validate([
            'part_code' => ['required', 'string', 'max:50', Rule::unique('parts', 'part_code')->ignore($part->id)],
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', Rule::in([Part::ROLE_MAIN, Part::ROLE_COMPONENT])],
            'is_composite' => ['nullable', 'boolean'],
            'component_ids' => ['nullable', 'array'],
            'component_ids.*' => ['integer', 'exists:parts,id'],
        ]);

        $isComposite = $request->boolean('is_composite') && $validated['role'] === Part::ROLE_MAIN;

        DB::transaction(function () use ($part, $validated, $isComposite) {
            $part->update([
                'part_code' => trim($validated['part_code']),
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
        ]);

        Product::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
        ]);

        return redirect()->route('admin.settings.index')->with('success', 'Produk berhasil ditambahkan.');
    }

    public function createToken(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'token_name' => ['nullable', 'string', 'max:60'],
        ]);

        $tokenName = trim((string) ($validated['token_name'] ?? '')) ?: 'sync-client';
        $newToken = $product->createToken($tokenName);

        return redirect()->route('admin.settings.index')
            ->with('success', "Token API untuk {$product->code} dibuat.")
            ->with('new_token_plain', $newToken->plainTextToken)
            ->with('new_token_product', $product->code);
    }

    public function revokeToken(Product $product, int $tokenId): RedirectResponse
    {
        $product->tokens()->where('id', $tokenId)->delete();

        return redirect()->route('admin.settings.index')->with('success', 'Token API dicabut.');
    }
}

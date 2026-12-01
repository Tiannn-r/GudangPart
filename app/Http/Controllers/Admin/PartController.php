<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\PartComposition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PartController extends Controller
{
    public function index(): View
    {
        $parts = Part::with(['compositions.componentPart:id,part_code,name'])
            ->withCount('partUnits')
            ->orderBy('role')
            ->orderBy('part_code')
            ->get();

        $componentParts = Part::where('role', Part::ROLE_COMPONENT)
            ->orderBy('part_code')
            ->get(['id', 'part_code', 'name']);

        return view('admin.parts', compact('parts', 'componentParts'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'part_code' => ['required', 'string', 'max:30', 'unique:parts,part_code'],
            'name' => ['required', 'string', 'max:150'],
            'role' => ['required', Rule::in([Part::ROLE_MAIN, Part::ROLE_COMPONENT])],
            'is_composite' => ['nullable', 'boolean'],
            'component_ids' => ['nullable', 'array'],
            'component_ids.*' => ['integer', 'exists:parts,id'],
        ]);

        $isComposite = $validated['role'] === Part::ROLE_MAIN && $request->boolean('is_composite');

        DB::transaction(function () use ($validated, $isComposite) {
            $part = Part::create([
                'part_code' => trim($validated['part_code']),
                'name' => trim($validated['name']),
                'role' => $validated['role'],
                'is_composite' => $isComposite,
            ]);

            if ($isComposite && !empty($validated['component_ids'])) {
                $this->replaceCompositions($part, $validated['component_ids']);
            }
        });

        return redirect()->route('admin.parts.index')->with('success', 'Part katalog berhasil ditambahkan.');
    }

    public function update(Request $request, Part $part): RedirectResponse
    {
        $validated = $request->validate([
            'part_code' => ['required', 'string', 'max:30', Rule::unique('parts', 'part_code')->ignore($part->id)],
            'name' => ['required', 'string', 'max:150'],
            'role' => ['required', Rule::in([Part::ROLE_MAIN, Part::ROLE_COMPONENT])],
            'is_composite' => ['nullable', 'boolean'],
            'component_ids' => ['nullable', 'array'],
            'component_ids.*' => ['integer', 'exists:parts,id'],
        ]);

        $isComposite = $validated['role'] === Part::ROLE_MAIN && $request->boolean('is_composite');

        DB::transaction(function () use ($part, $validated, $isComposite) {
            $part->update([
                'part_code' => trim($validated['part_code']),
                'name' => trim($validated['name']),
                'role' => $validated['role'],
                'is_composite' => $isComposite,
            ]);

            if ($isComposite) {
                $this->replaceCompositions($part, $validated['component_ids'] ?? []);
            } else {
                PartComposition::where('parent_part_id', $part->id)->delete();
            }
        });

        return redirect()->route('admin.parts.index')->with('success', 'Data part berhasil diperbarui.');
    }

    /**
     * @param array<int, int|string> $componentIds
     */
    private function replaceCompositions(Part $parentPart, array $componentIds): void
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $componentIds),
            fn (int $id) => $id > 0 && $id !== $parentPart->id
        )));

        PartComposition::where('parent_part_id', $parentPart->id)->delete();

        foreach ($cleanIds as $componentId) {
            PartComposition::create([
                'parent_part_id' => $parentPart->id,
                'component_part_id' => $componentId,
                'qty_required' => 1,
            ]);
        }
    }
}

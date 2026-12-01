<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Maker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MakerController extends Controller
{
    public function index(): View
    {
        $makers = Maker::withCount(['partUnits', 'partUnitComponents'])
            ->orderBy('name')
            ->get();

        return view('admin.makers', compact('makers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:makers,code'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in([Maker::CATEGORY_INTERNAL, Maker::CATEGORY_EXTERNAL])],
            'is_active' => ['nullable', 'boolean'],
        ]);

        Maker::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.makers.index')->with('success', 'Maker berhasil ditambahkan.');
    }

    public function update(Request $request, Maker $maker): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('makers', 'code')->ignore($maker->id)],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in([Maker::CATEGORY_INTERNAL, Maker::CATEGORY_EXTERNAL])],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $maker->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('admin.makers.index')->with('success', 'Data maker berhasil diperbarui.');
    }
}

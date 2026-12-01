<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShiftController extends Controller
{
    public function index(): View
    {
        $shifts = Shift::orderBy('code')->get();

        return view('admin.shifts', compact('shifts'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:shifts,code'],
            'name' => ['required', 'string', 'max:50'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'crosses_midnight' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        Shift::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'start_time' => $validated['start_time'] . ':00',
            'end_time' => $validated['end_time'] . ':00',
            'crosses_midnight' => $request->boolean('crosses_midnight'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.shifts.index')->with('success', 'Shift berhasil ditambahkan.');
    }

    public function update(Request $request, Shift $shift): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('shifts', 'code')->ignore($shift->id)],
            'name' => ['required', 'string', 'max:50'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'crosses_midnight' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $shift->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'start_time' => $validated['start_time'] . ':00',
            'end_time' => $validated['end_time'] . ':00',
            'crosses_midnight' => $request->boolean('crosses_midnight'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('admin.shifts.index')->with('success', 'Data shift berhasil diperbarui.');
    }
}

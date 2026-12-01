<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\Shift;
use App\Services\BulkMakerUpdateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BulkMakerController extends Controller
{
    public function __construct(
        private readonly BulkMakerUpdateService $bulkMakerService
    ) {
    }

    public function index(): View
    {
        $missingCount = PartUnit::whereNull('maker_id')->count();
        $totalUnits = PartUnit::count();
        $parts = Part::where('role', Part::ROLE_MAIN)->orderBy('part_code')->get(['id', 'part_code', 'name', 'is_composite']);
        $makers = Maker::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'category']);
        $shifts = Shift::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);

        return view('admin.bulk-maker', compact(
            'missingCount',
            'totalUnits',
            'parts',
            'makers',
            'shifts'
        ));
    }

    public function download(Request $request): StreamedResponse
    {
        $partCode = $request->input('part_code');
        $suffix = $partCode ? "part-{$partCode}" : 'semua';
        $filename = 'part-tanpa-maker-' . $suffix . '-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($partCode) {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }
            $this->bulkMakerService->writeMissingMakerCsv($handle, $partCode);
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:20480'],
            'only_empty_maker' => ['nullable', 'boolean'],
        ]);

        $file = $request->file('csv_file');
        $onlyEmpty = $request->boolean('only_empty_maker', true);

        $summary = $this->bulkMakerService->importFromCsv(
            $file->getRealPath(),
            $onlyEmpty
        );

        return redirect()
            ->route('admin.bulk-maker.index')
            ->with('bulk_summary', $summary);
    }
}

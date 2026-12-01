<?php

namespace App\Http\Controllers;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\Product;
use App\Models\Shift;
use App\Services\DirectorDashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DirectorDashboardController extends Controller
{
    public function __construct(
        private readonly DirectorDashboardService $dashboardService
    ) {
    }

    public function index(Request $request): View
    {
        $tab = $request->input('tab', 'parts');
        if (!in_array($tab, ['parts', 'sets', 'makers'], true)) {
            $tab = 'parts';
        }

        $filters = $request->only([
            'sn',
            'maker_id',
            'shift_id',
            'date_from',
            'date_to',
            'product_id',
            'part_id',
            'status',
        ]);

        $kpis = $this->dashboardService->getKpis();

        $partUnits = $tab === 'parts'
            ? $this->dashboardService->paginatePartUnits($filters, 50)
            : null;

        $assembledSets = $tab === 'sets'
            ? $this->dashboardService->paginateAssembledSets($filters, 50)
            : null;

        $makerMatrix = $tab === 'makers'
            ? $this->dashboardService->getMakerMatrix()
            : collect();

        $makers = Maker::orderBy('name')->get(['id', 'code', 'name', 'category']);
        $shifts = Shift::orderBy('code')->get(['id', 'code', 'name']);
        $products = Product::orderBy('code')->get(['id', 'code', 'name']);
        $parts = Part::where('role', Part::ROLE_MAIN)->orderBy('part_code')->get(['id', 'part_code', 'name', 'is_composite']);

        $statusOptions = [
            PartUnit::STATUS_TERSEDIA,
            PartUnit::STATUS_SUPPLIED,
            PartUnit::STATUS_DONE,
            PartUnit::STATUS_HOLD,
            PartUnit::STATUS_SCRAP,
            PartUnit::STATUS_DECLINED,
        ];

        return view('dashboard.index', compact(
            'tab',
            'filters',
            'kpis',
            'partUnits',
            'assembledSets',
            'makerMatrix',
            'makers',
            'shifts',
            'products',
            'parts',
            'statusOptions'
        ));
    }

    public function showSet(int $assembledSet): View
    {
        $set = $this->dashboardService->getSetTree($assembledSet);

        return view('dashboard.set-detail', compact('set'));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $filters = $request->only([
            'sn',
            'maker_id',
            'shift_id',
            'date_from',
            'date_to',
            'product_id',
            'part_id',
            'status',
        ]);

        $filename = 'gudang-part-export-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($filters) {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }
            $this->dashboardService->writeFilteredCsv($handle, $filters);
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}

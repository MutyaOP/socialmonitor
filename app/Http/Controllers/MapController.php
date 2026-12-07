<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\RegionMapService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class MapController extends Controller
{
    public function index(Request $request, RegionMapService $service)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : now()->subDays(29)->startOfDay();
        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();
        $categoryId = $data['category_id'] ?? null;

        $regions = $service->build($from, $to, $categoryId);

        return view('map.index', [
            'regions' => $regions,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'categoryId' => $categoryId,
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'totals' => [
                'texts' => array_sum(array_column($regions, 'total')),
                'regions' => count($regions),
                'high' => count(array_filter($regions, fn($r) => $r['level'] === 'high')),
            ],
        ]);
    }
}

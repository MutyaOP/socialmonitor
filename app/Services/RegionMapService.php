<?php

namespace App\Services;

use App\Models\Post;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ЕГЖ 2: өңірлер картасына арналған есептеулер.
 * Әр өңір үшін мәтін саны, теріс үлесі, орташа ауырлық, қауіп индексі және ең жиі санат есептеледі.
 */
class RegionMapService
{
    /**
     * @return array<int, array{region:string, lat:float|null, lng:float|null, total:int, negative:int,
     *     neg_share:int, avg_severity:int, high:int, risk:int, level:string, top_category:?string, top_count:int}>
     */
    public function build(Carbon $from, Carbon $to, ?int $categoryId = null): array
    {
        $base = Post::query()
            ->whereBetween('published_at', [$from, $to])
            ->when($categoryId, fn($q, $v) => $q->whereHas('categories', fn($c) => $c->where('categories.id', $v)));

        $rows = (clone $base)
            ->select('region',
                DB::raw('count(*) as total'),
                DB::raw("sum(case when sentiment = 'negative' then 1 else 0 end) as negative"),
                DB::raw("sum(case when severity = 'high' then 1 else 0 end) as high"),
                DB::raw('avg(severity_score) as avg_severity'))
            ->groupBy('region')
            ->get();

        // Әр өңірдегі ең жиі кездесетін негізгі санат
        $top = DB::table('category_post')
            ->join('posts', 'posts.id', '=', 'category_post.post_id')
            ->join('categories', 'categories.id', '=', 'category_post.category_id')
            ->where('category_post.is_primary', true)
            ->whereIn('posts.id', (clone $base)->select('posts.id'))
            ->select('posts.region', 'categories.name', DB::raw('count(*) as c'))
            ->groupBy('posts.region', 'categories.name')
            ->get()
            ->groupBy('region')
            ->map(fn($g) => $g->sortByDesc('c')->first());

        $coords = config('socialmonitor.region_coords', []);
        $result = [];
        foreach ($rows as $r) {
            $total = (int) $r->total;
            $negShare = $total ? (int) round($r->negative / $total * 100) : 0;
            $avgSev = (int) round((float) $r->avg_severity);
            $risk = $this->risk($negShare, $avgSev);
            $t = $top->get($r->region);

            $result[] = [
                'region' => $r->region,
                'lat' => $coords[$r->region][0] ?? null,
                'lng' => $coords[$r->region][1] ?? null,
                'total' => $total,
                'negative' => (int) $r->negative,
                'neg_share' => $negShare,
                'avg_severity' => $avgSev,
                'high' => (int) $r->high,
                'risk' => $risk,
                'level' => $this->level($risk),
                'top_category' => $t->name ?? null,
                'top_count' => (int) ($t->c ?? 0),
            ];
        }

        usort($result, fn($a, $b) => [$b['risk'], $b['total']] <=> [$a['risk'], $a['total']]);

        return $result;
    }

    /** Қауіп индексі 0–100: теріс мәтін үлесі мен орташа ауырлықтың салмақты қосындысы. */
    public function risk(int $negShare, int $avgSeverity): int
    {
        $w = config('socialmonitor.risk_weights');

        return (int) round(min(100, max(0, $negShare * $w['negative'] + $avgSeverity * $w['severity'])));
    }

    public function level(int $risk): string
    {
        $l = config('socialmonitor.risk_levels');

        return $risk >= $l['high'] ? 'high' : ($risk >= $l['medium'] ? 'medium' : 'low');
    }
}

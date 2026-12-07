<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Өңірлер картасы</h2>
    </x-slot>

    @php
        $levelText = ['high' => 'Жоғары', 'medium' => 'Орташа', 'low' => 'Төмен'];
        $levelClass = ['high' => 'bg-red-100 text-red-800', 'medium' => 'bg-amber-100 text-amber-800', 'low' => 'bg-green-100 text-green-800'];
    @endphp

    <div class="py-8"><div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
        <form method="GET" class="bg-white p-4 shadow sm:rounded-lg flex flex-wrap gap-3 items-end text-sm">
            <label>Бастап <input type="date" name="from" value="{{ $from }}" class="rounded border-gray-300 text-sm"></label>
            <label>Дейін <input type="date" name="to" value="{{ $to }}" class="rounded border-gray-300 text-sm"></label>
            <label>Санат
                <select name="category_id" class="rounded border-gray-300 text-sm">
                    <option value="">Барлық санаттар</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected($categoryId == $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="px-4 py-2 bg-gray-800 text-white rounded">Көрсету</button>
            @if ($errors->any())
                <span class="text-red-600">{{ $errors->first() }}</span>
            @endif
        </form>

        <div class="grid grid-cols-3 gap-4">
            <div class="bg-white shadow sm:rounded-lg p-4"><div class="text-xs text-gray-500">Кезеңдегі мәтіндер</div><div class="text-3xl font-bold">{{ $totals['texts'] }}</div></div>
            <div class="bg-white shadow sm:rounded-lg p-4"><div class="text-xs text-gray-500">Өңірлер саны</div><div class="text-3xl font-bold">{{ $totals['regions'] }}</div></div>
            <div class="bg-white shadow sm:rounded-lg p-4"><div class="text-xs text-gray-500">Қауіп деңгейі жоғары өңірлер</div><div class="text-3xl font-bold text-red-600">{{ $totals['high'] }}</div></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white shadow sm:rounded-lg p-4">
                <div id="map" class="w-full rounded" style="height: 520px"></div>
                <div class="flex flex-wrap gap-4 mt-3 text-xs text-gray-600">
                    <span><span class="inline-block w-3 h-3 rounded-full align-middle" style="background:#dc2626"></span> Қауіп индексі ≥ {{ config('socialmonitor.risk_levels.high') }}</span>
                    <span><span class="inline-block w-3 h-3 rounded-full align-middle" style="background:#f59e0b"></span> {{ config('socialmonitor.risk_levels.medium') }}–{{ config('socialmonitor.risk_levels.high') - 1 }}</span>
                    <span><span class="inline-block w-3 h-3 rounded-full align-middle" style="background:#16a34a"></span> &lt; {{ config('socialmonitor.risk_levels.medium') }}</span>
                    <span>Шеңбер өлшемі — мәтін саны</span>
                </div>
            </div>

            <div class="bg-white shadow sm:rounded-lg p-4 text-sm overflow-x-auto">
                <h3 class="font-semibold mb-2">Өңірлер рейтингі</h3>
                <table class="min-w-full">
                    <thead class="bg-gray-100 text-left">
                        <tr><th class="p-2">Өңір</th><th class="p-2">Мәтін</th><th class="p-2">Теріс, %</th><th class="p-2">Индекс</th></tr>
                    </thead>
                    <tbody>
                    @forelse ($regions as $r)
                        <tr class="border-t cursor-pointer hover:bg-gray-50" data-region="{{ $r['region'] }}">
                            <td class="p-2">
                                <div class="font-medium">{{ $r['region'] }}</div>
                                <div class="text-xs text-gray-500">{{ $r['top_category'] ?? '—' }}</div>
                            </td>
                            <td class="p-2">{{ $r['total'] }}</td>
                            <td class="p-2 text-red-600">{{ $r['neg_share'] }}</td>
                            <td class="p-2"><span class="px-2 py-0.5 rounded text-xs {{ $levelClass[$r['level']] }}">{{ $r['risk'] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-4 text-center text-gray-500">Деректер жоқ</td></tr>
                    @endforelse
                    </tbody>
                </table>
                <p class="mt-3 text-xs text-gray-500">
                    Қауіп индексі = теріс мәтін үлесі × {{ config('socialmonitor.risk_weights.negative') }}
                    + орташа ауырлық балы × {{ config('socialmonitor.risk_weights.severity') }}.
                </p>
            </div>
        </div>
    </div></div>

    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
            integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
        const regions = @json($regions);
        const postsUrl = @json(route('posts.index'));
        const filter = @json(['from' => $from, 'to' => $to, 'category_id' => $categoryId]);
        const levelText = @json($levelText);
        const colors = { high: '#dc2626', medium: '#f59e0b', low: '#16a34a' };

        const map = L.map('map', { scrollWheelZoom: false }).setView([48.0, 67.0], 5);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 10, attribution: '&copy; OpenStreetMap',
        }).addTo(map);

        const esc = s => String(s ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
        const maxTotal = Math.max(1, ...regions.map(r => r.total));
        const markers = {};

        regions.filter(r => r.lat !== null).forEach(r => {
            const params = new URLSearchParams({ region: r.region, from: filter.from, to: filter.to });
            if (filter.category_id) params.set('category_id', filter.category_id);

            const m = L.circleMarker([r.lat, r.lng], {
                radius: 10 + 25 * Math.sqrt(r.total / maxTotal),
                color: colors[r.level], fillColor: colors[r.level], fillOpacity: 0.45, weight: 2,
            }).addTo(map).bindPopup(`
                <div style="min-width:190px">
                    <div style="font-weight:600;font-size:14px">${esc(r.region)}</div>
                    <div>Қауіп индексі: <b>${r.risk}</b> (${levelText[r.level]})</div>
                    <div>Мәтін саны: ${r.total}, теріс: ${r.negative} (${r.neg_share}%)</div>
                    <div>Орташа ауырлық: ${r.avg_severity}, жоғары: ${r.high}</div>
                    <div>Негізгі мәселе: ${esc(r.top_category ?? '—')} (${r.top_count})</div>
                    <a href="${postsUrl}?${params}" style="color:#4f46e5">Мәтіндерді ашу →</a>
                </div>`);
            m.bindTooltip(`${esc(r.region)}: ${r.risk}`, { direction: 'top' });
            markers[r.region] = m;
        });

        const points = Object.values(markers).map(m => m.getLatLng());
        if (points.length > 1) map.fitBounds(L.latLngBounds(points), { padding: [40, 40] });

        document.querySelectorAll('tr[data-region]').forEach(tr => tr.addEventListener('click', () => {
            const m = markers[tr.dataset.region];
            if (m) { map.setView(m.getLatLng(), 6); m.openPopup(); }
        }));
    </script>
</x-app-layout>

@extends('layouts.app')

@section('title', 'Thống kê Monte Carlo - LOL Simulator 2026')

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold text-white">Thống kê Monte Carlo</h1>
        <p class="text-sm text-slate-400">
            @if($selectedRun)
                Đợt chạy <strong>#{{ $selectedRun->id }}</strong> ({{ $selectedRun->label ?? 'Monte Carlo' }}) ·
                <strong>{{ $finishedCount }}</strong> / {{ $selectedRun->num_simulations }} mùa giải
                · Base seed: <code class="text-cyan-300">{{ $selectedRun->base_seed }}</code>
            @else
                Tổng hợp từ <strong>{{ $finishedCount }}</strong> mùa giải đơn lẻ đã hoàn thành.
            @endif
        </p>
    </div>

    <form action="{{ route('statistics.monte-carlo') }}" method="POST" class="flex flex-wrap items-center gap-2.5 rounded-xl border border-slate-800 bg-slate-900/70 p-3">
        @csrf
        <input type="text" name="label" placeholder="Tên đợt chạy (tùy chọn)" maxlength="80"
               class="w-44 rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-sm text-white placeholder-slate-500">
        <label class="text-xs text-slate-400">Số mùa:</label>
        <input type="number" name="runs" value="100" min="1" max="10000"
               class="w-24 rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-sm text-white">
        <input type="number" name="base_seed" placeholder="Base seed (tùy chọn)"
               class="w-40 rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-sm text-white placeholder-slate-500">
        <button type="submit" class="cursor-pointer rounded-lg bg-cyan-500 px-4 py-1.5 text-sm font-semibold text-slate-950 hover:bg-cyan-400">
            Chạy Monte Carlo
        </button>
    </form>
</div>

{{-- Thanh chọn đợt chạy riêng --}}
@if($runs->isNotEmpty())
    <div class="mb-6 flex flex-wrap items-center gap-2 rounded-xl border border-slate-800 bg-slate-900/50 p-3 text-xs">
        <span class="font-semibold text-slate-400">Đợt chạy:</span>
        @foreach($runs as $r)
            <a href="{{ route('statistics.index', ['run_id' => $r->id]) }}"
               class="rounded-lg border px-2.5 py-1 transition {{ $selectedRun && $selectedRun->id === $r->id ? 'border-cyan-500/60 bg-cyan-500/15 text-cyan-300 font-semibold' : 'border-slate-700 bg-slate-950 text-slate-300 hover:border-slate-600' }}">
                #{{ $r->id }} · {{ $r->num_simulations }} mùa
                @if($r->status === 'running' || $r->status === 'pending')
                    ({{ $r->progressPercent() }}%)
                @elseif($r->status === 'failed')
                    (Lỗi)
                @endif
            </a>
        @endforeach
        <a href="{{ route('statistics.index', ['run_id' => 'all']) }}"
           class="rounded-lg border px-2.5 py-1 transition {{ !$selectedRun ? 'border-sky-500/60 bg-sky-500/15 text-sky-300 font-semibold' : 'border-slate-700 bg-slate-950 text-slate-400 hover:border-slate-600' }}">
            Các mùa đơn lẻ
        </a>
    </div>
@endif

{{-- Tiến độ chạy realtime khi đợt chạy đang pending / running --}}
@if($selectedRun && in_array($selectedRun->status, ['pending', 'running'], true))
    <div id="mc-progress-box" data-status-url="{{ route('statistics.monte-carlo.status', $selectedRun->id) }}"
         class="mb-6 rounded-2xl border border-cyan-500/40 bg-cyan-500/10 p-4">
        <div class="mb-2 flex items-center justify-between text-sm">
            <span class="font-semibold text-cyan-300">
                Đang chạy Monte Carlo #{{ $selectedRun->id }} (<span id="mc-status-text">{{ $selectedRun->status }}</span>)...
            </span>
            <span class="font-mono text-cyan-200">
                <span id="mc-progress-count">{{ $selectedRun->progress }}</span> / {{ $selectedRun->num_simulations }}
                (<span id="mc-progress-pct">{{ $selectedRun->progressPercent() }}</span>%)
            </span>
        </div>
        <div class="h-3 w-full overflow-hidden rounded-full bg-slate-800">
            <div id="mc-progress-bar" class="h-full rounded-full bg-cyan-400 transition-all duration-300"
                 style="width: {{ $selectedRun->progressPercent() }}%"></div>
        </div>
    </div>
    <script>
        (function () {
            const box = document.getElementById('mc-progress-box');
            if (!box) return;
            const url = box.dataset.statusUrl;
            const timer = setInterval(async () => {
                try {
                    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) return;
                    const data = await res.json();
                    document.getElementById('mc-status-text').textContent = data.status;
                    document.getElementById('mc-progress-count').textContent = data.progress;
                    document.getElementById('mc-progress-pct').textContent = data.percent;
                    document.getElementById('mc-progress-bar').style.width = data.percent + '%';
                    if (data.status === 'finished' || data.status === 'failed') {
                        clearInterval(timer);
                        window.location.reload();
                    }
                } catch (e) {}
            }, 1000);
        })();
    </script>
@endif

{{-- Xác suất vô địch từng giải quốc tế --}}
<div class="mb-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
    @foreach([
        'Worlds 2026' => $worldsChamps,
        'MSI 2026' => $msiChamps,
        'First Stand 2026' => $fsChamps,
        'EWC 2026' => $ewcChamps,
        'DCGI 2026' => $dcgiChamps,
        'LI 2026' => $liChamps
    ] as $title => $rows)
        <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5">
            <h2 class="mb-4 text-lg font-bold text-cyan-300">Xác suất vô địch {{ $title }}</h2>
            @if($rows->isEmpty())
                <p class="text-sm text-slate-500">Chưa có dữ liệu.</p>
            @else
                <div class="space-y-3">
                    @foreach($rows as $row)
                        <div>
                            <div class="mb-1 flex items-center justify-between text-xs">
                                <x-team-badge :team="$row" size="sm" code-class="font-semibold text-white">
                                    <span class="text-slate-400">({{ $row->region_code }} · {{ $row->rating }})</span>
                                </x-team-badge>
                                <span class="font-mono font-bold text-emerald-300">{{ $row->rate }}% ({{ $row->titles }})</span>
                            </div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-slate-800">
                                <div class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-sky-400" style="width: {{ min(100, $row->rate) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
</div>

{{-- Đội vô địch nhiều nhất & Đội hay vào chung kết nhưng thua --}}
<div class="mb-6 grid gap-6 lg:grid-cols-2">
    <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5">
        <h2 class="mb-4 text-lg font-bold text-emerald-300">Đội vô địch quốc tế nhiều nhất</h2>
        @if($topChampions->isEmpty())
            <p class="text-sm text-slate-500">Chưa có dữ liệu.</p>
        @else
            @php $maxTitles = max(1, (int) $topChampions->max('titles')); @endphp
            <div class="space-y-3">
                @foreach($topChampions as $row)
                    <div>
                        <div class="mb-1 flex items-center justify-between text-xs">
                            <x-team-badge :team="$row" size="sm" code-class="font-semibold text-white">
                                <span class="text-slate-400">({{ $row->region_code }} · {{ $row->rating }})</span>
                            </x-team-badge>
                            <span class="font-mono font-bold text-emerald-300">{{ $row->titles }} danh hiệu</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-slate-800">
                            <div class="h-full rounded-full bg-emerald-400" style="width: {{ round(($row->titles / $maxTitles) * 100, 1) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5">
        <h2 class="mb-4 text-lg font-bold text-rose-300">Đội hay vào chung kết nhưng thua (Á quân)</h2>
        @if($mostFinalsLost->isEmpty())
            <p class="text-sm text-slate-500">Chưa có dữ liệu.</p>
        @else
            @php $maxLost = max(1, (int) $mostFinalsLost->max('finals_lost')); @endphp
            <div class="space-y-3">
                @foreach($mostFinalsLost as $row)
                    <div>
                        <div class="mb-1 flex items-center justify-between text-xs">
                            <x-team-badge :team="$row" size="sm" code-class="font-semibold text-white">
                                <span class="text-slate-400">({{ $row->region_code }} · {{ $row->rating }})</span>
                            </x-team-badge>
                            <span class="font-mono font-bold text-rose-300">{{ $row->finals_lost }} lần á quân</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-slate-800">
                            <div class="h-full rounded-full bg-rose-400" style="width: {{ round(($row->finals_lost / $maxLost) * 100, 1) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

{{-- So sánh sức mạnh theo khu vực --}}
<div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5">
    <h2 class="mb-4 text-lg font-bold text-sky-300">So sánh sức mạnh theo khu vực</h2>
    <div class="grid gap-6 lg:grid-cols-2">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-slate-800 text-xs uppercase text-slate-400">
                    <tr>
                        <th class="py-2 pr-4">Khu vực</th>
                        <th class="py-2 pr-4 text-right">Số đội</th>
                        <th class="py-2 pr-4 text-right">Rating KV</th>
                        <th class="py-2 pr-4 text-right">TB đội</th>
                        <th class="py-2 pr-4 text-right">Cao nhất</th>
                        <th class="py-2 text-right">Danh hiệu QT</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                    @foreach($regionStrength as $reg)
                        <tr class="hover:bg-slate-800/40">
                            <td class="py-2.5 pr-4 font-bold text-white">{{ $reg->code }}</td>
                            <td class="py-2.5 pr-4 text-right font-mono text-xs text-slate-400">{{ $reg->team_count }}</td>
                            <td class="py-2.5 pr-4 text-right font-mono font-bold text-cyan-300">{{ $reg->rating }}</td>
                            <td class="py-2.5 pr-4 text-right font-mono text-xs text-slate-300">{{ $reg->avg_rating }}</td>
                            <td class="py-2.5 pr-4 text-right font-mono text-xs text-sky-300">{{ $reg->max_rating }}</td>
                            <td class="py-2.5 text-right font-mono font-bold text-emerald-300">{{ $reg->titles }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="space-y-3">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Biểu đồ Rating khu vực &amp; Trung bình đội</div>
            @php $maxRegRating = max(1, (int) $regionStrength->max('rating')); @endphp
            @foreach($regionStrength as $reg)
                <div>
                    <div class="mb-1 flex items-center justify-between text-xs">
                        <span class="font-bold text-white">{{ $reg->code }}</span>
                        <span class="font-mono text-slate-300">KV: <strong class="text-cyan-300">{{ $reg->rating }}</strong> · TB: {{ $reg->avg_rating }}</span>
                    </div>
                    <div class="space-y-1">
                        <div class="h-2 w-full overflow-hidden rounded-full bg-slate-800">
                            <div class="h-full rounded-full bg-cyan-400" style="width: {{ round(($reg->rating / $maxRegRating) * 100, 1) }}%"></div>
                        </div>
                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-800">
                            <div class="h-full rounded-full bg-sky-400" style="width: {{ round(($reg->avg_rating / $maxRegRating) * 100, 1) }}%"></div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection

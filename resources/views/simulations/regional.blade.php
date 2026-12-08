@extends('layouts.app')

@section('title', "Giải khu vực - Mô phỏng #{$simulation->id}")

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold text-white">Giải khu vực — Mô phỏng #{{ $simulation->id }}</h1>
        <p class="text-sm text-slate-400">Seed: {{ $simulation->seed }}</p>
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach(['SPLIT1' => 'Split 1', 'SPLIT2' => 'Split 2', 'SPLIT3' => 'Split 3'] as $sCode => $sLabel)
            <a href="{{ route('simulations.regional', ['simulation' => $simulation->id, 'split' => $sCode, 'region' => $selectedRegion->code]) }}"
               class="rounded-lg px-3.5 py-1.5 text-sm font-semibold transition {{ $split === $sCode ? 'bg-cyan-500 text-slate-950' : 'border border-slate-700 bg-slate-900 text-slate-300 hover:bg-slate-800' }}">
                {{ $sLabel }}
            </a>
        @endforeach
    </div>
</div>

{{-- Tabs khu vực --}}
<div class="mb-6 flex flex-wrap gap-2 border-b border-slate-800 pb-4">
    @foreach($regions as $reg)
        <a href="{{ route('simulations.regional', ['simulation' => $simulation->id, 'split' => $split, 'region' => $reg->code]) }}"
           class="rounded-xl px-4 py-2 text-sm font-semibold transition {{ $selectedRegion->id === $reg->id ? 'bg-sky-500/20 text-sky-300 ring-1 ring-sky-500/50' : 'bg-slate-900 text-slate-400 hover:bg-slate-800 hover:text-white' }}">
            {{ $reg->code }}
            <span class="ml-1 text-xs opacity-70">({{ $reg->rating }})</span>
        </a>
    @endforeach
</div>

@if($stages->isEmpty())
    <div class="rounded-2xl border border-dashed border-slate-800 p-10 text-center text-slate-400">
        Giai đoạn <strong>{{ $split }}</strong> chưa được chạy cho mô phỏng này.
    </div>
@else
    <div class="space-y-6">
        @foreach($stages as $stage)
            <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-lg font-bold text-cyan-300">{{ $stage->name }}</h2>
                    <span class="rounded-md bg-slate-800 px-2.5 py-1 text-xs font-medium text-slate-300">{{ $stage->format }}</span>
                </div>

                @if($stage->standings->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-slate-800 text-xs uppercase text-slate-400">
                                <tr>
                                    <th class="py-2 pr-4">#</th>
                                    <th class="py-2 pr-4">Đội</th>
                                    <th class="py-2 pr-4 text-right">Rating</th>
                                    <th class="py-2 pr-4 text-right">Thắng - Thua</th>
                                    <th class="py-2 pr-4 text-right">Ván (W-L)</th>
                                    <th class="py-2 text-right">Hiệu số</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/60">
                                @foreach($stage->standings as $st)
                                    @php $diff = $st->game_wins - $st->game_losses; @endphp
                                    <tr class="hover:bg-slate-800/40">
                                        <td class="py-2 pr-4 font-semibold text-slate-300">{{ $st->rank_position }}</td>
                                        <td class="py-2 pr-4">
                                            <x-team-badge :team="$st->team" size="md" :show-name="true" code-class="font-semibold text-white" name-class="ml-0.5 text-xs text-slate-400" />
                                        </td>
                                        <td class="py-2 pr-4 text-right font-mono text-xs text-slate-400">{{ $st->team->rating }}</td>
                                        <td class="py-2 pr-4 text-right font-semibold text-slate-200">{{ $st->wins }} - {{ $st->losses }}</td>
                                        <td class="py-2 pr-4 text-right font-mono text-xs text-slate-300">{{ $st->game_wins }} - {{ $st->game_losses }}</td>
                                        <td class="py-2 text-right font-mono text-xs font-semibold {{ $diff > 0 ? 'text-emerald-400' : ($diff < 0 ? 'text-rose-400' : 'text-slate-400') }}">
                                            {{ $diff > 0 ? '+' . $diff : $diff }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if($stage->format !== 'ROUND_ROBIN' && $stage->matches->isNotEmpty())
                    @include('partials.svg_bracket', ['stage' => $stage])

                    <details class="mt-4">
                        <summary class="cursor-pointer text-xs font-medium text-slate-400 hover:text-slate-200">
                            Xem dạng danh sách trận đấu ({{ $stage->matches->count() }} trận)
                        </summary>
                        @php $byRound = $stage->matches->groupBy('round_name'); @endphp
                        <div class="mt-3 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                            @foreach($byRound as $roundName => $roundMatches)
                                <div class="space-y-2">
                                    <h3 class="text-xs font-semibold uppercase tracking-wider text-sky-300">{{ $roundName }}</h3>
                                    @foreach($roundMatches as $match)
                                        @include('partials.match_card', ['match' => $match])
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
            </div>
        @endforeach

        @if($qualifications->isNotEmpty())
            <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/5 p-5">
                <h2 class="mb-3 text-base font-bold text-emerald-300">Suất đi tiếp từ {{ $selectedRegion->code }} ({{ $split }})</h2>
                <div class="flex flex-wrap gap-2.5">
                    @foreach($qualifications as $q)
                        <div class="rounded-xl border border-emerald-500/30 bg-slate-900 px-3.5 py-2 text-xs">
                            <x-team-badge :team="$q->team" size="xs" code-class="font-bold text-white" />
                            <span class="mx-1 text-slate-500">→</span>
                            <span class="font-semibold text-emerald-300">{{ $q->to_tournament }}</span>
                            <span class="ml-1 rounded bg-slate-800 px-1.5 py-0.5 text-[10px] text-cyan-300">{{ $q->slot_label }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if($championshipPoints->isNotEmpty())
            <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5">
                <h2 class="mb-3 text-base font-bold text-cyan-300">Championship Points — {{ $selectedRegion->code }}</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-slate-800 text-xs uppercase text-slate-400">
                            <tr>
                                <th class="py-2 pr-4">#</th>
                                <th class="py-2 pr-4">Đội</th>
                                <th class="py-2 pr-4 text-right">Split 1</th>
                                <th class="py-2 pr-4 text-right">Split 2</th>
                                <th class="py-2 pr-4 text-right">Split 3</th>
                                <th class="py-2 text-right">Tổng điểm</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/60">
                            @foreach($championshipPoints as $idx => $cp)
                                <tr>
                                    <td class="py-2 pr-4 text-slate-400">{{ $idx + 1 }}</td>
                                    <td class="py-2 pr-4">
                                        <x-team-badge :team="$cp['team']" size="md" :show-name="true" code-class="font-semibold text-white" />
                                    </td>
                                    <td class="py-2 pr-4 text-right font-mono text-xs text-slate-300">{{ $cp['SPLIT1'] }}</td>
                                    <td class="py-2 pr-4 text-right font-mono text-xs text-slate-300">{{ $cp['SPLIT2'] }}</td>
                                    <td class="py-2 pr-4 text-right font-mono text-xs text-slate-300">{{ $cp['SPLIT3'] }}</td>
                                    <td class="py-2 text-right font-mono font-bold text-cyan-300">{{ $cp['total'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endif
@endsection

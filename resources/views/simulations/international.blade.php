@extends('layouts.app')

@section('title', "Giải quốc tế - Mô phỏng #{$simulation->id}")

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold text-white">Giải quốc tế — Mô phỏng #{{ $simulation->id }}</h1>
        <p class="text-sm text-slate-400">Seed: {{ $simulation->seed }}</p>
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach(['LI' => 'Lock-in 2026', 'FIRST_STAND' => 'First Stand 2026', 'MSI' => 'MSI 2026', 'EWC' => 'EWC 2026', 'WORLDS' => 'Worlds 2026', 'DCGI' => 'DCGI 2026'] as $tCode => $tLabel)
            <a href="{{ route('simulations.international', ['simulation' => $simulation->id, 'tournament' => $tCode]) }}"
               class="rounded-lg px-4 py-2 text-sm font-semibold transition {{ $tournament === $tCode ? 'bg-cyan-500 text-slate-950' : 'border border-slate-700 bg-slate-900 text-slate-300 hover:bg-slate-800' }}">
                {{ $tLabel }}
            </a>
        @endforeach
    </div>
</div>

@if($stages->isEmpty())
    <div class="rounded-2xl border border-dashed border-slate-800 p-10 text-center text-slate-400">
        Giải đấu <strong>{{ $tournament }}</strong> chưa được chạy cho mô phỏng này.
    </div>
@else
    @if($qualifications->isNotEmpty())
        <div class="mb-6 rounded-2xl border border-slate-800 bg-slate-900/70 p-5">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wider text-slate-400">Danh sách đại diện tham dự</h2>
            <div class="flex flex-wrap gap-2">
                @foreach($qualifications as $q)
                    <div class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs">
                        <span class="font-bold text-cyan-300">{{ $q->slot_label }}</span>
                        <x-team-badge :team="$q->team" size="xs" code-class="font-semibold text-white" class="ml-1.5" />
                        <span class="ml-1 text-slate-400">({{ $q->team->rating }})</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="space-y-6">
        @foreach($stages as $stage)
            <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-lg font-bold text-cyan-300">{{ $stage->name }}</h2>
                    <span class="rounded-md bg-slate-800 px-2.5 py-1 text-xs font-medium text-slate-300">{{ $stage->format }}</span>
                </div>

                @if($stage->stageTeams->isNotEmpty() && $stage->stageTeams->first()->group_name)
                    @php $groups = $stage->stageTeams->groupBy('group_name'); @endphp
                    <div class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach($groups as $gName => $gTeams)
                            <div class="rounded-xl border border-slate-800 bg-slate-950/60 p-3">
                                <div class="mb-2 text-xs font-semibold uppercase tracking-wider text-sky-300">{{ $gName }}</div>
                                <div class="space-y-1 text-xs">
                                    @foreach($gTeams as $st)
                                        <div class="flex items-center justify-between">
                                            <x-team-badge :team="$st->team" size="sm" code-class="font-semibold text-white">
                                                <span class="text-slate-500">({{ $st->team->region->code }})</span>
                                            </x-team-badge>
                                            <span class="text-slate-400">{{ $st->source }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if($stage->standings->isNotEmpty())
                    <div class="mb-5 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-slate-800 text-xs uppercase text-slate-400">
                                <tr>
                                    <th class="py-2 pr-4">#</th>
                                    <th class="py-2 pr-4">Đội</th>
                                    <th class="py-2 pr-4">Khu vực</th>
                                    <th class="py-2 pr-4 text-right">Thành tích</th>
                                    <th class="py-2 text-right">Ván (W-L)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/60">
                                @foreach($stage->standings as $st)
                                    <tr class="{{ $st->wins >= ($stage->format === 'DCGI_SWISS' ? 2 : 3) ? 'bg-emerald-500/5' : ($st->losses >= ($stage->format === 'DCGI_SWISS' ? 2 : 3) ? 'opacity-60' : '') }}">
                                        <td class="py-2 pr-4 font-semibold text-slate-300">{{ $st->rank_position }}</td>
                                        <td class="py-2 pr-4">
                                            <x-team-badge :team="$st->team" size="md" :show-name="true" code-class="font-semibold text-white" />
                                        </td>
                                        <td class="py-2 pr-4 text-xs text-slate-400">{{ $st->team->region->code }}</td>
                                        <td class="py-2 pr-4 text-right font-semibold {{ $st->wins >= ($stage->format === 'DCGI_SWISS' ? 2 : 3) ? 'text-emerald-300' : 'text-slate-200' }}">{{ $st->wins }} - {{ $st->losses }}</td>
                                        <td class="py-2 text-right font-mono text-xs text-slate-400">{{ $st->game_wins }} - {{ $st->game_losses }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if($stage->matches->isNotEmpty())
                    @if(!in_array($stage->format, ['SWISS', 'DCGI_SWISS'], true))
                        <div class="mb-4">
                            @include('partials.svg_bracket', ['stage' => $stage])
                        </div>
                    @endif

                    @if(in_array($stage->format, ['SWISS', 'DCGI_SWISS'], true))
                        @php $byRound = $stage->matches->groupBy('round_name'); @endphp
                        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                            @foreach($byRound as $roundName => $roundMatches)
                                <div class="space-y-2">
                                    <h3 class="text-xs font-semibold uppercase tracking-wider text-sky-300">{{ $roundName }}</h3>
                                    @foreach($roundMatches as $match)
                                        @include('partials.match_card', ['match' => $match])
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    @else
                        <details class="mt-2">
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
                @endif
            </div>
        @endforeach
    </div>
@endif
@endsection

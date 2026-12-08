@extends('layouts.app')

@section('title', 'So sánh hai đội - LOL Simulator 2026')

@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-bold text-white">So sánh hai đội (Head-to-Head Elo)</h1>
    <p class="text-sm text-slate-400">Tính xác suất thắng trực tiếp theo công thức Elo cho Bo1, Bo3, Bo5 và từng tỷ số.</p>
</div>

<form action="{{ route('teams.compare') }}" method="GET"
      class="mb-6 grid gap-4 rounded-2xl border border-slate-800 bg-slate-900/70 p-5 md:grid-cols-[1fr_auto_1fr_auto] md:items-end">
    <div>
        <label for="team_a" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-sky-300">Đội A</label>
        <select id="team_a" name="team_a" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
            @foreach($regions as $region)
                <optgroup label="{{ $region->name }}">
                    @foreach($region->teams as $t)
                        <option value="{{ $t->id }}" @selected($teamA && $teamA->id === $t->id)>
                            {{ $t->code }} — {{ $t->name }} ({{ $t->rating }})
                        </option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </div>

    <div class="text-center text-sm font-black text-cyan-400 pb-2">VS</div>

    <div>
        <label for="team_b" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-rose-300">Đội B</label>
        <select id="team_b" name="team_b" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
            @foreach($regions as $region)
                <optgroup label="{{ $region->name }}">
                    @foreach($region->teams as $t)
                        <option value="{{ $t->id }}" @selected($teamB && $teamB->id === $t->id)>
                            {{ $t->code }} — {{ $t->name }} ({{ $t->rating }})
                        </option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </div>

    <button type="submit" class="cursor-pointer rounded-xl bg-cyan-500 px-5 py-2 text-sm font-semibold text-slate-950 hover:bg-cyan-400">
        So sánh
    </button>
</form>

@if($teamA && $teamB && $probs)
    {{-- Header matchup --}}
    <div class="mb-6 grid gap-4 rounded-2xl border border-slate-800 bg-slate-900/70 p-5 md:grid-cols-3 md:items-center">
        <div class="flex items-center gap-3">
            <x-team-badge :team="$teamA" size="lg" :show-name="true" code-class="text-xl font-black text-sky-300" name-class="text-xs text-slate-400" />
            <span class="ml-auto rounded-lg bg-slate-800 px-2.5 py-1 font-mono text-sm font-bold text-cyan-300">{{ $teamA->rating }}</span>
        </div>

        <div class="text-center">
            @php
                $diff = $teamA->rating - $teamB->rating;
                $pA = round($probs['game_a'] * 100, 2);
                $pB = round($probs['game_b'] * 100, 2);
            @endphp
            <div class="text-xs uppercase tracking-wider text-slate-400">Chênh lệch Elo: {{ $diff > 0 ? '+' . $diff : $diff }}</div>
            <div class="mt-2 flex h-3 w-full overflow-hidden rounded-full bg-slate-800">
                <div class="bg-sky-500" style="width: {{ $pA }}%"></div>
                <div class="bg-rose-500" style="width: {{ $pB }}%"></div>
            </div>
            <div class="mt-1 flex justify-between font-mono text-xs font-semibold">
                <span class="text-sky-300">{{ $teamA->code }} {{ $pA }}% / ván</span>
                <span class="text-rose-300">{{ $pB }}% {{ $teamB->code }} / ván</span>
            </div>
        </div>

        <div class="flex items-center gap-3 md:flex-row-reverse">
            <x-team-badge :team="$teamB" size="lg" :show-name="true" class="md:flex-row-reverse" code-class="text-xl font-black text-rose-300" name-class="text-xs text-slate-400" />
            <span class="mr-auto rounded-lg bg-slate-800 px-2.5 py-1 font-mono text-sm font-bold text-cyan-300">{{ $teamB->rating }}</span>
        </div>
    </div>

    {{-- Bo1, Bo3, Bo5 cards --}}
    <div class="grid gap-6 lg:grid-cols-3">
        @foreach([
            'bo1' => 'Best of 1 (Bo1)',
            'bo3' => 'Best of 3 (Bo3)',
            'bo5' => 'Best of 5 (Bo5)',
        ] as $key => $title)
            @php
                $series = $probs[$key];
                $winA = round($series['a'] * 100, 2);
                $winB = round($series['b'] * 100, 2);
            @endphp
            <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5">
                <h2 class="mb-3 text-lg font-bold text-cyan-300">{{ $title }}</h2>

                <div class="mb-4 rounded-xl bg-slate-950/70 p-3">
                    <div class="mb-1.5 flex justify-between text-xs font-bold">
                        <span class="text-sky-300">{{ $teamA->code }}: {{ $winA }}%</span>
                        <span class="text-rose-300">{{ $teamB->code }}: {{ $winB }}%</span>
                    </div>
                    <div class="flex h-2.5 w-full overflow-hidden rounded-full bg-slate-800">
                        <div class="bg-sky-500" style="width: {{ $winA }}%"></div>
                        <div class="bg-rose-500" style="width: {{ $winB }}%"></div>
                    </div>
                </div>

                <div class="space-y-2.5">
                    @foreach($series['scores'] as $scoreLabel => $prob)
                        @php
                            $pct = round($prob * 100, 2);
                            [$sa, $sb] = explode('-', $scoreLabel);
                            $isAWinner = (int) $sa > (int) $sb;
                        @endphp
                        <div>
                            <div class="mb-1 flex items-center justify-between text-xs">
                                <span class="font-mono font-semibold {{ $isAWinner ? 'text-sky-300' : 'text-rose-300' }}">
                                    {{ $teamA->code }} {{ $scoreLabel }} {{ $teamB->code }}
                                </span>
                                <span class="font-mono font-bold text-slate-200">{{ $pct }}%</span>
                            </div>
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-800">
                                <div class="h-full rounded-full {{ $isAWinner ? 'bg-sky-400' : 'bg-rose-400' }}" style="width: {{ min(100, $pct) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection

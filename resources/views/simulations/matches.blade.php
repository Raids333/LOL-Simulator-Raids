@extends('layouts.app')

@section('title', "Lịch sử trận đấu - Mô phỏng #{$simulation->id}")

@section('content')
<div class="mb-5 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold text-white">Lịch sử trận đấu — Mô phỏng #{{ $simulation->id }}</h1>
        <p class="text-sm text-slate-400">
            Tổng <strong class="text-slate-200">{{ number_format($matches->total()) }}</strong> trận phù hợp bộ lọc
            · Seed: <code class="text-cyan-300">{{ $simulation->seed }}</code>
        </p>
    </div>
    <div class="flex flex-wrap gap-1.5 text-xs">
        @foreach(['' => 'Tất cả', 'LI' => 'Lock-in', 'SPLIT1' => 'Split 1', 'FIRST_STAND' => 'First Stand', 'SPLIT2' => 'Split 2', 'MSI' => 'MSI', 'EWC' => 'EWC', 'SPLIT3' => 'Split 3', 'WORLDS' => 'Worlds', 'DCGI' => 'DCGI'] as $code => $label)
            <a href="{{ route('simulations.matches', array_merge(['simulation' => $simulation->id], array_filter(['tournament' => $code, 'region_id' => $filters['region_id'], 'team_id' => $filters['team_id'], 'best_of' => $filters['best_of'], 'q' => $filters['q']]))) }}"
               class="rounded-lg border px-2.5 py-1 transition {{ (string) $filters['tournament'] === (string) $code ? 'border-cyan-500/60 bg-cyan-500/15 font-semibold text-cyan-300' : 'border-slate-700 bg-slate-900 text-slate-300 hover:border-slate-600' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>
</div>

<form method="GET" action="{{ route('simulations.matches', $simulation->id) }}"
      class="mb-6 grid gap-3 rounded-2xl border border-slate-800 bg-slate-900/70 p-4 sm:grid-cols-2 lg:grid-cols-6">
    <select name="tournament" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200">
        <option value="">-- Tất cả giải --</option>
        @foreach(['LI', 'SPLIT1', 'FIRST_STAND', 'SPLIT2', 'MSI', 'EWC', 'SPLIT3', 'WORLDS', 'DCGI'] as $t)
            <option value="{{ $t }}" @selected($filters['tournament'] === $t)>{{ $t }}</option>
        @endforeach
    </select>

    <select name="region_id" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200">
        <option value="">-- Tất cả khu vực --</option>
        @foreach($regions as $r)
            <option value="{{ $r->id }}" @selected((string)$filters['region_id'] === (string)$r->id)>{{ $r->code }}</option>
        @endforeach
    </select>

    <select name="team_id" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200">
        <option value="">-- Tất cả đội --</option>
        @foreach($teams as $t)
            <option value="{{ $t->id }}" @selected((string)$filters['team_id'] === (string)$t->id)>{{ $t->code }} ({{ $t->region->code }})</option>
        @endforeach
    </select>

    <select name="best_of" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200">
        <option value="">-- Thể thức --</option>
        @foreach([1 => 'Bo1', 3 => 'Bo3', 5 => 'Bo5'] as $bo => $label)
            <option value="{{ $bo }}" @selected((string)($filters['best_of'] ?? '') === (string)$bo)>{{ $label }}</option>
        @endforeach
    </select>

    <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Tìm vòng / bracket slot..."
           class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500">

    <div class="flex gap-2">
        <button type="submit" class="flex-1 cursor-pointer rounded-lg bg-cyan-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-cyan-400">
            Lọc
        </button>
        <a href="{{ route('simulations.matches', $simulation->id) }}" class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-300 hover:bg-slate-700">
            Đặt lại
        </a>
    </div>
</form>

<div class="overflow-x-auto rounded-2xl border border-slate-800 bg-slate-900/70">
    <table class="w-full text-left text-sm">
        <thead class="border-b border-slate-800 text-xs uppercase text-slate-400">
            <tr>
                <th class="px-4 py-3">#</th>
                <th class="px-4 py-3">Giải / Giai đoạn</th>
                <th class="px-4 py-3">Vòng</th>
                <th class="px-4 py-3">Đội A</th>
                <th class="px-4 py-3 text-center">Tỷ số</th>
                <th class="px-4 py-3">Đội B</th>
                <th class="px-4 py-3 text-right">Thể thức</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-800/60">
            @forelse($matches as $m)
                <tr class="hover:bg-slate-800/40">
                    <td class="px-4 py-2.5 font-mono text-xs text-slate-500">{{ $m->sequence_no ?? $m->id }}</td>
                    <td class="px-4 py-2.5 text-xs text-slate-300">
                        <span class="mr-1.5 rounded bg-slate-800 px-1.5 py-0.5 font-mono text-[10px] text-cyan-300">{{ $m->stage->tournament }}</span>
                        {{ $m->stage->name }}
                    </td>
                    <td class="px-4 py-2.5 text-xs text-slate-400">
                        {{ $m->round_name }}
                        @if($m->bracket_slot)
                            <span class="ml-1 font-mono text-[10px] text-slate-500">[{{ $m->bracket_slot }}]</span>
                        @endif
                    </td>
                    <td class="px-4 py-2.5 {{ $m->winner_id === $m->team_a_id ? 'font-bold text-emerald-300' : 'text-slate-300' }}">
                        <x-team-badge :team="$m->teamA" size="sm" fallback=""><span class="text-xs font-normal text-slate-500">({{ $m->rating_a ?? $m->teamA?->rating }})</span></x-team-badge>
                    </td>
                    <td class="px-4 py-2.5 text-center font-mono font-bold text-white">
                        <span class="rounded bg-slate-800/80 px-2 py-0.5">{{ $m->score_a }} - {{ $m->score_b }}</span>
                        @if($m->win_prob_a !== null)
                            <div class="mt-0.5 text-[10px] font-normal text-slate-500">{{ round($m->win_prob_a * 100) }}% / {{ round((1 - $m->win_prob_a) * 100) }}%</div>
                        @endif
                    </td>
                    <td class="px-4 py-2.5 {{ $m->winner_id === $m->team_b_id ? 'font-bold text-emerald-300' : 'text-slate-300' }}">
                        <x-team-badge :team="$m->teamB" size="sm" fallback="" :reverse="true"><span class="text-xs font-normal text-slate-500">({{ $m->rating_b ?? $m->teamB?->rating }})</span></x-team-badge>
                    </td>
                    <td class="px-4 py-2.5 text-right text-xs text-slate-400">Bo{{ $m->best_of }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-4 py-8 text-center text-slate-500">Không có trận đấu nào.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">
    {{ $matches->links() }}
</div>
@endsection

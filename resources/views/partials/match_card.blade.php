<div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3 text-xs">
    <div class="mb-1.5 flex items-center justify-between text-[11px] text-slate-500">
        <span>{{ $match->bracket_slot ?? $match->round_name }}</span>
        <span>Bo{{ $match->best_of }}</span>
    </div>
    <div class="space-y-1">
        <div class="flex items-center justify-between rounded px-2 py-1 {{ $match->winner_id === $match->team_a_id ? 'bg-emerald-500/15 font-semibold text-emerald-300' : 'text-slate-300' }}">
            <x-team-badge :team="$match->teamA" size="sm" :show-name="true" name-class="text-[10px] text-slate-500" />
            <span class="font-mono font-bold">{{ $match->score_a }}</span>
        </div>
        <div class="flex items-center justify-between rounded px-2 py-1 {{ $match->winner_id === $match->team_b_id ? 'bg-emerald-500/15 font-semibold text-emerald-300' : 'text-slate-300' }}">
            <x-team-badge :team="$match->teamB" size="sm" :show-name="true" name-class="text-[10px] text-slate-500" />
            <span class="font-mono font-bold">{{ $match->score_b }}</span>
        </div>
    </div>
</div>

@php
    $matches = $stage->matches->sortBy('id')->values();
    $slotMap = [];
    $roundsOrder = [];

    foreach ($matches as $m) {
        $rName = $m->round_name ?: 'Matches';
        if (!isset($roundsOrder[$rName])) {
            $roundsOrder[$rName] = [];
        }
        $roundsOrder[$rName][] = $m;
        if ($m->bracket_slot) {
            $slotMap[$m->bracket_slot] = $m;
        }
    }

    $isLckSplit2 = isset($slotMap['R1'], $slotMap['R2'], $slotMap['R3'], $slotMap['R4'], $slotMap['R5'], $slotMap['GRAND-FINAL']);

    $colWidth = 220;
    $colGap = 44;
    $boxWidth = 200;
    $boxHeight = 56;
    $rowGap = 20;
    $padX = 16;
    $padY = 34;

    $coords = []; // bracket_slot => ['x' => ..., 'y' => ...]
    $matchPayloads = [];
    $customHeaders = [];

    if ($isLckSplit2) {
        $padY = 40;
        $totalCols = 5;
        $numUpperCols = 5;
        $numLowerCols = 1; // keep legend for dashed loser line
        $svgWidth = max(680, $padX * 2 + $totalCols * ($colWidth + $colGap) - $colGap);
        $svgHeight = $padY + 244 + $boxHeight + 28;

        $colX = fn (int $c) => $padX + $c * ($colWidth + $colGap);
        $lckPositions = [
            'R1' => ['col' => 0, 'y' => $padY + 244],
            'R2' => ['col' => 1, 'y' => $padY + 206],
            'R3' => ['col' => 2, 'y' => $padY],
            'R4' => ['col' => 2, 'y' => $padY + 168],
            'R5' => ['col' => 3, 'y' => $padY + 84],
            'GRAND-FINAL' => ['col' => 4, 'y' => $padY + 42],
        ];

        foreach ($lckPositions as $slot => $pos) {
            $m = $slotMap[$slot];
            $coords[$slot] = [
                'x' => $colX($pos['col']),
                'y' => $pos['y'],
                'match' => $m,
                'col' => $pos['col'],
            ];
        }

        $customHeaders = [
            ['x' => $colX(0), 'y' => 20, 'text' => 'ROUND 1', 'fill' => '#38bdf8'],
            ['x' => $colX(1), 'y' => 20, 'text' => 'ROUND 2', 'fill' => '#38bdf8'],
            ['x' => $colX(2), 'y' => 20, 'text' => 'ROUND 3 & 4', 'fill' => '#38bdf8'],
            ['x' => $colX(3), 'y' => 20, 'text' => 'ROUND 5 (LOWER FINAL)', 'fill' => '#fb7185'],
            ['x' => $colX(4), 'y' => 20, 'text' => 'GRAND FINAL', 'fill' => '#fbbf24'],
        ];
    } else {
        // Separate Upper/Main rounds and Lower Bracket rounds for clean 2-tier layout when applicable
        $upperCols = [];
        $lowerCols = [];
        $finalCols = [];

        foreach ($roundsOrder as $rName => $rMatches) {
            $lower = stripos($rName, 'lower') !== false || stripos($rName, 'nhánh thua') !== false || stripos($rName, 'losers') !== false;
            $isGrandFinal = stripos($rName, 'grand final') !== false || stripos($rName, 'chung kết tổng') !== false || $rName === 'Finals';

            if ($isGrandFinal) {
                $finalCols[$rName] = $rMatches;
            } elseif ($lower) {
                $lowerCols[$rName] = $rMatches;
            } else {
                $upperCols[$rName] = $rMatches;
            }
        }

        $numUpperCols = count($upperCols);
        $numLowerCols = count($lowerCols);
        $numFinalCols = count($finalCols);
        $totalCols = max($numUpperCols + $numFinalCols, $numLowerCols + $numFinalCols, 1);

        $maxUpperRows = $numUpperCols > 0 ? max(array_map('count', $upperCols)) : 0;
        $maxLowerRows = $numLowerCols > 0 ? max(array_map('count', $lowerCols)) : 0;

        $upperHeight = $maxUpperRows > 0 ? ($maxUpperRows * ($boxHeight + $rowGap)) : 0;
        $lowerOffsetY = $upperHeight > 0 ? ($padY + $upperHeight + ($numLowerCols > 0 ? 46 : 0)) : $padY;
        $lowerHeight = $maxLowerRows > 0 ? ($maxLowerRows * ($boxHeight + $rowGap)) : 0;

        $svgWidth = max(680, $padX * 2 + $totalCols * ($colWidth + $colGap) - $colGap);
        $svgHeight = max(200, $lowerOffsetY + $lowerHeight + 24);

        // Compute Upper Bracket positions
        $colIdx = 0;
        foreach ($upperCols as $rName => $rMatches) {
            $x = $padX + $colIdx * ($colWidth + $colGap);
            $count = count($rMatches);
            $totalColH = $count * $boxHeight + max(0, $count - 1) * $rowGap;
            $startY = $padY + max(0, ($upperHeight - $rowGap - $totalColH) / 2);

            foreach ($rMatches as $i => $m) {
                $y = $startY + $i * ($boxHeight + $rowGap);
                $key = $m->bracket_slot ?: ('M-' . $m->id);
                $coords[$key] = ['x' => $x, 'y' => $y, 'match' => $m, 'col' => $colIdx];
            }
            $colIdx++;
        }

        // Compute Lower Bracket positions
        $lColIdx = 0;
        foreach ($lowerCols as $rName => $rMatches) {
            $x = $padX + $lColIdx * ($colWidth + $colGap);
            $count = count($rMatches);
            $totalColH = $count * $boxHeight + max(0, $count - 1) * $rowGap;
            $startY = $lowerOffsetY + max(0, ($lowerHeight - $rowGap - $totalColH) / 2);

            foreach ($rMatches as $i => $m) {
                $y = $startY + $i * ($boxHeight + $rowGap);
                $key = $m->bracket_slot ?: ('M-' . $m->id);
                $coords[$key] = ['x' => $x, 'y' => $y, 'match' => $m, 'col' => $lColIdx];
            }
            $lColIdx++;
        }

        // Compute Grand Final / Final positions
        $fColIdx = max($numUpperCols, $numLowerCols);
        foreach ($finalCols as $rName => $rMatches) {
            $x = $padX + $fColIdx * ($colWidth + $colGap);
            $centerY = $numLowerCols > 0
                ? ($padY + ($svgHeight - $padY - 24 - $boxHeight) / 2)
                : ($padY + max(0, ($upperHeight - $rowGap - $boxHeight) / 2));

            foreach ($rMatches as $i => $m) {
                $y = $centerY + $i * ($boxHeight + $rowGap);
                $key = $m->bracket_slot ?: ('M-' . $m->id);
                $coords[$key] = ['x' => $x, 'y' => $y, 'match' => $m, 'col' => $fColIdx];
            }
            $fColIdx++;
        }
    }

    foreach ($coords as $key => $info) {
        $m = $info['match'];
        $matchPayloads[$m->id] = [
            'id' => $m->id,
            'round_name' => $m->round_name,
            'bracket_slot' => $m->bracket_slot,
            'best_of' => $m->best_of,
            'team_a_id' => $m->team_a_id,
            'team_b_id' => $m->team_b_id,
            'team_a_code' => $m->teamA?->code ?? 'TBD',
            'team_a_name' => $m->teamA?->name ?? 'Chưa xác định',
            'team_a_rating' => $m->teamA?->rating,
            'team_a_logo' => $m->teamA?->logo_url,
            'team_b_code' => $m->teamB?->code ?? 'TBD',
            'team_b_name' => $m->teamB?->name ?? 'Chưa xác định',
            'team_b_rating' => $m->teamB?->rating,
            'team_b_logo' => $m->teamB?->logo_url,
            'score_a' => $m->score_a ?? 0,
            'score_b' => $m->score_b ?? 0,
            'winner_code' => $m->winner?->code,
            'winner_id' => $m->winner_id,
        ];
    }

    $svgId = 'svg-bracket-' . $stage->id;
@endphp

<div class="svg-bracket-wrapper" data-bracket-id="{{ $svgId }}">
    <div class="mb-2 flex items-center justify-between text-xs text-slate-400">
        <span>Nhấn vào từng cặp đấu trên sơ đồ SVG để xem chi tiết tỷ số.</span>
        <span class="flex items-center gap-3">
            <span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-4 bg-sky-400/70"></span> Nhánh thắng</span>
            @if($numLowerCols > 0)
                <span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-4 border-t border-dashed border-rose-400/70"></span> Xuống nhánh thua</span>
            @endif
        </span>
    </div>

    <div class="overflow-x-auto rounded-xl border border-slate-800 bg-slate-950/70 p-2">
        <svg id="{{ $svgId }}" width="{{ $svgWidth }}" height="{{ $svgHeight }}" viewBox="0 0 {{ $svgWidth }} {{ $svgHeight }}" class="block select-none">
            {{-- Column headers --}}
            @if($isLckSplit2)
                @foreach($customHeaders as $hdr)
                    <text x="{{ $hdr['x'] }}" y="{{ $hdr['y'] }}" fill="{{ $hdr['fill'] }}" font-size="11" font-weight="700" letter-spacing="0.04em">
                        {{ $hdr['text'] }}
                    </text>
                @endforeach
            @else
                @php $cIdx = 0; @endphp
                @foreach($upperCols as $rName => $rMatches)
                    <text x="{{ $padX + $cIdx * ($colWidth + $colGap) }}" y="20" fill="#38bdf8" font-size="11" font-weight="700" letter-spacing="0.04em">
                        {{ mb_strtoupper($rName) }}
                    </text>
                    @php $cIdx++; @endphp
                @endforeach

                @php $lcIdx = 0; @endphp
                @foreach($lowerCols as $rName => $rMatches)
                    <text x="{{ $padX + $lcIdx * ($colWidth + $colGap) }}" y="{{ $lowerOffsetY - 12 }}" fill="#fb7185" font-size="11" font-weight="700" letter-spacing="0.04em">
                        {{ mb_strtoupper($rName) }}
                    </text>
                    @php $lcIdx++; @endphp
                @endforeach

                @php $fcIdx = max($numUpperCols, $numLowerCols); @endphp
                @foreach($finalCols as $rName => $rMatches)
                    <text x="{{ $padX + $fcIdx * ($colWidth + $colGap) }}" y="20" fill="#fbbf24" font-size="11" font-weight="700" letter-spacing="0.04em">
                        {{ mb_strtoupper($rName) }}
                    </text>
                    @php $fcIdx++; @endphp
                @endforeach
            @endif

            {{-- Connecting lines --}}
            @foreach($coords as $key => $info)
                @php
                    $m = $info['match'];
                    $x1 = $info['x'] + $boxWidth;
                    $y1 = $info['y'] + ($boxHeight / 2);
                @endphp

                @if($m->winner_next_slot && isset($coords[$m->winner_next_slot]))
                    @php
                        $target = $coords[$m->winner_next_slot];
                        $x2 = $target['x'];
                        $y2 = $target['y'] + ($boxHeight / 2);
                        $midX = $x1 + ($x2 - $x1) / 2;
                    @endphp
                    <path d="M {{ $x1 }} {{ $y1 }} C {{ $midX }} {{ $y1 }}, {{ $midX }} {{ $y2 }}, {{ $x2 }} {{ $y2 }}"
                          fill="none" stroke="rgba(56, 189, 248, 0.45)" stroke-width="1.75" />
                @endif

                @if($m->loser_next_slot && isset($coords[$m->loser_next_slot]))
                    @php
                        $targetL = $coords[$m->loser_next_slot];
                        $x2L = $targetL['x'];
                        $y2L = $targetL['y'] + ($boxHeight / 2);
                        $midXL = $x1 + ($x2L - $x1) / 2;
                    @endphp
                    <path d="M {{ $x1 }} {{ $y1 + 6 }} C {{ $midXL }} {{ $y1 + 6 }}, {{ $midXL }} {{ $y2L }}, {{ $x2L }} {{ $y2L }}"
                          fill="none" stroke="rgba(251, 113, 133, 0.35)" stroke-width="1.25" stroke-dasharray="4 3" />
                @endif
            @endforeach

            {{-- Match boxes --}}
            @foreach($coords as $key => $info)
                @php
                    $m = $info['match'];
                    $x = $info['x'];
                    $y = $info['y'];
                    $aWon = $m->winner_id && $m->winner_id === $m->team_a_id;
                    $bWon = $m->winner_id && $m->winner_id === $m->team_b_id;
                @endphp
                <g class="svg-match-node cursor-pointer" data-match-id="{{ $m->id }}" transform="translate({{ $x }}, {{ $y }})">
                    <rect width="{{ $boxWidth }}" height="{{ $boxHeight }}" rx="8" ry="8"
                          fill="#0f172a" stroke="#334155" stroke-width="1.25"
                          class="transition hover:stroke-amber-400" />
                    <line x1="0" y1="{{ $boxHeight / 2 }}" x2="{{ $boxWidth }}" y2="{{ $boxHeight / 2 }}" stroke="#1e293b" stroke-width="1" />

                    {{-- Team A --}}
                    <text x="10" y="19" font-size="12" font-weight="{{ $aWon ? '700' : '500' }}" fill="{{ $aWon ? '#34d399' : '#e2e8f0' }}">
                        {{ $m->teamA?->code ?? 'TBD' }}
                    </text>
                    <text x="{{ $boxWidth - 12 }}" y="19" text-anchor="end" font-size="12" font-weight="700" font-family="monospace"
                          fill="{{ $aWon ? '#34d399' : '#94a3b8' }}">
                        {{ $m->score_a ?? '-' }}
                    </text>

                    {{-- Team B --}}
                    <text x="10" y="46" font-size="12" font-weight="{{ $bWon ? '700' : '500' }}" fill="{{ $bWon ? '#34d399' : '#e2e8f0' }}">
                        {{ $m->teamB?->code ?? 'TBD' }}
                    </text>
                    <text x="{{ $boxWidth - 12 }}" y="46" text-anchor="end" font-size="12" font-weight="700" font-family="monospace"
                          fill="{{ $bWon ? '#34d399' : '#94a3b8' }}">
                        {{ $m->score_b ?? '-' }}
                    </text>
                </g>
            @endforeach
        </svg>
    </div>

    {{-- Interactive detail panel when a match is clicked --}}
    <div id="{{ $svgId }}-detail" class="mt-3 hidden rounded-xl border border-cyan-500/40 bg-slate-900/90 p-4 text-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <span class="js-round text-xs font-semibold uppercase tracking-wider text-sky-300"></span>
                <span class="mx-2 text-slate-600">·</span>
                <span class="js-bo rounded bg-slate-800 px-2 py-0.5 text-xs font-mono text-cyan-300"></span>
                <span class="js-slot ml-2 text-xs text-slate-500"></span>
            </div>
            <div class="flex items-center gap-3">
                <a href="#" class="js-compare-link hidden text-xs font-medium text-sky-400 hover:text-sky-300">So sánh Elo 2 đội →</a>
                <button type="button" class="js-close cursor-pointer rounded-md bg-slate-800 px-2 py-1 text-xs text-slate-300 hover:bg-slate-700">Đóng</button>
            </div>
        </div>
        <div class="mt-3 grid grid-cols-3 items-center gap-4 rounded-lg bg-slate-950/70 p-3">
            <div class="flex items-center justify-end gap-2 text-right">
                <div>
                    <div class="js-team-a-code text-base font-bold text-white"></div>
                    <div class="js-team-a-name text-xs text-slate-400"></div>
                </div>
                <img class="js-team-a-logo hidden" src="" alt=""
                     style="height:1.25rem;width:1.25rem;object-fit:contain;flex-shrink:0;" />
            </div>
            <div class="text-center">
                <div class="js-score font-mono text-2xl font-black text-cyan-300"></div>
                <div class="js-winner mt-0.5 text-[11px] font-semibold text-emerald-400"></div>
            </div>
            <div class="flex items-center justify-start gap-2 text-left">
                <img class="js-team-b-logo hidden" src="" alt=""
                     style="height:1.25rem;width:1.25rem;object-fit:contain;flex-shrink:0;" />
                <div>
                    <div class="js-team-b-code text-base font-bold text-white"></div>
                    <div class="js-team-b-name text-xs text-slate-400"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(() => {
    const svg = document.getElementById(@json($svgId));
    const detail = document.getElementById(@json($svgId . '-detail'));
    if (!svg || !detail) return;
    const payloads = @json($matchPayloads);
    const compareBaseUrl = @json(route('teams.compare'));

    svg.querySelectorAll('.svg-match-node').forEach(node => {
        node.addEventListener('click', () => {
            const m = payloads[node.dataset.matchId];
            if (!m) return;
            detail.querySelector('.js-round').textContent = m.round_name;
            detail.querySelector('.js-bo').textContent = 'Bo' + m.best_of;
            detail.querySelector('.js-slot').textContent = m.bracket_slot ? ('Slot: ' + m.bracket_slot) : '';
            detail.querySelector('.js-team-a-code').textContent = m.team_a_code + (m.team_a_rating ? ` (${m.team_a_rating})` : '');
            detail.querySelector('.js-team-a-name').textContent = m.team_a_name;
            detail.querySelector('.js-team-b-code').textContent = m.team_b_code + (m.team_b_rating ? ` (${m.team_b_rating})` : '');
            detail.querySelector('.js-team-b-name').textContent = m.team_b_name;
            detail.querySelector('.js-score').textContent = `${m.score_a} - ${m.score_b}`;
            detail.querySelector('.js-winner').textContent = m.winner_code ? `Thắng: ${m.winner_code}` : '';

            const setLogo = (selector, url, code) => {
                const img = detail.querySelector(selector);
                if (url) {
                    img.src = url;
                    img.alt = code + ' logo';
                    img.classList.remove('hidden');
                } else {
                    img.removeAttribute('src');
                    img.alt = '';
                    img.classList.add('hidden');
                }
            };
            setLogo('.js-team-a-logo', m.team_a_logo, m.team_a_code);
            setLogo('.js-team-b-logo', m.team_b_logo, m.team_b_code);

            const cmpLink = detail.querySelector('.js-compare-link');
            if (m.team_a_id && m.team_b_id) {
                cmpLink.href = `${compareBaseUrl}?team_a=${m.team_a_id}&team_b=${m.team_b_id}`;
                cmpLink.classList.remove('hidden');
            } else {
                cmpLink.classList.add('hidden');
            }

            detail.classList.remove('hidden');
        });
    });

    detail.querySelector('.js-close').addEventListener('click', () => {
        detail.classList.add('hidden');
    });
})();
</script>

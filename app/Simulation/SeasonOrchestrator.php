<?php

namespace App\Simulation;

use App\Models\GameMatch;
use App\Models\Qualification;
use App\Models\Region;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\StageTeam;
use App\Models\Team;
use App\Simulation\Formats\DcgiSwissFormat;
use App\Simulation\Formats\DoubleEliminationFormat;
use App\Simulation\Formats\GroupDrawFormat;
use App\Simulation\Formats\GslGroupFormat;
use App\Simulation\Formats\KnightsRivalsFormat;
use App\Simulation\Formats\PlayInFormat;
use App\Simulation\Formats\PoolDrawFormat;
use App\Simulation\Formats\RegionalFinalsFormat;
use App\Simulation\Formats\RoundRobinFormat;
use App\Simulation\Formats\SingleEliminationFormat;
use App\Simulation\Formats\SwissFormat;
use App\Simulation\Rules\ChampionshipPointsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SeasonOrchestrator
{
    public function __construct(
        private RoundRobinFormat $roundRobin,
        private DoubleEliminationFormat $doubleElim,
        private GroupDrawFormat $groupDraw,
        private PlayInFormat $playIn,
        private SwissFormat $swiss,
        private KnightsRivalsFormat $knightsRivals,
        private RegionalFinalsFormat $regionalFinals,
        private SingleEliminationFormat $singleElim,
        private PoolDrawFormat $poolDraw,
        private GslGroupFormat $gslGroup,
        private DcgiSwissFormat $dcgiSwiss,
        private ChampionshipPointsService $cpService,
    ) {}

    /**
     * Create a new simulation and run the entire 2026 season.
     */
    public function runFullSeason(?int $seed = null, ?int $monteCarloRunId = null): Simulation
    {
        $seed = $seed ?? random_int(1, 2_000_000_000);

        $simulation = Simulation::create([
            'seed' => $seed,
            'status' => 'running',
            'monte_carlo_run_id' => $monteCarloRunId,
        ]);

        try {
            DB::transaction(function () use ($simulation) {
                $engine = new MatchEngine((int) $simulation->seed);
                $this->runLockIn($simulation, $engine);
                $this->runSplit1($simulation, $engine);
                $this->runFirstStand($simulation, $engine);
                $this->runSplit2($simulation, $engine);
                $this->runMsi($simulation, $engine);
                $this->runEwc($simulation, $engine);
                $this->runSplit3($simulation, $engine);
                $this->runWorlds($simulation, $engine);
                $this->runDcgi($simulation, $engine);

                $simulation->update(['status' => 'finished']);
            });
        } catch (\Throwable $e) {
            $simulation->update(['status' => 'failed']);
            throw $e;
        }

        return $simulation;
    }

    /**
     * Create a pending simulation for step-by-step execution in the UI.
     */
    public function createSimulation(?int $seed = null): Simulation
    {
        return Simulation::create([
            'seed' => $seed ?? random_int(1, 2_000_000_000),
            'status' => 'pending',
        ]);
    }

    /**
     * Determine the next tournament step to run for a simulation, and execute it.
     */
    public function runNextStep(Simulation $simulation): ?string
    {
        if ($simulation->status === 'finished') {
            return null;
        }

        return DB::transaction(function () use ($simulation) {
            // Serialize concurrent "next step" requests (double click): the FOR UPDATE
            // row lock blocks the second request here, AFTER the first one has fully
            // committed, so its stage/standing inserts can never interleave with ours.
            $locked = DB::table('simulations')->where('id', $simulation->id)->lockForUpdate()->first();
            if ($locked === null || $locked->status === 'finished') {
                return null;
            }

            $completedTournaments = $simulation->stages()
                ->pluck('tournament')
                ->unique()
                ->all();

            $order = ['LI', 'SPLIT1', 'FIRST_STAND', 'SPLIT2', 'MSI', 'EWC', 'SPLIT3', 'WORLDS', 'DCGI'];
            $next = null;
            foreach ($order as $t) {
                if (! in_array($t, $completedTournaments, true)) {
                    $next = $t;
                    break;
                }
            }

            if ($next === null) {
                $simulation->update(['status' => 'finished']);

                return null;
            }

            $simulation->update(['status' => 'running']);

            // Derive deterministic sub-seed per step so step-by-step matches full-season reproducibility per stage
            $stepIndex = array_search($next, $order, true) + 1;
            $engine = new MatchEngine((int) $simulation->seed + $stepIndex * 100003);

            // Re-check: if the tournament was completed by a concurrent request (double click), don't re-run it.
            $freshCompleted = $simulation->stages()->pluck('tournament')->unique()->all();
            if (in_array($next, $freshCompleted, true)) {
                $simulation->update(['status' => 'running']);

                return null;
            }

            match ($next) {
                'LI' => $this->runLockIn($simulation, $engine),
                'SPLIT1' => $this->runSplit1($simulation, $engine),
                'FIRST_STAND' => $this->runFirstStand($simulation, $engine),
                'SPLIT2' => $this->runSplit2($simulation, $engine),
                'MSI' => $this->runMsi($simulation, $engine),
                'EWC' => $this->runEwc($simulation, $engine),
                'SPLIT3' => $this->runSplit3($simulation, $engine),
                'WORLDS' => $this->runWorlds($simulation, $engine),
                'DCGI' => $this->runDcgi($simulation, $engine),
            };

            if ($next === 'DCGI') {
                $simulation->update(['status' => 'finished']);
            }

            return $next;
        });
    }

    // =========================================================================
    // LOCK-IN 2026 (LI) - giai quoc te mo dau mua giai
    // 64 doi (60 chinh + 4 khach moi is_guest=1). Khong anh huong cac giai sau:
    // khong cong Championship Points, khong cho suat giai nao, khong doi rating.
    // The thuc: Single Elimination 64 doi, 6 vong (v64/v32/v16 Bo3, QF/SF/F Bo5), 63 tran.
    // Boc tham ngau nhien toan bo cap dau mot lan, khong rang buoc khu vuc.
    // =========================================================================
    private function runLockIn(Simulation $sim, MatchEngine $engine): void
    {
        $allTeams = Team::with('region')->get()->values();

        if ($allTeams->count() !== 64) {
            throw new \RuntimeException('Lock-in 2026 can dung 64 doi (60 chinh + 4 khach moi), hien co '.$allTeams->count().'.');
        }

        // Boc tham ngau nhien toan bo 64 doi (khong rang buoc khu vuc, khong pool)
        $drawn = $engine->shuffle($allTeams->all());

        $stage = $this->createStage($sim, 'LI', null, 'Lock-in 2026 - Single Elimination 64', 'SINGLE_ELIM_64', 50);

        foreach ($drawn as $idx => $team) {
            $this->attachTeam($stage, $team, $idx + 1, null, 'Lock-in Draw #'.($idx + 1));
        }

        // Dung nhánh 64: pairs[i] = [drawn[i], drawn[63 - i]] theo bracket chuan
        $rounds = [
            ['name' => 'Vòng 64', 'slots' => 'R64-', 'best_of' => 3],
            ['name' => 'Vòng 32', 'slots' => 'R32-', 'best_of' => 3],
            ['name' => 'Vòng 16', 'slots' => 'R16-', 'best_of' => 3],
            ['name' => 'Tứ kết', 'slots' => 'QF-', 'best_of' => 5],
            ['name' => 'Bán kết', 'slots' => 'SF-', 'best_of' => 5],
            ['name' => 'Chung kết', 'slots' => 'FINAL', 'best_of' => 5],
        ];

        $currentTeams = $drawn;
        foreach ($rounds as $rIdx => $round) {
            $isFinal = $rIdx === count($rounds) - 1;
            $nextTeams = [];
            $n = count($currentTeams);

            for ($i = 0; $i < $n; $i += 2) {
                $teamA = $currentTeams[$i];
                $teamB = $currentTeams[$i + 1];
                $matchNo = intdiv($i, 2) + 1;
                $slot = $isFinal ? 'FINAL' : $round['slots'].$matchNo;
                $winnerNext = $isFinal
                    ? null
                    : ($rIdx === count($rounds) - 2 ? 'FINAL' : $rounds[$rIdx + 1]['slots'].intdiv($matchNo + 1, 2));

                $res = $engine->simulateMatch($teamA, $teamB, $round['best_of']);

                GameMatch::create([
                    'stage_id' => $stage->id,
                    'round_name' => $round['name'],
                    'bracket_slot' => $slot,
                    'team_a_id' => $teamA->id,
                    'team_b_id' => $teamB->id,
                    'best_of' => $round['best_of'],
                    'score_a' => $res['score_a'],
                    'score_b' => $res['score_b'],
                    'winner_id' => $res['winner_id'],
                    'winner_next_slot' => $winnerNext,
                    'loser_next_slot' => null,
                ]);

                $nextTeams[] = $res['winner_id'] === $teamA->id ? $teamA : $teamB;
            }

            $currentTeams = $nextTeams;
        }
    }

    // =========================================================================
    // SPLIT 1
    // =========================================================================
    private function runSplit1(Simulation $sim, MatchEngine $engine): void
    {
        $regions = Region::with('mainTeams')->get()->keyBy('code');
        $order = 100;

        $configs = [
            'LCK' => ['top' => 6, 'variant' => 'de_6_bye', 'slots' => 2],
            'LPL' => ['top' => 8, 'variant' => 'de_8_standard', 'slots' => 2],
            'LEC' => ['top' => 8, 'variant' => 'de_8_standard', 'slots' => 1],
            'LCS' => ['top' => 6, 'variant' => 'de_6_lb_start', 'slots' => 1],
            'LCP' => ['top' => 6, 'variant' => 'de_6_lcp', 'slots' => 1],
            'CBLOL' => ['top' => 6, 'variant' => 'de_6_bye', 'slots' => 1],
        ];

        foreach ($configs as $code => $cfg) {
            /** @var Region $region */
            $region = $regions[$code];
            $teamsById = $region->teams->keyBy('id');

            $regStage = $this->createStage($sim, 'SPLIT1', $region->id, "{$code} Split 1 - Vòng bảng", 'ROUND_ROBIN', $order++);
            $this->attachTeams($regStage, $region->mainTeams->all(), 'Split 1 Regular Season');

            $rr = $this->roundRobin->run($regStage, $engine, ['rounds' => 1, 'best_of' => 3]);
            $orderedIds = $rr['ordered_team_ids'];

            // Playoffs
            $poStage = $this->createStage($sim, 'SPLIT1', $region->id, "{$code} Split 1 - Playoffs", 'DOUBLE_ELIM', $order++);
            $seeded = [];
            for ($s = 1; $s <= $cfg['top']; $s++) {
                $team = $teamsById[$orderedIds[$s - 1]];
                $seeded[$s] = $team;
                $this->attachTeam($poStage, $team, $s, null, "Hạng {$s} Vòng bảng");
            }

            $po = $this->doubleElim->run($poStage, $engine, [
                'variant' => $cfg['variant'],
                'seeded_teams' => $seeded,
                'best_of' => 5,
            ]);

            $champ = $teamsById[$po['ordered_team_ids'][0]];
            $runnerUp = $teamsById[$po['ordered_team_ids'][1]];

            $this->qualify($sim, $champ, $poStage, 'FIRST_STAND', "{$code}1");
            if ($cfg['slots'] === 2) {
                $this->qualify($sim, $runnerUp, $poStage, 'FIRST_STAND', "{$code}2");
            }

            // Record Split 2 split-group qualification for LPL (Top 8 -> Ascend, 9-14 -> Nirvana)
            if ($code === 'LPL') {
                $lplPlaces = $this->mergePlacements($po['placements'], $orderedIds);
                $this->cpService->recordLplSplit($sim, 'SPLIT1', $lplPlaces);

                foreach ($orderedIds as $idx => $tid) {
                    $label = $idx < 8 ? 'ASCEND' : 'NIRVANA';
                    $this->qualify($sim, $teamsById[$tid], $regStage, 'SPLIT2', $label);
                }
            }

            if ($code === 'LCP') {
                $this->cpService->recordLcpSplit($sim, 'SPLIT1', $rr['stats'], $po['placements']);
            } elseif (in_array($code, ['LCK', 'LEC', 'LCS', 'CBLOL'], true)) {
                $places = $this->mergePlacements($po['placements'], $orderedIds);
                $this->cpService->recordFinalSplit($sim, $region->id, 'SPLIT1', $places);
            }
        }
    }

    // =========================================================================
    // FIRST STAND 2026
    // =========================================================================
    private function runFirstStand(Simulation $sim, MatchEngine $engine): void
    {
        $quals = Qualification::with('team')
            ->where('simulation_id', $sim->id)
            ->where('to_tournament', 'FIRST_STAND')
            ->get()
            ->keyBy('slot_label');

        $pool1 = [
            'LCK1' => $quals['LCK1']->team,
            'LCK2' => $quals['LCK2']->team,
            'LPL1' => $quals['LPL1']->team,
            'LPL2' => $quals['LPL2']->team,
        ];
        $pool2 = [
            'LEC1' => $quals['LEC1']->team,
            'LCS1' => $quals['LCS1']->team,
            'LCP1' => $quals['LCP1']->team,
            'CBLOL1' => $quals['CBLOL1']->team,
        ];

        $groups = $this->groupDraw->drawTwoGroups($pool1, $pool2, $engine);

        $gsStage = $this->createStage($sim, 'FIRST_STAND', null, 'First Stand 2026 - Vòng bảng (GSL)', 'GROUP_GSL', 200);
        $advancing = $this->groupDraw->run($gsStage, $engine, ['groups' => $groups, 'best_of' => 5]);

        $koStage = $this->createStage($sim, 'FIRST_STAND', null, 'First Stand 2026 - Knockout', 'SINGLE_ELIM', 201);
        $this->attachTeam($koStage, $advancing['A'][1], 1, 'Group A #1', 'First Stand Group A #1');
        $this->attachTeam($koStage, $advancing['B'][2], 2, 'Group B #2', 'First Stand Group B #2');
        $this->attachTeam($koStage, $advancing['B'][1], 1, 'Group B #1', 'First Stand Group B #1');
        $this->attachTeam($koStage, $advancing['A'][2], 2, 'Group A #2', 'First Stand Group A #2');

        $this->singleElim->run($koStage, $engine, [
            'mode' => 'first_stand',
            'pairs' => [
                [$advancing['A'][1], $advancing['B'][2]],
                [$advancing['B'][1], $advancing['A'][2]],
            ],
            'best_of' => 5,
        ]);
    }

    // =========================================================================
    // SPLIT 2
    // =========================================================================
    private function runSplit2(Simulation $sim, MatchEngine $engine): void
    {
        $regions = Region::with('mainTeams')->get()->keyBy('code');
        $order = 300;

        // 1. LCK Split 2
        $lck = $regions['LCK'];
        $lckTeams = $lck->teams->keyBy('id');
        $lckReg = $this->createStage($sim, 'SPLIT2', $lck->id, 'LCK Split 2 - Vòng bảng (2 lượt)', 'ROUND_ROBIN', $order++);
        $this->attachTeams($lckReg, $lck->mainTeams->all(), 'LCK Split 2');
        $lckRr = $this->roundRobin->run($lckReg, $engine, ['rounds' => 2, 'best_of' => 3]);

        $lckPo = $this->createStage($sim, 'SPLIT2', $lck->id, 'LCK Split 2 - Playoffs', 'DOUBLE_ELIM', $order++);
        $lckSeeded = [];
        for ($s = 1; $s <= 6; $s++) {
            $t = $lckTeams[$lckRr['ordered_team_ids'][$s - 1]];
            $lckSeeded[$s] = $t;
            $this->attachTeam($lckPo, $t, $s, null, "Hạng {$s} Vòng bảng");
        }
        $lckPoRes = $this->doubleElim->run($lckPo, $engine, ['variant' => 'de_lck_split2', 'seeded_teams' => $lckSeeded, 'best_of' => 5]);
        $lckSplit2Places = $this->mergePlacements($lckPoRes['placements'], $lckRr['ordered_team_ids']);
        $this->cpService->recordFinalSplit($sim, $lck->id, 'SPLIT2', $lckSplit2Places);

        // Top 5 -> Legend, Bottom 5 -> Rise in Split 3 (theo hạng CHUNG CUOC Split 2: ca Playoffs)
        asort($lckSplit2Places);
        foreach ($lckSplit2Places as $tid => $place) {
            $this->qualify($sim, $lckTeams[$tid], $lckReg, 'SPLIT3', $place <= 5 ? 'LEGEND' : 'RISE');
        }

        $this->qualify($sim, $lckTeams[$lckPoRes['ordered_team_ids'][0]], $lckPo, 'MSI', 'LCK1');
        $this->qualify($sim, $lckTeams[$lckPoRes['ordered_team_ids'][1]], $lckPo, 'MSI', 'LCK2');

        // 2. LPL Split 2
        $lpl = $regions['LPL'];
        $lplTeams = $lpl->teams->keyBy('id');
        $split2Quals = Qualification::where('simulation_id', $sim->id)
            ->where('to_tournament', 'SPLIT2')
            ->get();

        $ascendTeams = $split2Quals->where('slot_label', 'ASCEND')->map(fn ($q) => $lplTeams[$q->team_id])->values()->all();
        $nirvanaTeams = $split2Quals->where('slot_label', 'NIRVANA')->map(fn ($q) => $lplTeams[$q->team_id])->values()->all();

        $ascStage = $this->createStage($sim, 'SPLIT2', $lpl->id, 'LPL Split 2 - Ascend Group (2 lượt)', 'ROUND_ROBIN', $order++);
        $this->attachTeams($ascStage, $ascendTeams, 'Split 1 Top 8', 'Ascend');
        $ascRr = $this->roundRobin->run($ascStage, $engine, ['rounds' => 2, 'best_of' => 3]);

        $nirStage = $this->createStage($sim, 'SPLIT2', $lpl->id, 'LPL Split 2 - Nirvana Group (1 lượt)', 'ROUND_ROBIN', $order++);
        $this->attachTeams($nirStage, $nirvanaTeams, 'Split 1 Bottom 6', 'Nirvana');
        $nirRr = $this->roundRobin->run($nirStage, $engine, ['rounds' => 1, 'best_of' => 3]);

        $ascRanked = [];
        foreach ($ascRr['ordered_team_ids'] as $i => $tid) {
            $ascRanked[$i + 1] = $lplTeams[$tid];
        }
        $nirRanked = [];
        foreach ($nirRr['ordered_team_ids'] as $i => $tid) {
            $nirRanked[$i + 1] = $lplTeams[$tid];
        }

        // Knights Rivals
        $krStage = $this->createStage($sim, 'SPLIT2', $lpl->id, 'LPL Split 2 - Knights Rivals', 'KNIGHTS_RIVALS', $order++);
        for ($r = 5; $r <= 8; $r++) {
            $this->attachTeam($krStage, $ascRanked[$r], $r, 'Ascend', "Ascend #{$r}");
        }
        for ($r = 1; $r <= 4; $r++) {
            $this->attachTeam($krStage, $nirRanked[$r], $r, 'Nirvana', "Nirvana #{$r}");
        }
        $krRes = $this->knightsRivals->run($krStage, $engine, [
            'mode' => 'split2',
            'ascend' => $ascRanked,
            'nirvana' => $nirRanked,
            'best_of' => 5,
        ]);

        // Sort KR winners by strength of group standing (Ascend 5..8 then Nirvana 1..4)
        $groupRankScore = [];
        for ($r = 1; $r <= 8; $r++) {
            $groupRankScore[$ascRanked[$r]->id] = $r;
        }
        for ($r = 1; $r <= 6; $r++) {
            $groupRankScore[$nirRanked[$r]->id] = 8 + $r;
        }
        $krWinners = $krRes['winners'];
        usort($krWinners, fn (Team $a, Team $b) => $groupRankScore[$a->id] <=> $groupRankScore[$b->id]);

        // Knockout Stage (Top 4 Ascend + 4 KR Winners)
        $lplPo = $this->createStage($sim, 'SPLIT2', $lpl->id, 'LPL Split 2 - Knockout Stage', 'DOUBLE_ELIM', $order++);
        $lplSeeded = [
            1 => $ascRanked[1],
            2 => $ascRanked[2],
            3 => $ascRanked[3],
            4 => $ascRanked[4],
            5 => $krWinners[0],
            6 => $krWinners[1],
            7 => $krWinners[2],
            8 => $krWinners[3],
        ];
        foreach ($lplSeeded as $seedNum => $t) {
            $this->attachTeam($lplPo, $t, $seedNum, null, $seedNum <= 4 ? "Ascend #{$seedNum}" : 'Knights Rivals Winner');
        }
        $lplPoRes = $this->doubleElim->run($lplPo, $engine, ['variant' => 'de_8_standard', 'seeded_teams' => $lplSeeded, 'best_of' => 5]);

        $this->qualify($sim, $lplTeams[$lplPoRes['ordered_team_ids'][0]], $lplPo, 'MSI', 'LPL1');
        $this->qualify($sim, $lplTeams[$lplPoRes['ordered_team_ids'][1]], $lplPo, 'MSI', 'LPL2');

        // Record LPL Split 2 CP & Split 3 groups (Top 8 -> Ascend, 9-12 -> Nirvana, 13-14 eliminated)
        $krLosers = $krRes['losers'];
        usort($krLosers, fn (Team $a, Team $b) => $groupRankScore[$a->id] <=> $groupRankScore[$b->id]);
        $lplSplit2Places = $lplPoRes['placements'];
        foreach ($krLosers as $idx => $t) {
            $lplSplit2Places[$t->id] = 9 + $idx;
        }
        $lplSplit2Places[$nirRanked[5]->id] = 13;
        $lplSplit2Places[$nirRanked[6]->id] = 14;
        $this->cpService->recordLplSplit($sim, 'SPLIT2', $lplSplit2Places);

        foreach ($lplPoRes['ordered_team_ids'] as $tid) {
            $this->qualify($sim, $lplTeams[$tid], $lplPo, 'SPLIT3', 'ASCEND');
        }
        foreach ($krLosers as $t) {
            $this->qualify($sim, $t, $krStage, 'SPLIT3', 'NIRVANA');
        }

        // 3. LEC, LCS, LCP, CBLOL Split 2
        $otherConfigs = [
            'LEC' => ['variant' => 'de_6_lb_start'],
            'LCS' => ['variant' => 'de_6_lb_start'],
            'LCP' => ['variant' => 'de_6_lcp'],
            'CBLOL' => ['variant' => 'de_6_bye'],
        ];

        foreach ($otherConfigs as $code => $cfg) {
            $region = $regions[$code];
            $teamsById = $region->teams->keyBy('id');

            $reg = $this->createStage($sim, 'SPLIT2', $region->id, "{$code} Split 2 - Vòng bảng", 'ROUND_ROBIN', $order++);
            $this->attachTeams($reg, $region->mainTeams->all(), "{$code} Split 2");
            $rr = $this->roundRobin->run($reg, $engine, ['rounds' => 1, 'best_of' => 3]);

            $po = $this->createStage($sim, 'SPLIT2', $region->id, "{$code} Split 2 - Playoffs", 'DOUBLE_ELIM', $order++);
            $seeded = [];
            for ($s = 1; $s <= 6; $s++) {
                $t = $teamsById[$rr['ordered_team_ids'][$s - 1]];
                $seeded[$s] = $t;
                $this->attachTeam($po, $t, $s, null, "Hạng {$s} Vòng bảng");
            }
            $poRes = $this->doubleElim->run($po, $engine, ['variant' => $cfg['variant'], 'seeded_teams' => $seeded, 'best_of' => 5]);
            $this->qualify($sim, $teamsById[$poRes['ordered_team_ids'][0]], $po, 'MSI', "{$code}1");

            if ($code === 'LCP') {
                $this->cpService->recordLcpSplit($sim, 'SPLIT2', $rr['stats'], $poRes['placements']);
            } elseif (in_array($code, ['LEC', 'LCS', 'CBLOL'], true)) {
                $places = $this->mergePlacements($poRes['placements'], $rr['ordered_team_ids']);
                $this->cpService->recordFinalSplit($sim, $region->id, 'SPLIT2', $places);
            }
        }
    }

    // =========================================================================
    // MSI 2026
    // =========================================================================
    private function runMsi(Simulation $sim, MatchEngine $engine): void
    {
        $quals = Qualification::with('team')
            ->where('simulation_id', $sim->id)
            ->where('to_tournament', 'MSI')
            ->get()
            ->keyBy('slot_label');

        $pool1 = [
            'LCK1' => $quals['LCK1']->team,
            'LCK2' => $quals['LCK2']->team,
            'LPL1' => $quals['LPL1']->team,
            'LPL2' => $quals['LPL2']->team,
        ];
        $pool2 = [
            'LEC1' => $quals['LEC1']->team,
            'LCS1' => $quals['LCS1']->team,
            'LCP1' => $quals['LCP1']->team,
            'CBLOL1' => $quals['CBLOL1']->team,
        ];

        $groups = $this->groupDraw->drawTwoGroups($pool1, $pool2, $engine);

        $msiStage = $this->createStage($sim, 'MSI', null, 'MSI 2026 - Knockout Stage', 'DOUBLE_ELIM', 400);

        $aP1 = array_values(array_filter($groups['A'], fn ($e) => $e['pool'] === 1));
        $aP2 = array_values(array_filter($groups['A'], fn ($e) => $e['pool'] === 2));
        $bP1 = array_values(array_filter($groups['B'], fn ($e) => $e['pool'] === 1));
        $bP2 = array_values(array_filter($groups['B'], fn ($e) => $e['pool'] === 2));

        // Seed 1v8 & 4v5 in Half 1; Seed 2v7 & 3v6 in Half 2
        $seeded = [
            1 => $aP1[0]['team'],
            8 => $aP2[0]['team'],
            4 => $aP1[1]['team'],
            5 => $aP2[1]['team'],
            2 => $bP1[0]['team'],
            7 => $bP2[0]['team'],
            3 => $bP1[1]['team'],
            6 => $bP2[1]['team'],
        ];

        $labels = [
            1 => $aP1[0]['label'],
            8 => $aP2[0]['label'],
            4 => $aP1[1]['label'],
            5 => $aP2[1]['label'],
            2 => $bP1[0]['label'],
            7 => $bP2[0]['label'],
            3 => $bP1[1]['label'],
            6 => $bP2[1]['label'],
        ];

        foreach ($seeded as $seedNum => $t) {
            $half = in_array($seedNum, [1, 8, 4, 5], true) ? 'Nhánh A' : 'Nhánh B';
            $this->attachTeam($msiStage, $t, $seedNum, $half, $labels[$seedNum]);
        }

        $this->doubleElim->run($msiStage, $engine, [
            'variant' => 'de_8_standard',
            'seeded_teams' => $seeded,
            'best_of' => 5,
        ]);
    }

    // =========================================================================
    // EWC 2026 (Esports World Cup, after MSI, before Split 3)
    // =========================================================================
    private function runEwc(Simulation $sim, MatchEngine $engine): void
    {
        $regions = Region::with('mainTeams')->get()->keyBy('code');

        // EWC seeds come ONLY from Split 2 Play-off results (Championship Points
        // are never used): the regional playoff (or, for LPL, its Knockout Stage)
        // is a Double Elimination bracket, so its podium order (1..N) is exactly
        // the playoff finish that the EWC rule cares about.
        $split2Order = [];
        foreach (['LCK', 'LPL', 'LEC', 'LCS', 'LCP', 'CBLOL'] as $code) {
            $region = $regions[$code];

            $poStage = Stage::where('simulation_id', $sim->id)
                ->where('tournament', 'SPLIT2')
                ->where('region_id', $region->id)
                ->where('format', 'DOUBLE_ELIM')
                ->orderByDesc('stage_order')
                ->first();
            if (! $poStage) {
                throw new \RuntimeException("EWC: missing Split 2 Playoffs for {$code}");
            }

            // Final placements are not stored, so re-derive the podium from the
            // bracket: a team is eliminated by its LAST loss, and the later that
            // loss happened, the better the finish. The champion is always 1st.
            $matches = $poStage->matches()->orderBy('id')->get();
            $final = $matches->firstWhere('bracket_slot', 'GRAND-FINAL')
                ?? $matches->last();
            if (! $final || ! $final->winner_id) {
                throw new \RuntimeException("EWC: Split 2 Playoffs for {$code} is incomplete");
            }

            $lastLossMatchId = [];
            foreach ($matches as $m) {
                if (! $m->winner_id) {
                    continue;
                }
                $loserId = $m->winner_id === $m->team_a_id ? $m->team_b_id : $m->team_a_id;
                $lastLossMatchId[$loserId] = $m->id;
            }
            unset($lastLossMatchId[$final->winner_id]);
            arsort($lastLossMatchId);

            $ordered = array_merge([$final->winner_id], array_keys($lastLossMatchId));

            $split2Order[$code] = $ordered;
        }

        // MSI 2026 champion (winner of the MSI final) qualifies as "MSI 2026".
        $msiKo = Stage::where('simulation_id', $sim->id)
            ->where('tournament', 'MSI')
            ->where('format', 'DOUBLE_ELIM')
            ->orderByDesc('stage_order')
            ->first();
        $msiMatches = $msiKo ? $msiKo->matches()->get() : new Collection;
        $msiFinal = $msiMatches->firstWhere('bracket_slot', 'GRAND-FINAL')
            ?? $msiMatches->firstWhere('bracket_slot', 'FINAL');
        $msiChampion = $msiFinal && $msiFinal->winner_id ? Team::find($msiFinal->winner_id) : null;

        // Build EWC team list with labels per rule: MSI champion takes a dedicated
        // slot; region seeds shift up (next Split 2 Play-off finisher fills the gap,
        // so the region keeps filling all of its slots and the field stays at 16).
        $caps = ['LCK' => 3, 'LPL' => 3, 'LCP' => 3, 'LEC' => 2, 'LCS' => 2, 'CBLOL' => 2];
        // Group draw pools are built in pool order (Pool 1 first), not in slot order.
        $pools = [1 => [], 2 => [], 3 => [], 4 => []];

        /** @var array<string, array<int, array{team: Team, label: string, stage: Stage}>> $regionSeeds */
        $regionSeeds = [];
        foreach ($caps as $code => $cap) {
            $region = $regions[$code];
            $teamsById = $region->teams->keyBy('id');
            $ordered = $split2Order[$code] ?? [];

            $poStage = Stage::where('simulation_id', $sim->id)
                ->where('tournament', 'SPLIT2')
                ->where('region_id', $region->id)
                ->where('format', 'DOUBLE_ELIM')
                ->orderByDesc('stage_order')
                ->first();

            $candidates = [];
            foreach ($ordered as $tid) {
                $t = $teamsById[$tid] ?? null;
                if (! $t) {
                    continue;
                }
                if ($msiChampion && $t->id === $msiChampion->id) {
                    continue; // MSI champion no longer counts as region seed
                }
                $candidates[] = [
                    'team' => $t,
                    'label' => $code.(count($candidates) + 1),
                    'stage' => $poStage,
                ];
                if (count($candidates) >= $cap) {
                    break;
                }
            }
            if (count($candidates) < $cap) {
                throw new \RuntimeException("EWC: {$code} does not have enough Split 2 Play-off finishers");
            }
            $regionSeeds[$code] = $candidates;
        }

        $slots = new Collection;
        $take = function (string $code) use (&$regionSeeds, &$slots): void {
            $entry = array_shift($regionSeeds[$code]);
            $slots->push($entry);
        };

        // Pool 1: MSI 2026, LCK1, LPL1, LCP1
        if ($msiChampion) {
            $slots->push(['team' => $msiChampion, 'label' => 'MSI 2026', 'stage' => $msiKo]);
        } else {
            // Fallback (shouldn't happen in normal flow): LCK seed 1 covers it
            $take('LCK');
        }
        $take('LCK');
        $take('LPL');
        $take('LCP');

        // Pool 2: LCK2, LPL2, LEC1, LCS1
        $take('LCK');
        $take('LPL');
        $take('LEC');
        $take('LCS');

        // Pool 3: LCK3, LPL3, LEC2, LCP2
        $take('LCK');
        $take('LPL');
        $take('LEC');
        $take('LCP');

        // Pool 4: LCS2, LCP3, CBLOL1, CBLOL2
        $take('LCS');
        $take('LCP');
        $take('CBLOL');
        $take('CBLOL');

        // Group draw pairs Pool 1 vs Pool 4 and Pool 2 vs Pool 3 (GSL round 1).
        $poolOf = [
            'MSI 2026' => 1, 'LCK1' => 1, 'LPL1' => 1, 'LCP1' => 1,
            'LCK2' => 2, 'LPL2' => 2, 'LEC1' => 2, 'LCS1' => 2,
            'LCK3' => 3, 'LPL3' => 3, 'LEC2' => 3, 'LCP2' => 3,
            'LCS2' => 4, 'LCP3' => 4, 'CBLOL1' => 4, 'CBLOL2' => 4,
        ];
        foreach ($slots as $slot) {
            $pool = $poolOf[$slot['label']] ?? null;
            if ($pool === null) {
                throw new \RuntimeException("EWC: unknown seed label {$slot['label']}");
            }
            $pools[$pool][] = $slot['team'];
            // Record the qualification so the EWC field & seed labels are auditable
            // (and EWC still adds no Championship Points).
            $this->qualify($sim, $slot['team'], $slot['stage'], 'EWC', $slot['label']);
        }

        $slotByTeam = $slots->keyBy(fn ($s) => $s['team']->id);

        // Group draw with constraint: same region never shares a group.
        $groups = $this->poolDraw->drawGroups($pools, $engine);

        // Surface the seed label (e.g. LCK2, MSI 2026) in the group-stage listing.
        foreach ($groups as $groupName => $entries) {
            foreach ($entries as $idx => $e) {
                $groups[$groupName][$idx]['label'] = $slotByTeam[$e['team']->id]['label'] ?? null;
            }
        }

        $groupStage = $this->createStage($sim, 'EWC', null, 'EWC 2026 - Vòng bảng (GSL)', 'GROUP_GSL', 450);
        $advancing = $this->gslGroup->run($groupStage, $engine, ['groups' => $groups, 'best_of' => 3]);

        // Playoffs: single elimination Bo5, group winners vs runners-up.
        $winners = [];
        $runnersUp = [];
        foreach ($advancing as $name => $places) {
            $winners[] = $places[1];
            $runnersUp[] = $places[2];
        }
        $winners = $engine->shuffle($winners);
        $runnersUp = $engine->shuffle($runnersUp);

        $pairs = [
            [$winners[0], $runnersUp[0]],
            [$winners[1], $runnersUp[1]],
            [$winners[2], $runnersUp[2]],
            [$winners[3], $runnersUp[3]],
        ];

        $poStage = $this->createStage($sim, 'EWC', null, 'EWC 2026 - Playoffs', 'SINGLE_ELIM', 451);
        foreach ($pairs as $idx => $pair) {
            $half = $idx < 2 ? 'Nhánh A' : 'Nhánh B';
            $this->attachTeam($poStage, $pair[0], null, $half, 'Nhất bảng');
            $this->attachTeam($poStage, $pair[1], null, $half, 'Nhì bảng');
        }

        $this->singleElim->run($poStage, $engine, [
            'mode' => 'worlds',
            'pairs' => $pairs,
            'best_of' => 5,
        ]);
    }

    // =========================================================================
    // SPLIT 3
    // =========================================================================
    private function runSplit3(Simulation $sim, MatchEngine $engine): void
    {
        $regions = Region::with('mainTeams')->get()->keyBy('code');
        $order = 500;

        $split3Quals = Qualification::where('simulation_id', $sim->id)
            ->where('to_tournament', 'SPLIT3')
            ->get();

        // 1. LCK Split 3
        $lck = $regions['LCK'];
        $lckTeams = $lck->teams->keyBy('id');
        $legendTeams = $split3Quals->where('slot_label', 'LEGEND')->map(fn ($q) => $lckTeams[$q->team_id])->values()->all();
        $riseTeams = $split3Quals->where('slot_label', 'RISE')->map(fn ($q) => $lckTeams[$q->team_id])->values()->all();

        $legStage = $this->createStage($sim, 'SPLIT3', $lck->id, 'LCK Split 3 - Legend Group (3 lượt)', 'ROUND_ROBIN', $order++);
        $this->attachTeams($legStage, $legendTeams, 'Split 2 Top 5', 'Legend');
        $legRr = $this->roundRobin->run($legStage, $engine, ['rounds' => 3, 'best_of' => 3]);

        $riseStage = $this->createStage($sim, 'SPLIT3', $lck->id, 'LCK Split 3 - Rise Group (3 lượt)', 'ROUND_ROBIN', $order++);
        $this->attachTeams($riseStage, $riseTeams, 'Split 2 Bottom 5', 'Rise');
        $riseRr = $this->roundRobin->run($riseStage, $engine, ['rounds' => 3, 'best_of' => 3]);

        $legIds = $legRr['ordered_team_ids'];
        $riseIds = $riseRr['ordered_team_ids'];

        // Split 3 final placements depend on the Play-In matches, so keep the
        // regular-season orders around and rebuild the table once those are played.
        $legOrder = $legIds;
        $riseOrder = $riseIds;

        $lckPi = $this->createStage($sim, 'SPLIT3', $lck->id, 'LCK Split 3 - Play-In', 'PLAY_IN', $order++);
        $this->attachTeam($lckPi, $lckTeams[$legIds[4]], 1, 'Legend 5', 'Legend #5');
        $this->attachTeam($lckPi, $lckTeams[$riseIds[0]], 2, 'Rise 1', 'Rise #1');
        $this->attachTeam($lckPi, $lckTeams[$riseIds[1]], 3, 'Rise 2', 'Rise #2');
        $this->attachTeam($lckPi, $lckTeams[$riseIds[2]], 4, 'Rise 3', 'Rise #3');

        $piRes = $this->playIn->run($lckPi, $engine, [
            'teams' => [
                'legend5' => $lckTeams[$legIds[4]],
                'rise1' => $lckTeams[$riseIds[0]],
                'rise2' => $lckTeams[$riseIds[1]],
                'rise3' => $lckTeams[$riseIds[2]],
            ],
            'best_of' => 5,
        ]);

        $lckPo = $this->createStage($sim, 'SPLIT3', $lck->id, 'LCK Split 3 - Playoffs', 'DOUBLE_ELIM', $order++);
        $lckSeeded = [
            1 => $lckTeams[$legIds[0]],
            2 => $lckTeams[$legIds[1]],
            3 => $lckTeams[$legIds[2]],
            4 => $lckTeams[$legIds[3]],
            5 => $piRes['qualifiers'][0],
            6 => $piRes['qualifiers'][1],
        ];
        foreach ($lckSeeded as $s => $t) {
            $this->attachTeam($lckPo, $t, $s, null, $s <= 4 ? "Legend #{$s}" : 'Play-In Qualifier');
        }
        $lckPoRes = $this->doubleElim->run($lckPo, $engine, ['variant' => 'de_6_bye', 'seeded_teams' => $lckSeeded, 'best_of' => 5]);
        $lckSplit3Places = $lckPoRes['placements'];
        // Split 3 final placement = combined result (groups -> Play-In -> Playoffs):
        // both Play-In eliminated teams rank above every Rise team that missed Play-In.
        $lckSplit3Places = $this->mergePlacements(
            $lckSplit3Places,
            array_merge($legOrder, $riseOrder),
            $this->playInEliminated($lckPi, $piRes['eliminated'])
        );
        $this->cpService->recordFinalSplit($sim, $lck->id, 'SPLIT3', $lckSplit3Places);

        $lckSeed1 = $lckTeams[$lckPoRes['ordered_team_ids'][0]];
        $lckSeed2 = $lckTeams[$lckPoRes['ordered_team_ids'][1]];
        $this->qualify($sim, $lckSeed1, $lckPo, 'WORLDS', 'LCK1');
        $this->qualify($sim, $lckSeed2, $lckPo, 'WORLDS', 'LCK2');

        $lckCpTotals = $this->cpService->getTotalPointsByRegion($sim->id, $lck->id, $lckSplit3Places);
        unset($lckCpTotals[$lckSeed1->id], $lckCpTotals[$lckSeed2->id]);
        $remainingLckIds = array_keys($lckCpTotals);
        $this->qualify($sim, $lckTeams[$remainingLckIds[0]], $lckPo, 'WORLDS', 'LCK3');
        $this->qualify($sim, $lckTeams[$remainingLckIds[1]], $lckPo, 'WORLDS', 'LCK4');

        // 2. LPL Split 3
        $lpl = $regions['LPL'];
        $lplTeams = $lpl->teams->keyBy('id');
        $lplAscTeams = $split3Quals->where('slot_label', 'ASCEND')->map(fn ($q) => $lplTeams[$q->team_id])->values()->all();
        $lplNirTeams = $split3Quals->where('slot_label', 'NIRVANA')->map(fn ($q) => $lplTeams[$q->team_id])->values()->all();

        $lplAsc = $this->createStage($sim, 'SPLIT3', $lpl->id, 'LPL Split 3 - Ascend Group (2 lượt)', 'ROUND_ROBIN', $order++);
        $this->attachTeams($lplAsc, $lplAscTeams, 'Split 2 Top 8', 'Ascend');
        $lplAscRr = $this->roundRobin->run($lplAsc, $engine, ['rounds' => 2, 'best_of' => 3]);

        $lplNir = $this->createStage($sim, 'SPLIT3', $lpl->id, 'LPL Split 3 - Nirvana Group (2 lượt)', 'ROUND_ROBIN', $order++);
        $this->attachTeams($lplNir, $lplNirTeams, 'Split 2 Rank 9-12', 'Nirvana');
        $lplNirRr = $this->roundRobin->run($lplNir, $engine, ['rounds' => 2, 'best_of' => 3]);

        $ascR = [];
        foreach ($lplAscRr['ordered_team_ids'] as $i => $tid) {
            $ascR[$i + 1] = $lplTeams[$tid];
        }
        $nirR = [];
        foreach ($lplNirRr['ordered_team_ids'] as $i => $tid) {
            $nirR[$i + 1] = $lplTeams[$tid];
        }

        $lplKr = $this->createStage($sim, 'SPLIT3', $lpl->id, "LPL Split 3 - Knights' Rivals", 'KNIGHTS_RIVALS', $order++);
        $this->attachTeam($lplKr, $ascR[7], 7, 'Ascend', 'Ascend #7');
        $this->attachTeam($lplKr, $ascR[8], 8, 'Ascend', 'Ascend #8');
        $this->attachTeam($lplKr, $nirR[1], 1, 'Nirvana', 'Nirvana #1');
        $this->attachTeam($lplKr, $nirR[2], 2, 'Nirvana', 'Nirvana #2');
        $lplKrRes = $this->knightsRivals->run($lplKr, $engine, [
            'mode' => 'split3',
            'ascend' => $ascR,
            'nirvana' => $nirR,
            'best_of' => 5,
        ]);

        $lplPo = $this->createStage($sim, 'SPLIT3', $lpl->id, 'LPL Split 3 - Knockout Stage', 'DOUBLE_ELIM', $order++);
        $lplSeeded = [
            1 => $ascR[1],
            2 => $ascR[2],
            3 => $ascR[3],
            4 => $ascR[4],
            5 => $ascR[5],
            6 => $ascR[6],
            7 => $lplKrRes['winners'][0],
            8 => $lplKrRes['winners'][1],
        ];
        foreach ($lplSeeded as $s => $t) {
            $this->attachTeam($lplPo, $t, $s, null, $s <= 6 ? "Ascend #{$s}" : "Knights' Rivals");
        }
        $lplPoRes = $this->doubleElim->run($lplPo, $engine, ['variant' => 'de_8_lpl_split3', 'seeded_teams' => $lplSeeded, 'best_of' => 5]);

        $lplPlaces = $lplPoRes['placements'];
        $lplPlaces[$lplKrRes['losers'][0]->id] = 9;
        $lplPlaces[$lplKrRes['losers'][1]->id] = 10;
        $lplPlaces[$nirR[3]->id] = 11;
        $lplPlaces[$nirR[4]->id] = 12;
        $this->cpService->recordLplSplit($sim, 'SPLIT3', $lplPlaces);

        // Worlds Seed 1 = Split 3 Champion
        $lplSeed1 = $lplTeams[$lplPoRes['ordered_team_ids'][0]];
        $this->qualify($sim, $lplSeed1, $lplPo, 'WORLDS', 'LPL1');

        // Worlds Seed 2 = Highest total Championship Points (excluding Seed 1)
        $cpTotals = $this->cpService->getTotalPointsByRegion($sim->id, $lpl->id, $lplPlaces);
        unset($cpTotals[$lplSeed1->id]);
        $remainingCpIds = array_keys($cpTotals);

        $lplSeed2 = $lplTeams[$remainingCpIds[0]];
        $this->qualify($sim, $lplSeed2, $lplPo, 'WORLDS', 'LPL2');

        // Regional Finals (Top 3-6 in remaining CP)
        $rfStage = $this->createStage($sim, 'SPLIT3', $lpl->id, 'LPL Split 3 - Regional Finals', 'REGIONAL_FINALS', $order++);
        $rfTeams = [
            3 => $lplTeams[$remainingCpIds[1]],
            4 => $lplTeams[$remainingCpIds[2]],
            5 => $lplTeams[$remainingCpIds[3]],
            6 => $lplTeams[$remainingCpIds[4]],
        ];
        foreach ($rfTeams as $seedNum => $t) {
            $this->attachTeam($rfStage, $t, $seedNum, null, "CP Seed #{$seedNum}");
        }
        $rfRes = $this->regionalFinals->run($rfStage, $engine, ['teams' => $rfTeams, 'best_of' => 5]);
        $this->qualify($sim, $rfRes['seed3'], $rfStage, 'WORLDS', 'LPL3');
        $this->qualify($sim, $rfRes['seed4'], $rfStage, 'WORLDS', 'LPL4');

        // 3. LEC Split 3 (3 Worlds slots: #1, #2, #3 -> Play-In)
        $lec = $regions['LEC'];
        $lecTeams = $lec->teams->keyBy('id');
        $lecReg = $this->createStage($sim, 'SPLIT3', $lec->id, 'LEC Split 3 - Vòng bảng', 'ROUND_ROBIN', $order++);
        $this->attachTeams($lecReg, $lec->mainTeams->all(), 'LEC Split 3');
        $lecRr = $this->roundRobin->run($lecReg, $engine, ['rounds' => 1, 'best_of' => 3]);
        $lecPo = $this->createStage($sim, 'SPLIT3', $lec->id, 'LEC Split 3 - Playoffs', 'DOUBLE_ELIM', $order++);
        $lecSeeded = [];
        for ($s = 1; $s <= 6; $s++) {
            $t = $lecTeams[$lecRr['ordered_team_ids'][$s - 1]];
            $lecSeeded[$s] = $t;
            $this->attachTeam($lecPo, $t, $s, null, "Hạng {$s} Vòng bảng");
        }
        $lecPoRes = $this->doubleElim->run($lecPo, $engine, ['variant' => 'de_6_lb_start', 'seeded_teams' => $lecSeeded, 'best_of' => 5]);
        $lecPlaces = $this->mergePlacements($lecPoRes['placements'], $lecRr['ordered_team_ids']);
        $this->cpService->recordFinalSplit($sim, $lec->id, 'SPLIT3', $lecPlaces);

        $lecSeed1 = $lecTeams[$lecPoRes['ordered_team_ids'][0]];
        $lecSeed2 = $lecTeams[$lecPoRes['ordered_team_ids'][1]];
        $this->qualify($sim, $lecSeed1, $lecPo, 'WORLDS', 'LEC1');
        $this->qualify($sim, $lecSeed2, $lecPo, 'WORLDS', 'LEC2');

        $lecCpTotals = $this->cpService->getTotalPointsByRegion($sim->id, $lec->id, $lecPlaces);
        unset($lecCpTotals[$lecSeed1->id], $lecCpTotals[$lecSeed2->id]);
        $lecSeed3Id = array_key_first($lecCpTotals);
        $this->qualify($sim, $lecTeams[$lecSeed3Id], $lecPo, 'WORLDS', 'LEC3');

        // 4. LCS Split 3 (3 Worlds slots: #1 AQ, #2 AQ, #3 highest Championship Points -> Play-In)
        $lcs = $regions['LCS'];
        $lcsTeams = $lcs->teams->keyBy('id');
        $lcsReg = $this->createStage($sim, 'SPLIT3', $lcs->id, 'LCS Split 3 - Vòng bảng', 'ROUND_ROBIN', $order++);
        $this->attachTeams($lcsReg, $lcs->mainTeams->all(), 'LCS Split 3');
        $lcsRr = $this->roundRobin->run($lcsReg, $engine, ['rounds' => 1, 'best_of' => 3]);
        $lcsPo = $this->createStage($sim, 'SPLIT3', $lcs->id, 'LCS Split 3 - Playoffs', 'DOUBLE_ELIM', $order++);
        $lcsSeeded = [];
        for ($s = 1; $s <= 6; $s++) {
            $t = $lcsTeams[$lcsRr['ordered_team_ids'][$s - 1]];
            $lcsSeeded[$s] = $t;
            $this->attachTeam($lcsPo, $t, $s, null, "Hạng {$s} Vòng bảng");
        }
        $lcsPoRes = $this->doubleElim->run($lcsPo, $engine, ['variant' => 'de_6_bye', 'seeded_teams' => $lcsSeeded, 'best_of' => 5]);
        $lcsPlaces = $this->mergePlacements($lcsPoRes['placements'], $lcsRr['ordered_team_ids']);
        $this->cpService->recordFinalSplit($sim, $lcs->id, 'SPLIT3', $lcsPlaces);

        $lcsSeed1 = $lcsTeams[$lcsPoRes['ordered_team_ids'][0]];
        $lcsSeed2 = $lcsTeams[$lcsPoRes['ordered_team_ids'][1]];
        $this->qualify($sim, $lcsSeed1, $lcsPo, 'WORLDS', 'LCS1');
        $this->qualify($sim, $lcsSeed2, $lcsPo, 'WORLDS', 'LCS2');

        $lcsCpTotals = $this->cpService->getTotalPointsByRegion($sim->id, $lcs->id, $lcsPlaces);
        unset($lcsCpTotals[$lcsSeed1->id], $lcsCpTotals[$lcsSeed2->id]);
        $lcsSeed3Id = array_key_first($lcsCpTotals);
        $this->qualify($sim, $lcsTeams[$lcsSeed3Id], $lcsPo, 'WORLDS', 'LCS3');

        // 5. LCP Split 3 (3 Worlds slots: #1 AQ, #2 AQ, highest Championship Points -> Play-In)
        $lcp = $regions['LCP'];
        $lcpTeams = $lcp->teams->keyBy('id');
        $lcpReg = $this->createStage($sim, 'SPLIT3', $lcp->id, 'LCP Split 3 - Vòng bảng', 'ROUND_ROBIN', $order++);
        $this->attachTeams($lcpReg, $lcp->mainTeams->all(), 'LCP Split 3');
        $lcpRr = $this->roundRobin->run($lcpReg, $engine, ['rounds' => 1, 'best_of' => 3]);
        $lcpPo = $this->createStage($sim, 'SPLIT3', $lcp->id, 'LCP Split 3 - Playoffs', 'DOUBLE_ELIM', $order++);
        $lcpSeeded = [];
        for ($s = 1; $s <= 6; $s++) {
            $t = $lcpTeams[$lcpRr['ordered_team_ids'][$s - 1]];
            $lcpSeeded[$s] = $t;
            $this->attachTeam($lcpPo, $t, $s, null, "Hạng {$s} Vòng bảng");
        }
        $lcpPoRes = $this->doubleElim->run($lcpPo, $engine, ['variant' => 'de_6_bye', 'seeded_teams' => $lcpSeeded, 'best_of' => 5]);
        $lcpPlaces = $this->mergePlacements($lcpPoRes['placements'], $lcpRr['ordered_team_ids']);
        $this->cpService->recordLcpSplit($sim, 'SPLIT3', $lcpRr['stats'], $lcpPoRes['placements']);

        $lcpSeed1 = $lcpTeams[$lcpPoRes['ordered_team_ids'][0]];
        $lcpSeed2 = $lcpTeams[$lcpPoRes['ordered_team_ids'][1]];
        $this->qualify($sim, $lcpSeed1, $lcpPo, 'WORLDS', 'LCP1');
        $this->qualify($sim, $lcpSeed2, $lcpPo, 'WORLDS', 'LCP2');

        $lcpCpTotals = $this->cpService->getTotalPointsByRegion($sim->id, $lcp->id, $lcpPlaces);
        unset($lcpCpTotals[$lcpSeed1->id], $lcpCpTotals[$lcpSeed2->id]);
        $lcpSeed3Id = array_key_first($lcpCpTotals);
        $this->qualify($sim, $lcpTeams[$lcpSeed3Id], $lcpPo, 'WORLDS', 'LCP3');

        // 6. CBLOL Split 3 (2 Worlds slots: #1 AQ -> Swiss, #2 highest Championship Points -> Play-In)
        $cblol = $regions['CBLOL'];
        $cblolTeams = $cblol->teams->keyBy('id');
        $cblolReg = $this->createStage($sim, 'SPLIT3', $cblol->id, 'CBLOL Split 3 - Vòng bảng', 'ROUND_ROBIN', $order++);
        $this->attachTeams($cblolReg, $cblol->mainTeams->all(), 'CBLOL Split 3');
        $cblolRr = $this->roundRobin->run($cblolReg, $engine, ['rounds' => 1, 'best_of' => 3]);
        $cblolPo = $this->createStage($sim, 'SPLIT3', $cblol->id, 'CBLOL Split 3 - Playoffs', 'DOUBLE_ELIM', $order++);
        $cblolSeeded = [];
        for ($s = 1; $s <= 6; $s++) {
            $t = $cblolTeams[$cblolRr['ordered_team_ids'][$s - 1]];
            $cblolSeeded[$s] = $t;
            $this->attachTeam($cblolPo, $t, $s, null, "Hạng {$s} Vòng bảng");
        }
        $cblolPoRes = $this->doubleElim->run($cblolPo, $engine, ['variant' => 'de_6_bye', 'seeded_teams' => $cblolSeeded, 'best_of' => 5]);
        $cblolPlaces = $this->mergePlacements($cblolPoRes['placements'], $cblolRr['ordered_team_ids']);
        $this->cpService->recordFinalSplit($sim, $cblol->id, 'SPLIT3', $cblolPlaces);

        $cblolSeed1 = $cblolTeams[$cblolPoRes['ordered_team_ids'][0]];
        $this->qualify($sim, $cblolSeed1, $cblolPo, 'WORLDS', 'CBLOL1');

        $cblolCpTotals = $this->cpService->getTotalPointsByRegion($sim->id, $cblol->id, $cblolPlaces);
        unset($cblolCpTotals[$cblolSeed1->id]);
        $cblolSeed2Id = array_key_first($cblolCpTotals);
        $this->qualify($sim, $cblolTeams[$cblolSeed2Id], $cblolPo, 'WORLDS', 'CBLOL2');
    }

    // =========================================================================
    // WORLDS 2026
    // =========================================================================
    private function runWorlds(Simulation $sim, MatchEngine $engine): void
    {
        $quals = Qualification::with('team')
            ->where('simulation_id', $sim->id)
            ->where('to_tournament', 'WORLDS')
            ->get()
            ->keyBy('slot_label');

        // 1. Play-In (4 teams: LEC3, LCS3, LCP3, CBLOL2) -> 1 advances
        $piStage = $this->createStage($sim, 'WORLDS', null, 'Worlds 2026 - Play-In', 'PLAY_IN', 600);
        $piTeams = $engine->shuffle([
            $quals['LEC3']->team,
            $quals['LCS3']->team,
            $quals['LCP3']->team,
            $quals['CBLOL2']->team,
        ]);
        $piSeeded = [];
        foreach ($piTeams as $idx => $t) {
            $piSeeded[$idx + 1] = $t;
            $this->attachTeam($piStage, $t, $idx + 1, null, 'Worlds Play-In');
        }
        $piRes = $this->doubleElim->run($piStage, $engine, [
            'variant' => 'de_4_playin',
            'seeded_teams' => $piSeeded,
            'best_of' => 5,
        ]);
        $piWinner = $piSeeded[1]->id === $piRes['ordered_team_ids'][0] ? $piSeeded[1] : collect($piSeeded)->firstWhere('id', $piRes['ordered_team_ids'][0]);

        // 2. Swiss Stage (16 teams)
        $swissStage = $this->createStage($sim, 'WORLDS', null, 'Worlds 2026 - Swiss Stage', 'SWISS', 601);
        $pools = [
            1 => [$quals['LCK1']->team, $quals['LPL1']->team, $quals['LEC1']->team, $quals['LCS1']->team],
            2 => [$quals['LCK2']->team, $quals['LPL2']->team, $quals['LCP1']->team, $quals['CBLOL1']->team],
            3 => [$quals['LCK3']->team, $quals['LPL3']->team, $quals['LEC2']->team, $quals['LCS2']->team],
            4 => [$quals['LCK4']->team, $quals['LPL4']->team, $quals['LCP2']->team, $piWinner],
        ];
        foreach ($pools as $poolNum => $list) {
            foreach ($list as $t) {
                $this->attachTeam($swissStage, $t, $poolNum, "Pool {$poolNum}", "Pool {$poolNum}");
            }
        }
        $swRes = $this->swiss->run($swissStage, $engine, ['pools' => $pools]);

        // 3. Knockout Stage (8 teams, Bo5 Single Elimination)
        // Rule: Two 3-0 teams paired with two 3-2 teams in opposite halves; remaining 4 paired in the other 2 QF slots.
        $q30 = $engine->shuffle($swRes['qualified_3_0']); // 2 teams
        $q32 = $engine->shuffle($swRes['qualified_3_2']); // 3 teams
        $remaining4 = $engine->shuffle(array_merge($swRes['qualified_3_1'], [$q32[2]]));

        $koPairs = [
            [$q30[0], $q32[0]],           // QF-1 (Half 1)
            [$remaining4[0], $remaining4[1]], // QF-2 (Half 1)
            [$q30[1], $q32[1]],           // QF-3 (Half 2)
            [$remaining4[2], $remaining4[3]], // QF-4 (Half 2)
        ];

        $koStage = $this->createStage($sim, 'WORLDS', null, 'Worlds 2026 - Knockout Stage', 'SINGLE_ELIM', 602);
        foreach ($koPairs as $idx => $pair) {
            $half = $idx < 2 ? 'Nhánh A' : 'Nhánh B';
            $this->attachTeam($koStage, $pair[0], null, $half, 'Swiss Qualifier');
            $this->attachTeam($koStage, $pair[1], null, $half, 'Swiss Qualifier');
        }

        $this->singleElim->run($koStage, $engine, [
            'mode' => 'worlds',
            'pairs' => $koPairs,
            'best_of' => 5,
        ]);
    }

    // =========================================================================
    // DCGI 2026 (runs parallel to Worlds, independent of Worlds results)
    // =========================================================================
    private function runDcgi(Simulation $sim, MatchEngine $engine): void
    {
        $regions = Region::all()->keyBy('code');

        // DCGI seeds: next seeds after each region's Worlds seeds, ranked by total
        // Championship Points among teams NOT in Worlds; tie-break by Split 3 placement.
        $worldsTeamIds = Qualification::where('simulation_id', $sim->id)
            ->where('to_tournament', 'WORLDS')
            ->pluck('team_id')
            ->all();
        $worldsTeamIds = array_map('intval', $worldsTeamIds);

        // Pick the 12 teams: LPL 3, LCK 3, LCS 2, LEC 2, LCP 1, CBLOL 1.
        $dcgiTeams = $this->pickDcgiTeams($sim, $regions, $worldsTeamIds);

        $swissStage = $this->createStage($sim, 'DCGI', null, 'DCGI 2026 - Swiss Stage', 'DCGI_SWISS', 700);
        foreach ($dcgiTeams as $idx => $t) {
            $this->attachTeam($swissStage, $t, $idx + 1, null, 'DCGI Seed');
        }

        // Record DCGI qualifications, sourced from each team's region Split 3 playoffs
        // so they also appear in the regional Split 3 "Suất đi tiếp" section.
        $dcgiStages = Stage::where('simulation_id', $sim->id)
            ->where('tournament', 'SPLIT3')
            ->whereIn('format', ['DOUBLE_ELIM', 'REGIONAL_FINALS'])
            ->orderBy('stage_order')
            ->get()
            ->keyBy('region_id');
        $regionCounters = [];
        foreach ($dcgiTeams as $idx => $t) {
            $code = $t->region->code;
            $regionCounters[$code] = ($regionCounters[$code] ?? 0) + 1;
            $fromStage = $dcgiStages[$t->region_id] ?? $swissStage;
            $this->qualify($sim, $t, $fromStage, 'DCGI', $code.$regionCounters[$code]);
        }

        $swRes = $this->dcgiSwiss->run($swissStage, $engine, ['teams' => $dcgiTeams]);

        // Knockout: 2-0 teams are matched against 2-2 teams first (priority rule);
        // leftover 2-0 teams join the 2-1 teams for the remaining random pairs.
        $q20 = $engine->shuffle($swRes['qualified_2_0']);
        $q22 = $engine->shuffle($swRes['qualified_2_2']);
        $n20 = min(count($q20), count($q22));
        $rest = $engine->shuffle(array_merge(
            array_slice($q20, $n20),
            $swRes['qualified_2_1'],
            array_slice($q22, $n20)
        ));

        $koPairs = [];
        for ($i = 0; $i < $n20; $i++) {
            $koPairs[] = [$q20[$i], $q22[$i]];
        }
        for ($i = 0; $i < count($rest); $i += 2) {
            $koPairs[] = [$rest[$i], $rest[$i + 1]];
        }

        $koStage = $this->createStage($sim, 'DCGI', null, 'DCGI 2026 - Knockout Stage', 'SINGLE_ELIM', 701);
        foreach ($koPairs as $idx => $pair) {
            $half = $idx < 2 ? 'Nhánh A' : 'Nhánh B';
            $this->attachTeam($koStage, $pair[0], null, $half, 'DCGI Swiss Qualifier');
            $this->attachTeam($koStage, $pair[1], null, $half, 'DCGI Swiss Qualifier');
        }

        $this->singleElim->run($koStage, $engine, [
            'mode' => 'dcgi',
            'pairs' => $koPairs,
            'best_of' => 5,
        ]);
    }

    /**
     * Pick the DCGI 12 teams with per-region caps
     * (LPL 3, LCK 3, LCS 2, LEC 2, LCP 1, CBLOL 1) from teams not in Worlds,
     * ranked by total Championship Points, tie-break Split 3 placement.
     *
     * @param  array<int, int>  $worldsTeamIds
     * @return array<int, Team>
     */
    private function pickDcgiTeams(Simulation $sim, $regions, array $worldsTeamIds): array
    {
        $caps = ['LPL' => 3, 'LCK' => 3, 'LCS' => 2, 'LEC' => 2, 'LCP' => 1, 'CBLOL' => 1];
        $picked = [];

        foreach ($caps as $code => $cap) {
            $region = $regions[$code];
            $teamsById = $region->teams->keyBy('id');
            $split3Places = $this->getSplit3Placements($sim, $region->id);
            $cpTotals = $this->cpService->getTotalPointsByRegion($sim->id, $region->id, $split3Places);

            $taken = 0;
            foreach ($cpTotals as $tid => $pts) {
                if (in_array($tid, $worldsTeamIds, true)) {
                    continue;
                }
                $picked[] = $teamsById[$tid];
                $taken++;
                if ($taken >= $cap) {
                    break;
                }
            }
        }

        return $picked;
    }

    /**
     * Final Split 3 placements for a region: Playoffs / Regional Finals bracket
     * first, then the Play-In result, then the regular season — so the Play-In
     * decides places ahead of the teams that never reached the Playoffs.
     *
     * @return array<int, int> [team_id => place]
     */
    private function getSplit3Placements(Simulation $sim, int $regionId): array
    {
        $stages = Stage::where('simulation_id', $sim->id)
            ->where('tournament', 'SPLIT3')
            ->where('region_id', $regionId)
            ->orderBy('stage_order', 'desc')
            ->get();

        $places = [];
        foreach ($stages as $stage) {
            if ($stage->format === 'DOUBLE_ELIM' || $stage->format === 'REGIONAL_FINALS') {
                $rank = 1;
                foreach ($this->stagePlacementOrder($stage) as $teamId) {
                    if (! isset($places[$teamId])) {
                        $places[$teamId] = $rank++;
                    }
                }
            }
        }

        // Teams eliminated in Play-In place ahead of every team that did not reach
        // the Playoffs at all (their season ended earlier).
        $playoffTeams = $stages->filter(fn (Stage $s) => $s->format === 'DOUBLE_ELIM')
            ->flatMap(fn (Stage $s) => $s->stageTeams->pluck('team_id'))
            ->all();
        $playInLosers = [];
        foreach ($stages->where('format', 'PLAY_IN') as $piStage) {
            foreach ($this->playInEliminated($piStage) as $teamId) {
                if (! in_array($teamId, $playoffTeams, true)) {
                    $playInLosers[] = $teamId;
                }
            }
        }
        foreach ($playInLosers as $teamId) {
            if (! isset($places[$teamId])) {
                $places[$teamId] = count($places) + 1;
            }
        }

        // Remaining teams of the region follow the combined regular-season order
        // (teams of the lower group after the higher group, each in table order).
        $regularOrders = [];
        foreach ($stages->where('format', 'ROUND_ROBIN')->sortBy('stage_order') as $stage) {
            $rank = 1;
            foreach ($this->stagePlacementOrder($stage) as $teamId) {
                $regularOrders[$teamId] = $rank++;
            }
        }
        $region = Region::find($regionId);
        $remaining = $region->teams->pluck('id')->all();
        usort($remaining, fn (int $a, int $b) => ($regularOrders[$a] ?? 999) <=> ($regularOrders[$b] ?? 999));

        $nextPlace = count($places) + 1;
        foreach ($remaining as $teamId) {
            if (! isset($places[$teamId])) {
                $places[$teamId] = $nextPlace++;
            }
        }

        return $places;
    }

    /**
     * Ordered team ids of a bracket/final stage: persisted standings first
     * (Double Elimination), then remaining teams by elimination order.
     *
     * @return array<int, int>
     */
    private function stagePlacementOrder(Stage $stage): array
    {
        $ordered = DB::table('standings')->where('stage_id', $stage->id)
            ->orderBy('rank_position')
            ->pluck('team_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($ordered)) {
            $ordered = $this->playInEliminated($stage);
        } elseif ($stage->format === 'REGIONAL_FINALS') {
            $ordered = array_merge($ordered, $stage->stageTeams->sortBy('seed')->pluck('team_id')->reject(fn ($id) => in_array((int) $id, $ordered, true))->all());
        }

        return $ordered;
    }

    /**
     * Play-In losers in placement order. By rule, the side that survives Round 1
     * (the Rise 2 vs Rise 3 loser is out) ranks below the Round 2 loser. Within
     * the same round, regular-season strength decides (Legend #5 ahead of Rise,
     * Rise #2 ahead of Rise #3).
     *
     * @param  array<int, Team>  $teams  the known Play-In eliminated teams
     * @return array<int, int> ordered team ids
     */
    private function playInEliminated(Stage $stage, array $teams = []): array
    {
        $losers = DB::table('matches')->where('stage_id', $stage->id)
            ->whereNotNull('winner_id')
            ->get(['team_a_id', 'team_b_id', 'winner_id'])
            ->map(fn ($m) => (int) $m->winner_id === (int) $m->team_a_id ? (int) $m->team_b_id : (int) $m->team_a_id)
            ->unique();

        $playoffIds = DB::table('matches')->where('stage_id', $stage->id)
            ->where('winner_next_slot', 'like', 'PLAYOFFS%')
            ->pluck('winner_id')
            ->map(fn ($id) => (int) $id);

        $eliminated = $losers->reject(fn (int $id) => $playoffIds->contains($id))->values()->all();
        foreach ($teams as $team) {
            if (! in_array($team->id, $eliminated, true)) {
                $eliminated[] = $team->id;
            }
        }

        $roundKey = fn (int $id, string $slot) => $this->matchKey($stage, $id, $slot) ?? PHP_INT_MAX;
        usort($eliminated, function (int $a, int $b) use ($stage, $roundKey) {
            $ra = $roundKey($a, 'PI-R2') <=> $roundKey($b, 'PI-R2');
            if ($ra !== 0) {
                return $ra;
            }

            return ($roundKey($a, 'PI-R1-M2') <=> $roundKey($b, 'PI-R1-M2'))
                ?: ($this->teamKey($stage, $a) <=> $this->teamKey($stage, $b));
        });

        return $eliminated;
    }

    /** Match id a team took part in for a given bracket slot (null if none). */
    private function matchKey(Stage $stage, int $teamId, string $slot): ?int
    {
        return DB::table('matches')->where('stage_id', $stage->id)->where('bracket_slot', $slot)
            ->where(fn ($q) => $q->where('team_a_id', $teamId)->orWhere('team_b_id', $teamId))
            ->value('id');
    }

    /** Regular-season strength of a team inside its stage (seed / group rank). */
    private function teamKey(Stage $stage, int $teamId): int
    {
        return (int) (DB::table('stage_teams')->where('stage_id', $stage->id)->where('team_id', $teamId)->value('seed') ?? 99);
    }

    // =========================================================================
    // HELPERS
    // =========================================================================
    private function createStage(
        Simulation $sim,
        string $tournament,
        ?int $regionId,
        string $name,
        string $format,
        int $order
    ): Stage {
        return Stage::create([
            'simulation_id' => $sim->id,
            'tournament' => $tournament,
            'region_id' => $regionId,
            'name' => $name,
            'format' => $format,
            'stage_order' => $order,
        ]);
    }

    /**
     * @param  array<int, Team>  $teams
     */
    private function attachTeams(Stage $stage, array $teams, string $source, ?string $group = null): void
    {
        foreach ($teams as $t) {
            $this->attachTeam($stage, $t, null, $group, $source);
        }
    }

    private function attachTeam(Stage $stage, Team $team, ?int $seed, ?string $group, string $source): void
    {
        StageTeam::updateOrCreate(
            ['stage_id' => $stage->id, 'team_id' => $team->id],
            ['seed' => $seed, 'group_name' => $group, 'source' => $source]
        );
    }

    private function qualify(Simulation $sim, Team $team, Stage $fromStage, string $toTournament, string $slotLabel): void
    {
        Qualification::create([
            'simulation_id' => $sim->id,
            'team_id' => $team->id,
            'from_stage_id' => $fromStage->id,
            'to_tournament' => $toTournament,
            'slot_label' => $slotLabel,
        ]);
    }

    /**
     * Merge playoff placements (1..8) with regular season order (9..14) for LPL Split 1 CP.
     *
     * @param  array<int, int>  $poPlacements
     * @param  array<int, int>  $orderedIds
     * @return array<int, int>
     */
    /**
     * Merge bracket placements with already-ordered groups of teams: the Play-In
     * eliminated teams first (in the order given), then the regular-season order.
     *
     * @param  array<int, int>  $poPlacements  [team_id => place]
     * @param  array<int, int>  $orderedIds  regular-season order, best first
     * @param  array<int, int>  $earlierIds  teams placed right after the bracket
     * @return array<int, int>
     */
    private function mergePlacements(array $poPlacements, array $orderedIds, array $earlierIds = []): array
    {
        $result = $poPlacements;
        $nextPlace = count($poPlacements) + 1;
        foreach (array_merge($earlierIds, $orderedIds) as $tid) {
            if (! isset($result[$tid])) {
                $result[$tid] = $nextPlace++;
            }
        }

        return $result;
    }
}

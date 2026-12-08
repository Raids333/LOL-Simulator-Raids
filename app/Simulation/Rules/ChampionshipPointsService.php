<?php

namespace App\Simulation\Rules;

use App\Models\ChampionshipPoint;
use App\Models\ChampionshipPointRule;
use App\Models\Region;
use App\Models\Simulation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ChampionshipPointsService
{
    /** @var array<int, Collection<int, ChampionshipPointRule>> */
    private array $rulesCache = [];

    private ?int $lcpRegionId = null;

    /**
     * Record Championship Points for a region using FINAL placement rules (LPL, LEC, LCS, CBLOL).
     *
     * @param  array<int, int>  $teamIdToPlace  [team_id => final_place]
     */
    public function recordFinalSplit(Simulation $simulation, int $regionId, string $split, array $teamIdToPlace): void
    {
        $rules = $this->getRules($regionId)
            ->where('split', $split)
            ->where('phase', 'FINAL');

        foreach ($teamIdToPlace as $teamId => $place) {
            $rule = $rules->first(fn (ChampionshipPointRule $r) => $place >= $r->place_from && $place <= $r->place_to);
            $pts = $rule ? (int) $rule->points : 0;
            $this->upsertPoints($simulation->id, (int) $teamId, $split, $pts);
        }
    }

    /**
     * Record LPL Championship Points for a split based on final placement (1..14).
     *
     * @param  array<int, int>  $teamIdToPlace
     */
    public function recordLplSplit(Simulation $simulation, string $split, array $teamIdToPlace): void
    {
        $lplId = (int) Region::where('code', 'LPL')->value('id');
        $this->recordFinalSplit($simulation, $lplId, $split, $teamIdToPlace);
    }

    /**
     * Record LCP Championship Points for a split combining regular season + Game Point + playoffs.
     *
     * @param  array<int, array{rank: int, game_wins: int}>  $regularStatsByTeamId
     * @param  array<int, int>  $playoffPlaceByTeamId
     */
    public function recordLcpSplit(
        Simulation $simulation,
        string $split,
        array $regularStatsByTeamId,
        array $playoffPlaceByTeamId
    ): void {
        if ($this->lcpRegionId === null) {
            $this->lcpRegionId = (int) Region::where('code', 'LCP')->value('id');
        }

        $rules = $this->getRules($this->lcpRegionId)->where('split', $split);
        $regRules = $rules->where('phase', 'REGULAR');
        $poRules = $rules->where('phase', 'PLAYOFF');

        foreach ($regularStatsByTeamId as $teamId => $stat) {
            $rank = (int) $stat['rank'];
            $regRule = $regRules->first(fn (ChampionshipPointRule $r) => $rank >= $r->place_from && $rank <= $r->place_to);
            $regPts = $regRule
                ? ((int) $regRule->points + ((int) $stat['game_wins'] * (int) $regRule->game_point_multiplier))
                : 0;

            $place = $playoffPlaceByTeamId[$teamId] ?? null;
            $poPts = 0;
            if ($place !== null) {
                $poRule = $poRules->first(fn (ChampionshipPointRule $r) => $place >= $r->place_from && $place <= $r->place_to);
                $poPts = $poRule ? (int) $poRule->points : 0;
            }

            $this->upsertPoints($simulation->id, (int) $teamId, $split, $regPts + $poPts);
        }
    }

    private function upsertPoints(int $simulationId, int $teamId, string $split, int $points): void
    {
        // Atomic INSERT ... ON DUPLICATE KEY UPDATE: updateOrCreate does a
        // SELECT followed by INSERT, which can race and violate the uq_cp
        // unique index (1062 duplicate entry) when the same split is recorded
        // twice (e.g. retry / concurrent step).
        ChampionshipPoint::upsert(
            [
                [
                    'simulation_id' => $simulationId,
                    'team_id' => $teamId,
                    'split' => $split,
                    'points' => $points,
                ],
            ],
            ['simulation_id', 'team_id', 'split'],
            ['points']
        );
    }

    /**
     * Get total championship points per team_id for a region in a simulation, sorted DESC.
     * Tie-breaker: higher total points -> better Split 3 placement (if provided) -> higher rating.
     *
     * @param  array<int, int>  $split3Placements  [team_id => final_place]
     * @return array<int, int> [team_id => total_points]
     */
    public function getTotalPointsByRegion(int $simulationId, int $regionId, array $split3Placements = []): array
    {
        $rows = DB::table('championship_points as cp')
            ->join('teams as t', 't.id', '=', 'cp.team_id')
            ->where('cp.simulation_id', $simulationId)
            ->where('t.region_id', $regionId)
            ->select('cp.team_id', 't.rating', DB::raw('SUM(cp.points) as total_points'))
            ->groupBy('cp.team_id', 't.rating')
            ->get()
            ->all();

        usort($rows, function ($a, $b) use ($split3Placements) {
            $cmp = (int) $b->total_points <=> (int) $a->total_points;
            if ($cmp !== 0) {
                return $cmp;
            }

            if (! empty($split3Placements)) {
                $placeA = $split3Placements[(int) $a->team_id] ?? 999;
                $placeB = $split3Placements[(int) $b->team_id] ?? 999;
                $placeCmp = $placeA <=> $placeB;
                if ($placeCmp !== 0) {
                    return $placeCmp;
                }
            }

            return (int) $b->rating <=> (int) $a->rating;
        });

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->team_id] = (int) $row->total_points;
        }

        return $result;
    }

    /**
     * @return Collection<int, ChampionshipPointRule>
     */
    private function getRules(int $regionId): Collection
    {
        if (! isset($this->rulesCache[$regionId])) {
            $this->rulesCache[$regionId] = ChampionshipPointRule::where('region_id', $regionId)->get();
        }

        return $this->rulesCache[$regionId];
    }
}

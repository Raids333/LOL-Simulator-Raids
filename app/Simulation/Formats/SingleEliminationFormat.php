<?php

namespace App\Simulation\Formats;

use App\Models\GameMatch;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\Contracts\StageFormat;
use App\Simulation\MatchEngine;

class SingleEliminationFormat implements StageFormat
{
    /**
     * Single Elimination Bo5 for First Stand (4), Worlds (8) or DCGI (8) Knockout.
     *
     * @param array{
     *   mode: 'first_stand'|'worlds'|'dcgi',
     *   pairs: array<int, array{0: Team, 1: Team}>,
     *   best_of?: int
     * } $options
     * @return array{champion: Team, runner_up: Team, semifinalists: array<int, Team>}
     */
    public function run(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        $mode = $options['mode'] ?? 'first_stand';
        $bestOf = (int) ($options['best_of'] ?? 5);
        $pairs = $options['pairs'];

        if ($mode === 'first_stand') {
            $sf1 = $this->play($stage, $engine, 'Semifinals', 'SF-1', $pairs[0][0], $pairs[0][1], $bestOf, 'FINAL');
            $sf2 = $this->play($stage, $engine, 'Semifinals', 'SF-2', $pairs[1][0], $pairs[1][1], $bestOf, 'FINAL');
            $final = $this->play($stage, $engine, 'Grand Final', 'FINAL', $sf1['winner'], $sf2['winner'], $bestOf, null);

            return [
                'champion' => $final['winner'],
                'runner_up' => $final['loser'],
                'semifinalists' => [$sf1['loser'], $sf2['loser']],
            ];
        }

        if ($mode === 'lock_in') {
            return $this->run8($stage, $engine, ['pairs' => $pairs, 'best_of' => $bestOf]);
        }

        if ($mode === 'lock_in_16') {
            return $this->run16($stage, $engine, ['pairs' => $pairs, 'best_of' => $bestOf]);
        }

        // Worlds / DCGI 8-team Single Elimination: pairs[0..1] in Half 1, pairs[2..3] in Half 2
        $qf1 = $this->play($stage, $engine, 'Quarterfinals', 'QF-1', $pairs[0][0], $pairs[0][1], $bestOf, 'SF-1');
        $qf2 = $this->play($stage, $engine, 'Quarterfinals', 'QF-2', $pairs[1][0], $pairs[1][1], $bestOf, 'SF-1');
        $qf3 = $this->play($stage, $engine, 'Quarterfinals', 'QF-3', $pairs[2][0], $pairs[2][1], $bestOf, 'SF-2');
        $qf4 = $this->play($stage, $engine, 'Quarterfinals', 'QF-4', $pairs[3][0], $pairs[3][1], $bestOf, 'SF-2');

        $sf1 = $this->play($stage, $engine, 'Semifinals', 'SF-1', $qf1['winner'], $qf2['winner'], $bestOf, 'FINAL');
        $sf2 = $this->play($stage, $engine, 'Semifinals', 'SF-2', $qf3['winner'], $qf4['winner'], $bestOf, 'FINAL');
        $final = $this->play($stage, $engine, 'Grand Final', 'FINAL', $sf1['winner'], $sf2['winner'], $bestOf, null);

        return [
            'champion' => $final['winner'],
            'runner_up' => $final['loser'],
            'semifinalists' => [$sf1['loser'], $sf2['loser']],
        ];
    }

    /**
     * 16-team single elimination (Lock-in Knockout): pairs[0..7] upper half,
     * pairs[8..15] lower half. Bo5.
     *
     * @param array{
     *   pairs: array<int, array{0: Team, 1: Team}>,
     *   best_of?: int
     * } $options
     * @return array{champion: Team, runner_up: Team, semifinalists: array<int, Team>}
     */
    public function run16(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        $pairs = $options['pairs'];
        $bestOf = (int) ($options['best_of'] ?? 5);

        // Round of 16: 16 matches -> 8 winners
        $r16 = [];
        for ($i = 0; $i < 16; $i++) {
            $r16[] = $this->play($stage, $engine, 'Round of 16', 'R16-'.($i + 1), $pairs[$i][0], $pairs[$i][1], $bestOf, 'QF-'.(intdiv($i, 2) + 1));
        }

        // Quarterfinals: 8 matches -> 4 winners
        $qf = [];
        for ($i = 0; $i < 8; $i++) {
            $qf[] = $this->play($stage, $engine, 'Quarterfinals', 'QF-'.($i + 1), $r16[2 * $i]['winner'], $r16[2 * $i + 1]['winner'], $bestOf, 'SF-'.(intdiv($i, 2) + 1));
        }

        // Semifinals: 4 matches -> 2 finalists
        $sf = [];
        for ($i = 0; $i < 4; $i++) {
            $sf[] = $this->play($stage, $engine, 'Semifinals', 'SF-'.($i + 1), $qf[2 * $i]['winner'], $qf[2 * $i + 1]['winner'], $bestOf, 'FINAL');
        }

        $final = $this->play($stage, $engine, 'Grand Final', 'FINAL', $sf[0]['winner'], $sf[1]['winner'], $bestOf, null);

        return [
            'champion' => $final['winner'],
            'runner_up' => $final['loser'],
            'semifinalists' => [$sf[2]['winner'], $sf[3]['winner']],
        ];
    }

    /**
     * 8-team single elimination (Lock-in Knockout): pairs[0..3] in upper half,
     * pairs[4..7] in lower half. Bo5.
     *
     * @param array{
     *   pairs: array<int, array{0: Team, 1: Team}>,
     *   best_of?: int
     * } $options
     * @return array{champion: Team, runner_up: Team, semifinalists: array<int, Team>}
     */
    public function run8(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        $pairs = $options['pairs'];
        $bestOf = (int) ($options['best_of'] ?? 5);

        $qf = [];
        for ($i = 0; $i < 8; $i++) {
            $qf[] = $this->play($stage, $engine, 'Quarterfinals', 'QF-'.($i + 1), $pairs[$i][0], $pairs[$i][1], $bestOf, 'SF-'.($i % 2 === 0 ? '1' : '2'));
        }

        $sf1 = $this->play($stage, $engine, 'Semifinals', 'SF-1', $qf[0]['winner'], $qf[1]['winner'], $bestOf, 'FINAL');
        $sf2 = $this->play($stage, $engine, 'Semifinals', 'SF-2', $qf[2]['winner'], $qf[3]['winner'], $bestOf, 'FINAL');
        $sf3 = $this->play($stage, $engine, 'Semifinals', 'SF-3', $qf[4]['winner'], $qf[5]['winner'], $bestOf, 'FINAL');
        $sf4 = $this->play($stage, $engine, 'Semifinals', 'SF-4', $qf[6]['winner'], $qf[7]['winner'], $bestOf, 'FINAL');

        $sfF1 = $this->play($stage, $engine, 'Semifinals', 'SF-1', $sf1['winner'], $sf2['winner'], $bestOf, 'FINAL');
        $sfF2 = $this->play($stage, $engine, 'Semifinals', 'SF-2', $sf3['winner'], $sf4['winner'], $bestOf, 'FINAL');

        $final = $this->play($stage, $engine, 'Grand Final', 'FINAL', $sfF1['winner'], $sfF2['winner'], $bestOf, null);

        return [
            'champion' => $final['winner'],
            'runner_up' => $final['loser'],
            'semifinalists' => [$sfF1['loser'], $sfF2['loser']],
        ];
    }

    /**
     * @return array{winner: Team, loser: Team}
     */
    private function play(
        Stage $stage,
        MatchEngine $engine,
        string $roundName,
        string $slot,
        Team $teamA,
        Team $teamB,
        int $bestOf,
        ?string $winnerNext
    ): array {
        $res = $engine->simulateMatch($teamA, $teamB, $bestOf);

        GameMatch::create([
            'stage_id' => $stage->id,
            'round_name' => $roundName,
            'bracket_slot' => $slot,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'best_of' => $bestOf,
            'score_a' => $res['score_a'],
            'score_b' => $res['score_b'],
            'winner_id' => $res['winner_id'],
            'winner_next_slot' => $winnerNext,
            'loser_next_slot' => null,
        ]);

        return $res['winner_id'] === $teamA->id
            ? ['winner' => $teamA, 'loser' => $teamB]
            : ['winner' => $teamB, 'loser' => $teamA];
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_match_history');
        DB::statement('
            CREATE VIEW v_match_history AS
            SELECT m.id AS match_id, s.simulation_id, s.tournament, s.name AS stage_name,
                   m.round_name, m.sequence_no, m.best_of,
                   ta.code AS team_a, tb.code AS team_b,
                   m.score_a, m.score_b, tw.code AS winner,
                   m.rating_a, m.rating_b, m.win_prob_a
            FROM matches m
            JOIN stages s ON s.id = m.stage_id
            LEFT JOIN teams ta ON ta.id = m.team_a_id
            LEFT JOIN teams tb ON tb.id = m.team_b_id
            LEFT JOIN teams tw ON tw.id = m.winner_id
        ');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_match_history');
    }
};

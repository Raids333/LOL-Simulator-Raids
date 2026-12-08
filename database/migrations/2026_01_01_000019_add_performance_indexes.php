<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stages', function (Blueprint $table) {
            $table->index(['simulation_id', 'tournament'], 'idx_stages_sim_tournament');
        });

        Schema::table('matches', function (Blueprint $table) {
            $table->index(['stage_id', 'bracket_slot'], 'idx_matches_stage_slot');
        });

        Schema::table('simulations', function (Blueprint $table) {
            $table->index('status', 'idx_sim_status');
        });

        Schema::table('monte_carlo_runs', function (Blueprint $table) {
            $table->index('status', 'idx_mc_runs_status');
        });
    }

    public function down(): void
    {
        Schema::table('monte_carlo_runs', function (Blueprint $table) {
            $table->dropIndex('idx_mc_runs_status');
        });

        Schema::table('simulations', function (Blueprint $table) {
            $table->dropIndex('idx_sim_status');
        });

        Schema::table('matches', function (Blueprint $table) {
            $table->dropIndex('idx_matches_stage_slot');
        });

        Schema::table('stages', function (Blueprint $table) {
            $table->dropIndex('idx_stages_sim_tournament');
        });
    }
};

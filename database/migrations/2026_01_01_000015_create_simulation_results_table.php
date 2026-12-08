<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simulation_results', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('simulation_id');
            $table->enum('tournament', ['SPLIT1', 'FIRST_STAND', 'SPLIT2', 'MSI', 'SPLIT3', 'WORLDS', 'DCGI', 'EWC', 'LI']);
            $table->unsignedInteger('team_id');
            $table->unsignedTinyInteger('final_place');

            $table->unique(['simulation_id', 'tournament', 'team_id'], 'uq_sim_result');
            $table->index(['tournament', 'final_place'], 'idx_sim_result_place');
            $table->index('team_id', 'idx_sim_result_team');
            $table->foreign('simulation_id', 'fk_simres_sim')->references('id')->on('simulations')->cascadeOnDelete();
            $table->foreign('team_id', 'fk_simres_team')->references('id')->on('teams');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulation_results');
    }
};

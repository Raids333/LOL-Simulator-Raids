<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('championship_points', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('simulation_id');
            $table->unsignedInteger('team_id');
            $table->enum('split', ['SPLIT1', 'SPLIT2', 'SPLIT3']);
            $table->integer('points')->default(0);

            $table->unique(['simulation_id', 'team_id', 'split'], 'uq_cp');
            $table->index('team_id', 'idx_cp_team');
            $table->foreign('simulation_id', 'fk_cp_sim')->references('id')->on('simulations')->cascadeOnDelete();
            $table->foreign('team_id', 'fk_cp_team')->references('id')->on('teams');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('championship_points');
    }
};

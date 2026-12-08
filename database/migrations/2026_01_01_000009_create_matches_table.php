<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('matches', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('stage_id');
            $table->string('round_name', 40);
            $table->string('bracket_slot', 20)->nullable();
            $table->unsignedInteger('team_a_id')->nullable();
            $table->unsignedInteger('team_b_id')->nullable();
            $table->unsignedTinyInteger('best_of')->default(3);
            $table->unsignedTinyInteger('score_a')->nullable();
            $table->unsignedTinyInteger('score_b')->nullable();
            $table->unsignedInteger('winner_id')->nullable();
            $table->string('winner_next_slot', 20)->nullable();
            $table->string('loser_next_slot', 20)->nullable();
            $table->unsignedInteger('sequence_no')->nullable();
            $table->integer('rating_a')->nullable();
            $table->integer('rating_b')->nullable();
            $table->decimal('win_prob_a', 6, 5)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('stage_id', 'idx_matches_stage');
            $table->index(['stage_id', 'sequence_no'], 'idx_matches_seq');
            $table->index('team_a_id', 'idx_matches_a');
            $table->index('team_b_id', 'idx_matches_b');
            $table->index('winner_id', 'idx_matches_winner');
            $table->foreign('stage_id', 'fk_matches_stage')->references('id')->on('stages')->cascadeOnDelete();
            $table->foreign('team_a_id', 'fk_matches_a')->references('id')->on('teams');
            $table->foreign('team_b_id', 'fk_matches_b')->references('id')->on('teams');
            $table->foreign('winner_id', 'fk_matches_winner')->references('id')->on('teams');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matches');
    }
};

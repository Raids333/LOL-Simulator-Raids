<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qualifications', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('simulation_id');
            $table->unsignedInteger('team_id');
            $table->unsignedInteger('from_stage_id');
            $table->enum('to_tournament', ['FIRST_STAND', 'MSI', 'EWC', 'WORLDS', 'DCGI', 'SPLIT2', 'SPLIT3']);
            $table->string('slot_label', 40);

            $table->index('simulation_id', 'idx_qual_sim');
            $table->index('team_id', 'idx_qual_team');
            $table->index('from_stage_id', 'idx_qual_stage');
            $table->foreign('simulation_id', 'fk_qual_sim')->references('id')->on('simulations')->cascadeOnDelete();
            $table->foreign('team_id', 'fk_qual_team')->references('id')->on('teams');
            $table->foreign('from_stage_id', 'fk_qual_stage')->references('id')->on('stages')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qualifications');
    }
};

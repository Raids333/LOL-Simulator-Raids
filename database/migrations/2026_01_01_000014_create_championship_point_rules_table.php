<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('championship_point_rules', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('region_id');
            $table->enum('split', ['SPLIT1', 'SPLIT2', 'SPLIT3']);
            $table->enum('phase', ['FINAL', 'REGULAR', 'PLAYOFF'])->default('FINAL');
            $table->unsignedTinyInteger('place_from');
            $table->unsignedTinyInteger('place_to');
            $table->integer('points')->default(0);
            $table->unsignedTinyInteger('game_point_multiplier')->default(0);
            $table->boolean('is_aq')->default(false);

            $table->unique(['region_id', 'split', 'phase', 'place_from'], 'uq_cpr');
            $table->foreign('region_id', 'fk_cpr_region')->references('id')->on('regions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('championship_point_rules');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table) {
            $table->increments('id');
            $table->string('code', 20)->unique('uq_tournaments_code');
            $table->string('name', 80);
            $table->boolean('is_international')->default(false);
            $table->string('logo_path', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournaments');
    }
};

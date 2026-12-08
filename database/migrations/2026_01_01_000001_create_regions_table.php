<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $table) {
            $table->increments('id');
            $table->string('code', 10)->unique('uq_regions_code');
            $table->string('name', 60);
            $table->integer('rating');
            $table->string('logo_path', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regions');
    }
};

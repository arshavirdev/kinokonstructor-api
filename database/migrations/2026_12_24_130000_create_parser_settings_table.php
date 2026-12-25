<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('parser_settings', function (Blueprint $table) {
            $table->string('module', 50)->primary();
            $table->string('mode', 10);
            $table->unsignedInteger('count');
            $table->unsignedInteger('days');
            $table->timestamps();
        });

        // Tokens and cost of a run per module of the site.
        Schema::table('aggregator_runs', function (Blueprint $table) {
            $table->json('modules')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('aggregator_runs', function (Blueprint $table) {
            $table->dropColumn('modules');
        });
        Schema::dropIfExists('parser_settings');
    }
};

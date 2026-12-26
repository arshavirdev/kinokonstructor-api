<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Domain the aggregator took the event from. Empty for events added by people.
        Schema::table('events', function (Blueprint $table) {
            $table->string('source')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};

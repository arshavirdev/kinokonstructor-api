<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Sites the aggregator can read. It sends the list itself.
        Schema::create('aggregator_sources', function (Blueprint $table) {
            $table->string('name')->primary();
        });

        // Runs started by hand in the admin area. The aggregator asks for them every minute.
        Schema::create('aggregator_requests', function (Blueprint $table) {
            $table->id();
            $table->jsonb('sources');
            $table->string('status')->default('waiting');
            $table->text('message')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aggregator_requests');
        Schema::dropIfExists('aggregator_sources');
    }
};

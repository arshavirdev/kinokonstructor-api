<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('branch_news', function (Blueprint $table) {
            // Both stay empty for the news written by hand.
            $table->text('source_url')->nullable();
            $table->date('published_at')->nullable();
            $table->unique(['branch_id', 'source_url']);
        });
    }

    public function down()
    {
        Schema::table('branch_news', function (Blueprint $table) {
            $table->dropUnique(['branch_id', 'source_url']);
            $table->dropColumn(['source_url', 'published_at']);
        });
    }
};

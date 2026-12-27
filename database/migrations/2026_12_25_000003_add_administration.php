<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_admin')->default(false));
        Schema::create('assessment_events', function (Blueprint $table) {
            $table->id();
            $table->timestamp('recorded_at')->index();
            $table->string('channel', 16);
            $table->string('outcome', 32);
            $table->unsignedInteger('duration_ms');
            $table->boolean('cache_hit')->nullable();
            $table->unsignedSmallInteger('warnings')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_events');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_admin'));
    }
};

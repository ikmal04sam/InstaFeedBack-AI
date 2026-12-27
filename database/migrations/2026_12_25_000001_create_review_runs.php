<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('essays', function (Blueprint $table) {
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('rating_note', 500)->nullable();
            $table->unsignedInteger('review_ms')->nullable();
        });
        Schema::create('review_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('token');
            $table->unique(['user_id', 'token']);
            $table->foreignId('essay_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('state')->default('queued');
            $table->longText('draft')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_runs');
        Schema::table('essays', fn (Blueprint $table) => $table->dropColumn(['rating', 'rating_note', 'review_ms']));
    }
};

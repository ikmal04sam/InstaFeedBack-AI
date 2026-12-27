<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tutor_turns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('essay_id')->constrained()->cascadeOnDelete();
            $table->text('question');
            $table->text('answer');
            $table->json('sources');
            $table->timestamps();
            $table->index(['essay_id', 'id']);
        });
        Schema::create('practice_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('question');
            $table->string('choice');
            $table->boolean('correct');
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->unsignedTinyInteger('weekly_goal')->default(5));
    }

    public function down(): void
    {
        Schema::dropIfExists('practice_attempts');
        Schema::dropIfExists('tutor_turns');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('weekly_goal'));
    }
};

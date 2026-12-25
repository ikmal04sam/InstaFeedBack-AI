<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('essays', function (Blueprint $table) {
            $table->string('title', 120)->nullable();
            $table->foreignId('revision_of')->nullable()->constrained('essays')->nullOnDelete();
            $table->index(['user_id', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('essays', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'created_at', 'id']);
            $table->dropConstrainedForeignId('revision_of');
            $table->dropColumn('title');
        });
    }
};

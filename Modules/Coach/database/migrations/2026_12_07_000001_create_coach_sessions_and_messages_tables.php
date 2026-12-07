<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title')->default('Session Coach IA');
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
        });

        Schema::create('coach_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_session_id')->constrained('coach_sessions')->cascadeOnDelete();
            $table->string('role'); // user, assistant
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_messages');
        Schema::dropIfExists('coach_sessions');
    }
};

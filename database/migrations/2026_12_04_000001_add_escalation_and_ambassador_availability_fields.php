<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table): void {
            if (! Schema::hasColumn('chat_conversations', 'escalated_from_conversation_id')) {
                $table->foreignId('escalated_from_conversation_id')
                    ->nullable()
                    ->after('appointment_id')
                    ->constrained('chat_conversations')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('chat_conversations', 'escalated_at')) {
                $table->timestamp('escalated_at')->nullable()->after('crisis_flagged_at');
            }

            if (! Schema::hasColumn('chat_conversations', 'escalation_professional_id')) {
                $table->foreignId('escalation_professional_id')
                    ->nullable()
                    ->after('escalated_at')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('chat_conversations', 'escalation_proposed_at')) {
                $table->timestamp('escalation_proposed_at')->nullable()->after('escalation_professional_id');
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'is_available_for_chat')) {
                $table->boolean('is_available_for_chat')->default(true)->after('is_ambassador_verified');
            }
        });
    }

    public function down(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table): void {
            if (Schema::hasColumn('chat_conversations', 'escalated_from_conversation_id')) {
                $table->dropConstrainedForeignId('escalated_from_conversation_id');
            }

            if (Schema::hasColumn('chat_conversations', 'escalated_at')) {
                $table->dropColumn('escalated_at');
            }

            if (Schema::hasColumn('chat_conversations', 'escalation_professional_id')) {
                $table->dropConstrainedForeignId('escalation_professional_id');
            }

            if (Schema::hasColumn('chat_conversations', 'escalation_proposed_at')) {
                $table->dropColumn('escalation_proposed_at');
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'is_available_for_chat')) {
                $table->dropColumn('is_available_for_chat');
            }
        });
    }
};

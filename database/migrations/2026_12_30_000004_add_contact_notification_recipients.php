<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_notification_events', function (Blueprint $table): void {
            $table->foreignId('recipient_user_id')->nullable()->after('subject_id')->constrained('users')->nullOnDelete();
            $table->index(['type', 'subject_id', 'recipient_user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_notification_events', function (Blueprint $table): void {
            $table->dropForeign(['recipient_user_id']);
            $table->dropIndex(['type', 'subject_id', 'recipient_user_id']);
            $table->dropColumn('recipient_user_id');
        });
    }
};

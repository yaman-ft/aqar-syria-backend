<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_invitations', function (Blueprint $table): void {
            $table->timestamp('delivery_confirmed_at')->nullable();
        });

        DB::table('organization_invitations')->where('status', 'pending')->update(['status' => 'revoked']);

        DB::table('organizations')->whereNotNull('application_submitted_at')
            ->whereIn('verification_status', ['pending_review', 'verified', 'rejected'])
            ->update(['verification_status' => 'unverified']);
    }

    public function down(): void
    {
        throw new LogicException('A rollback cannot restore trusted verification or invitation delivery evidence.');
    }
};

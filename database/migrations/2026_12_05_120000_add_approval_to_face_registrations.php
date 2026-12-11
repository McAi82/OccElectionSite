<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL keeps table changes from a failed run, so only add them if missing.
        if (!Schema::hasColumn('face_registrations', 'approval_status')) {
            Schema::table('face_registrations', function (Blueprint $table) {
                $table->enum('approval_status', ['awaiting_id', 'pending', 'approved', 'rejected'])
                    ->default('awaiting_id')->index();
                $table->unsignedBigInteger('duplicate_user_id')->nullable();
                $table->decimal('duplicate_score', 6, 4)->nullable();
                $table->string('rejection_reason')->nullable();
                $table->foreignId('reviewed_by_user_id')->nullable()
                    ->constrained('users', 'user_id')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
            });
        }

        // Carry over ID checks that already happened.
        foreach (DB::table('id_verifications')->orderBy('verification_id')->get() as $v) {
            DB::table('face_registrations')
                ->where('face_registration_id', $v->face_registration_id)
                ->update(['approval_status' => $v->status]);
        }
    }

    public function down(): void
    {
        Schema::table('face_registrations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by_user_id');
            $table->dropIndex(['approval_status']);
            $table->dropColumn(['approval_status', 'duplicate_user_id', 'duplicate_score', 'rejection_reason', 'reviewed_at']);
        });
    }
};

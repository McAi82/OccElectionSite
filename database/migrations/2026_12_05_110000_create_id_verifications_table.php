<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('id_verifications', function (Blueprint $table) {
            $table->id('verification_id');
            $table->foreignId('user_id')->constrained('users', 'user_id')->cascadeOnDelete();
            $table->foreignId('face_registration_id')
                ->constrained('face_registrations', 'face_registration_id')->cascadeOnDelete();
            $table->string('id_image_path');
            $table->decimal('similarity', 6, 4);
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->string('review_reason', 50)->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()
                ->constrained('users', 'user_id')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('remarks')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'id_photo')) {
                $table->string('id_photo')->nullable();
            }
            $table->boolean('is_id_verified')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('id_verifications');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_id_verified'));
    }
};

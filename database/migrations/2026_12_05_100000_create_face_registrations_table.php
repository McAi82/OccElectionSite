<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('face_registrations', function (Blueprint $table) {
            $table->id('face_registration_id');
            $table->foreignId('user_id')
                ->constrained('users', 'user_id')
                ->cascadeOnDelete();
            // Encrypted by the model casts
            $table->longText('front_encoding');
            $table->longText('left_encoding');
            $table->longText('right_encoding');
            $table->string('front_image_path');
            $table->string('left_image_path');
            $table->string('right_image_path');
            $table->string('device_id', 100)->nullable();
            $table->string('app_version', 20)->nullable();
            $table->unsignedInteger('model_version');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('replaced_by_registration_id')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_active']);
        });

        if (!Schema::hasColumn('users', 'face_registration_photo')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('face_registration_photo')->nullable();
            });
        }
    }

    public function down(): void
    {
        // The users column may belong to an earlier migration, so it is kept.
        Schema::dropIfExists('face_registrations');
    }
};

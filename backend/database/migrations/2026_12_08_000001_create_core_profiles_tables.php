<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code', 20)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('patient_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->date('date_of_birth')->nullable();
            $table->unsignedSmallInteger('age')->nullable();
            $table->string('gender', 30)->nullable();
            $table->string('blood_group', 10)->nullable();
            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone', 30)->nullable();
            $table->string('emergency_contact_relation', 60)->nullable();
            $table->foreignId('assigned_duty_doctor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('assigned_duty_doctor_id');
        });

        Schema::create('doctor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('doctor_type', 20)->default('duty'); // duty, specialist
            $table->string('license_number', 80)->nullable();
            $table->string('qualification')->nullable();
            $table->string('specialization')->nullable();
            $table->unsignedSmallInteger('years_experience')->default(0);
            $table->text('bio')->nullable();
            $table->string('verification_status', 20)->default('pending')->index(); // pending, verified, rejected
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('caregiver_relationships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('caregiver_id')->constrained('users')->cascadeOnDelete();
            $table->string('relationship', 60)->default('Family Caregiver');
            $table->string('consent_status', 20)->default('pending')->index(); // pending, approved, revoked
            $table->timestamp('authorized_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['patient_id', 'caregiver_id']);
        });

        Schema::create('medical_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->text('existing_conditions')->nullable();
            $table->text('past_surgeries')->nullable();
            $table->text('current_medications')->nullable();
            $table->text('family_history')->nullable();
            $table->text('lifestyle_notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('allergies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->string('allergen');
            $table->string('severity', 20)->default('moderate'); // mild, moderate, severe
            $table->text('reaction')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('patient_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('allergies');
        Schema::dropIfExists('medical_histories');
        Schema::dropIfExists('caregiver_relationships');
        Schema::dropIfExists('doctor_profiles');
        Schema::dropIfExists('patient_profiles');
        Schema::dropIfExists('departments');
    }
};

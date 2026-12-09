<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_duty_doctor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('pending')->index(); // pending, under_review, admitted, discharged, rejected
            $table->string('priority', 20)->default('normal')->index(); // normal, priority, urgent
            $table->text('chief_complaint');
            $table->string('complaint_duration', 100)->nullable();
            $table->text('current_medications')->nullable();
            $table->text('medical_history_summary')->nullable();
            $table->text('additional_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'status']);
        });

        Schema::create('symptoms', function (Blueprint $table) {
            $table->id();
            $table->string('feature_name')->unique();
            $table->string('raw_column');
            $table->string('label');
            $table->string('category', 80)->index();
            $table->unsignedInteger('feature_index');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('symptom_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->cascadeOnDelete();
            $table->json('selected_symptoms');
            $table->text('additional_description')->nullable();
            $table->unsignedSmallInteger('symptom_count')->default(0);
            $table->string('status', 30)->default('analyzed')->index();
            $table->timestamps();
            $table->index(['patient_id', 'created_at']);
        });

        Schema::create('disease_predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('symptom_submission_id')->constrained('symptom_submissions')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->string('predicted_disease');
            $table->decimal('confidence_score', 6, 4);
            $table->json('top_predictions');
            $table->string('recommended_department')->nullable();
            $table->boolean('emergency_flag')->default(false)->index();
            $table->json('red_flag_symptoms')->nullable();
            $table->text('low_symptom_warning')->nullable();
            $table->string('model_name', 120)->nullable();
            $table->string('model_version', 40)->nullable();
            $table->text('disclaimer');
            $table->string('review_status', 30)->default('pending_review')->index(); // pending_review, reviewed, needs_followup, overridden
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('doctor_assessment_notes')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'review_status']);
        });

        Schema::create('health_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->cascadeOnDelete();
            $table->string('observation_type', 60)->index(); // temperature, blood_pressure, heart_rate, blood_glucose, oxygen_saturation, weight, custom
            $table->string('value', 60);
            $table->decimal('value_numeric', 10, 2)->nullable();
            $table->string('unit', 30);
            $table->timestamp('recorded_at')->index();
            $table->boolean('is_clinically_verified')->default(false);
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('alert_level', 20)->default('normal')->index(); // normal, moderate, high, critical
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'observation_type']);
        });

        Schema::create('medical_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->string('title');
            $table->string('report_type', 60)->default('lab_report');
            $table->string('file_path');
            $table->string('original_filename');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->longText('extracted_text')->nullable();
            $table->boolean('doctor_reviewed')->default(false);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('patient_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_reports');
        Schema::dropIfExists('health_observations');
        Schema::dropIfExists('disease_predictions');
        Schema::dropIfExists('symptom_submissions');
        Schema::dropIfExists('symptoms');
        Schema::dropIfExists('admissions');
    }
};

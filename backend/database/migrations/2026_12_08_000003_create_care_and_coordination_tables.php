<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('specialist_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('duty_doctor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('specialist_doctor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('disease_prediction_id')->nullable()->constrained('disease_predictions')->nullOnDelete();
            $table->text('reason');
            $table->string('priority', 20)->default('normal'); // normal, priority, urgent
            $table->string('status', 30)->default('assigned')->index(); // assigned, accepted, completed, cancelled
            $table->timestamps();
            $table->index(['specialist_doctor_id', 'status']);
        });

        Schema::create('consultation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('consultation_type', 30)->default('duty_doctor'); // duty_doctor, specialist
            $table->text('reason');
            $table->timestamp('preferred_time')->nullable();
            $table->string('status', 30)->default('pending')->index(); // pending, accepted, scheduled, declined, completed
            $table->text('response_notes')->nullable();
            $table->timestamps();
            $table->index(['doctor_id', 'status']);
        });

        Schema::create('consultations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_request_id')->nullable()->constrained('consultation_requests')->nullOnDelete();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('scheduled_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('room_code', 64)->unique();
            $table->timestamp('scheduled_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('status', 30)->default('scheduled')->index(); // scheduled, in_progress, completed, cancelled
            $table->text('specialist_notes')->nullable();
            $table->text('follow_up_recommendations')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'status']);
            $table->index(['doctor_id', 'status']);
        });

        Schema::create('doctor_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->foreignId('consultation_id')->nullable()->constrained('consultations')->nullOnDelete();
            $table->string('note_type', 40)->default('clinical_observation');
            $table->string('title');
            $table->text('content');
            $table->boolean('is_visible_to_patient')->default(true);
            $table->timestamps();
            $table->index('patient_id');
        });

        Schema::create('care_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('instructions');
            $table->json('simplified_explanation')->nullable();
            $table->date('follow_up_date')->nullable();
            $table->string('status', 20)->default('active')->index(); // active, completed, archived
            $table->boolean('approved_for_caregiver')->default(true);
            $table->timestamps();
            $table->index('patient_id');
        });

        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('reminder_type', 40)->default('follow_up');
            $table->timestamp('due_at')->index();
            $table->string('status', 20)->default('pending')->index(); // pending, completed, dismissed
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'status']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 60)->index();
            $table->string('title');
            $table->text('message');
            $table->string('priority', 20)->default('normal');
            $table->string('action_url')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamps();
            $table->index(['user_id', 'read_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100)->index();
            $table->string('resource_type', 80)->nullable();
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
        });

        Schema::create('local_password_resets', function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            $table->string('reset_code', 16);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_password_resets');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('reminders');
        Schema::dropIfExists('care_plans');
        Schema::dropIfExists('doctor_notes');
        Schema::dropIfExists('consultations');
        Schema::dropIfExists('consultation_requests');
        Schema::dropIfExists('specialist_assignments');
    }
};

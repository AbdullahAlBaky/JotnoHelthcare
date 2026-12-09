<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            $table->decimal('admission_fee', 10, 2)->default(500.00)->after('priority');
            $table->string('payment_status', 30)->default('unpaid')->index()->after('admission_fee'); // unpaid, pending_verification, paid, refunded, failed
        });

        Schema::create('admission_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->string('receipt_number', 50)->unique();
            $table->string('payment_method', 30)->index(); // bkash, nagad, rocket, upay, card, bank_transfer
            $table->string('payment_mode', 30)->default('local_sandbox'); // local_sandbox, manual_trx
            $table->decimal('amount', 10, 2);
            $table->string('currency', 10)->default('BDT');
            $table->string('payer_account', 80); // Mobile number, masked card **** 1234, or bank account ref
            $table->string('transaction_id', 100)->index();
            $table->string('status', 30)->default('paid')->index(); // pending_verification, paid, failed, refunded
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_payments');
        Schema::table('admissions', function (Blueprint $table) {
            $table->dropColumn(['admission_fee', 'payment_status']);
        });
    }
};

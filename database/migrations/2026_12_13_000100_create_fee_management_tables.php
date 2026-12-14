<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The old `fees` / `fee_invoices` tables were unused placeholders ("working on..."). Remove them only if empty.
        foreach (['fees', 'fee_invoices'] as $legacy) {
            if (Schema::hasTable($legacy) && DB::table($legacy)->count() === 0) {
                Schema::drop($legacy);
            }
        }

        // A fee "template" for a term: e.g. "2026/2027 First Term - JSS 1" with its line items.
        Schema::create('fee_structures', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('session', 20);              // 2026/2027
            $table->string('term', 40);                 // First Term
            $table->foreignId('school_class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->boolean('allow_installments')->default(true);
            $table->decimal('min_installment', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('fee_structure_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_structure_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        // One bill per student. Student/class names are snapshotted so history survives deletions.
        Schema::create('student_fees', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('student_name');
            $table->unsignedBigInteger('class_id')->nullable();
            $table->string('class_name')->nullable();
            $table->foreignId('fee_structure_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('session', 20)->nullable();
            $table->string('term', 40)->nullable();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->string('status', 20)->default('unpaid')->index(); // unpaid|partial|paid|cancelled
            $table->date('due_date')->nullable();
            $table->boolean('allow_installments')->default(true);
            $table->decimal('min_installment', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            // Generating the same structure twice must never double-bill a student.
            $table->unique(['user_id', 'fee_structure_id']);
        });

        Schema::create('student_fee_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_fee_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        // Every money movement (online or offline). Never deleted; mistakes are reversed, not erased.
        Schema::create('fee_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_fee_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();   // the student
            $table->string('receipt_no')->nullable()->unique();
            $table->string('reference')->unique();                 // our reference (sent to Paystack as `reference`)
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);                          // paystack|cash|bank_transfer|pos|cheque|other
            $table->string('status', 20)->default('pending')->index(); // pending|success|failed|reversed
            $table->string('channel')->nullable();                 // card, bank, ussd, ...
            $table->string('gateway_reference')->nullable();       // Paystack transaction id
            $table->string('payer_email')->nullable();
            $table->json('gateway_response')->nullable();
            $table->text('note')->nullable();
            $table->date('paid_on')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_payments');
        Schema::dropIfExists('student_fee_items');
        Schema::dropIfExists('student_fees');
        Schema::dropIfExists('fee_structure_items');
        Schema::dropIfExists('fee_structures');
    }
};

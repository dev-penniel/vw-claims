<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claims', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('dealership_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('activity_category_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('event_date');
            $table->string('supplier_name');
            $table->string('supplier_contact')->nullable();
            $table->unsignedBigInteger('expenditure_cents');
            $table->unsignedTinyInteger('reimbursement_percentage');
            $table->unsignedBigInteger('expected_reimbursement_cents');
            $table->unsignedBigInteger('approved_amount_cents')->nullable();
            $table->string('status')->default('submitted')->index();
            $table->text('decision_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['dealership_id', 'supplier_name', 'expenditure_cents', 'event_date'], 'claims_duplicate_lookup_index');
            $table->index(['event_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claims');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('reimbursement_percentage')->default(50);
            $table->unsignedSmallInteger('submission_window_days')->default(30);
            $table->boolean('requires_invoice')->default(true);
            $table->boolean('requires_proof_of_payment')->default(true);
            $table->boolean('requires_photos')->default(false);
            $table->boolean('requires_screenshot')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_categories');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('dealership')->after('email')->index();
            $table->foreignId('dealership_id')->nullable()->after('role')->constrained()->nullOnDelete();
            $table->string('job_title')->nullable()->after('dealership_id');
            $table->string('phone')->nullable()->after('job_title');
            $table->timestamp('last_login_at')->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dealership_id');
            $table->dropColumn(['role', 'job_title', 'phone', 'last_login_at']);
        });
    }
};

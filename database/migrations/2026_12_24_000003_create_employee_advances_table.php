<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('advance_date');
            $table->decimal('amount', 14, 2);
            $table->decimal('recovered_amount', 14, 2)->default(0);
            $table->string('payment_method', 40)->default('cash');
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'advance_date']);
            $table->index(['employee_id', 'advance_date']);
        });

        Schema::table('employee_salary_payments', function (Blueprint $table) {
            $table->decimal('advance_deducted', 14, 2)->default(0)->after('amount');
        });

        $now = now();
        DB::table('accounts')->updateOrInsert(
            ['branch_id' => null, 'code' => '1300'],
            ['name' => 'Employee Advances', 'type' => 'asset', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]
        );
    }

    public function down(): void
    {
        Schema::table('employee_salary_payments', function (Blueprint $table) {
            $table->dropColumn('advance_deducted');
        });
        Schema::dropIfExists('employee_advances');
        DB::table('accounts')->whereNull('branch_id')->where('code', '1300')->delete();
    }
};

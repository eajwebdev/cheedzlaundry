<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tables no code reads or writes any more. Attendance lives in
 * employee_attendance_records and payroll in branch_expenses.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Payments first: they reference po_transactions.
        foreach (['po_transaction_payments', 'po_transactions', 'payrolls', 'attendances'] as $table) {
            // A server that still holds old records keeps them.
            if (Schema::hasTable($table) && ! DB::table($table)->exists()) {
                // A kept payments table still needs its parent.
                if ($table === 'po_transactions' && Schema::hasTable('po_transaction_payments')) {
                    continue;
                }

                Schema::drop($table);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('attendances')) {
            Schema::create('attendances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('work_date');
                $table->timestamp('time_in')->nullable();
                $table->decimal('time_in_latitude', 10, 7)->nullable();
                $table->decimal('time_in_longitude', 10, 7)->nullable();
                $table->string('time_in_photo_path')->nullable();
                $table->timestamp('time_out')->nullable();
                $table->decimal('time_out_latitude', 10, 7)->nullable();
                $table->decimal('time_out_longitude', 10, 7)->nullable();
                $table->string('time_out_photo_path')->nullable();
                $table->enum('status', ['present', 'late', 'absent', 'leave'])->default('present');
                $table->timestamps();

                $table->unique(['user_id', 'work_date']);
            });
        }

        if (! Schema::hasTable('payrolls')) {
            Schema::create('payrolls', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('period_start');
                $table->date('period_end');
                $table->decimal('gross_pay', 12, 2)->default(0);
                $table->decimal('deductions', 12, 2)->default(0);
                $table->decimal('net_pay', 12, 2)->default(0);
                $table->enum('status', ['draft', 'approved', 'paid'])->default('draft');
                $table->timestamps();
            });
        }

        // The migrations that first created these two build exactly these tables.
        if (! Schema::hasTable('po_transactions')) {
            (require __DIR__.'/2026_06_19_000001_create_po_transactions_table.php')->up();
        }
        (require __DIR__.'/2026_06_20_000001_create_po_transaction_payments_table.php')->up();
    }
};

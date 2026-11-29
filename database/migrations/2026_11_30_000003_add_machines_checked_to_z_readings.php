<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether whoever closed the day looked at the machines' own counters. Null: saved before this existed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('z_readings', function (Blueprint $table) {
            $table->boolean('machines_checked')->nullable()->after('machine_counters');
        });
    }

    public function down(): void
    {
        Schema::table('z_readings', function (Blueprint $table) {
            $table->dropColumn('machines_checked');
        });
    }
};

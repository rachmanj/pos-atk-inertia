<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('monthly_sales_target')->nullable()->default(null);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'monthly_sales_target')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('monthly_sales_target');
            });
        }
    }
};
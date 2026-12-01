<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('variations', 'trendyol_product_group_id')) {
            Schema::table('variations', function (Blueprint $table) {
                $table->string('trendyol_product_group_id')->after('product_id')->nullable();
            });
        }

        if (! Schema::hasColumn('variations', 'trendyol_product_id')) {
            Schema::table('variations', function (Blueprint $table) {
                $table->string('trendyol_product_id')->after('product_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('variations', function (Blueprint $table) {
            $table->dropColumn('trendyol_product_group_id');
            $table->dropColumn('trendyol_product_id');
        });
    }
};

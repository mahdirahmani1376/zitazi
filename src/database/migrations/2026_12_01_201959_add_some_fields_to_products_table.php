<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'trendyol_product_group_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('trendyol_product_group_id')->after('id')->nullable();
            });
        }

        if (! Schema::hasColumn('products', 'trendyol_product_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('trendyol_product_id')->after('id')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('trendyol_product_group_id');
            $table->dropColumn('trendyol_product_id');
        });
    }
};

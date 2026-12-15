<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'barcode')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('barcode', 64)->nullable()->after('sku');
                $table->index(['company_id', 'barcode'], 'products_company_barcode_idx');
            });
        }

        if (! Schema::hasColumn('products', 'qrcode')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('qrcode', 255)->nullable()->after('barcode');
            });
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'barcode')) {
                $table->dropIndex('products_company_barcode_idx');
            }

            $colunas = array_values(array_filter(
                ['qrcode', 'barcode'],
                static fn (string $col): bool => Schema::hasColumn('products', $col),
            ));

            if ($colunas !== []) {
                $table->dropColumn($colunas);
            }
        });
    }
};

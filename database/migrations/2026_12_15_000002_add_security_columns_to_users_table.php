<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'session_version')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedInteger('session_version')->default(1)->after('remember_token');
            });
        }

        if (! Schema::hasColumn('users', 'two_factor_secret')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('two_factor_secret')->nullable()->after('session_version');
            });
        }

        if (! Schema::hasColumn('users', 'two_factor_recovery_codes')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            });
        }

        if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $colunas = array_values(array_filter(
                ['two_factor_confirmed_at', 'two_factor_recovery_codes', 'two_factor_secret', 'session_version'],
                static fn (string $col): bool => Schema::hasColumn('users', $col),
            ));

            if ($colunas !== []) {
                $table->dropColumn($colunas);
            }
        });
    }
};

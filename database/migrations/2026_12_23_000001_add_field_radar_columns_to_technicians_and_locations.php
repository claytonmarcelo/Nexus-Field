<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Campos de telemetria de bateria, modelo do aparelho e foto original do rosto
     * (avatar de segurança) para o Radar de Atividade em Campo.
     */
    public function up(): void
    {
        if (Schema::hasTable('technicians')) {
            Schema::table('technicians', function (Blueprint $table): void {
                if (! Schema::hasColumn('technicians', 'avatar_data')) {
                    $table->mediumText('avatar_data')->nullable()->after('notes');
                }
                if (! Schema::hasColumn('technicians', 'device_model')) {
                    $table->string('device_model', 120)->nullable()->after('phone');
                }
                if (! Schema::hasColumn('technicians', 'battery_level')) {
                    $table->unsignedTinyInteger('battery_level')->nullable()->after('last_location_at');
                }
                if (! Schema::hasColumn('technicians', 'battery_charging')) {
                    $table->boolean('battery_charging')->nullable()->after('battery_level');
                }
                if (! Schema::hasColumn('technicians', 'last_signal_status')) {
                    $table->string('last_signal_status', 24)->default('online')->after('battery_charging');
                }
            });
        }

        if (Schema::hasTable('technician_locations')) {
            Schema::table('technician_locations', function (Blueprint $table): void {
                if (! Schema::hasColumn('technician_locations', 'battery_level')) {
                    $table->unsignedTinyInteger('battery_level')->nullable()->after('speed');
                }
                if (! Schema::hasColumn('technician_locations', 'battery_charging')) {
                    $table->boolean('battery_charging')->nullable()->after('battery_level');
                }
                if (! Schema::hasColumn('technician_locations', 'event_status')) {
                    $table->string('event_status', 24)->default('online')->after('battery_charging');
                }
                if (! Schema::hasColumn('technician_locations', 'device_model')) {
                    $table->string('device_model', 120)->nullable()->after('event_status');
                }
                if (! Schema::hasColumn('technician_locations', 'is_offline_sync')) {
                    $table->boolean('is_offline_sync')->default(false)->after('device_model');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('technicians')) {
            Schema::table('technicians', function (Blueprint $table): void {
                foreach (['avatar_data', 'device_model', 'battery_level', 'battery_charging', 'last_signal_status'] as $col) {
                    if (Schema::hasColumn('technicians', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('technician_locations')) {
            Schema::table('technician_locations', function (Blueprint $table): void {
                foreach (['battery_level', 'battery_charging', 'event_status', 'device_model', 'is_offline_sync'] as $col) {
                    if (Schema::hasColumn('technician_locations', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};

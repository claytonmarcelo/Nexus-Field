<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('field_route_alerts')) {
            Schema::create('field_route_alerts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
                $table->foreignId('service_order_id')->nullable()->constrained('service_orders')->nullOnDelete();

                $table->string('protocol', 32);
                $table->char('reference_month', 7);
                $table->string('alert_type', 40)->default('route_deviation_low_battery');
                $table->string('status', 24)->default('pending');

                $table->unsignedTinyInteger('battery_level');
                $table->unsignedTinyInteger('battery_threshold')->default(30);
                $table->decimal('distance_meters', 10, 2);
                $table->unsignedInteger('route_tolerance_meters')->default(250);

                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->string('device_model', 120)->nullable();

                $table->text('custom_message');
                $table->string('sound_profile', 32)->default('sirene');
                $table->json('alert_channels')->nullable();

                $table->text('justification')->nullable();
                $table->boolean('charger_confirmed')->default(false);

                $table->timestamp('triggered_at');
                $table->timestamp('modal_displayed_at')->nullable();
                $table->timestamp('responded_at')->nullable();

                $table->decimal('response_latitude', 10, 7)->nullable();
                $table->decimal('response_longitude', 10, 7)->nullable();
                $table->unsignedTinyInteger('response_battery_level')->nullable();

                $table->timestamps();

                $table->unique(['company_id', 'protocol'], 'fra_company_protocol_uq');
                $table->index(['company_id', 'reference_month', 'triggered_at'], 'fra_company_month_triggered_idx');
                $table->index(['company_id', 'technician_id', 'status'], 'fra_company_tech_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('field_route_alerts');
    }
};

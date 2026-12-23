<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Comprovações fotográficas obrigatórias (fachada + produto entregue) com
     * recebedor, vínculo, coordenadas via satélite e telemetria de bateria.
     */
    public function up(): void
    {
        if (Schema::hasTable('delivery_evidences')) {
            return;
        }

        Schema::create('delivery_evidences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('technician_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_order_id')->constrained()->cascadeOnDelete();
            $table->string('receiver_name', 160);
            $table->string('receiver_role', 32); // 'employee' | 'owner'
            $table->mediumText('facade_photo_data');
            $table->mediumText('product_photo_data');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('address_snapshot', 255)->nullable();
            $table->decimal('distance_meters', 10, 2)->nullable();
            $table->unsignedInteger('geofence_radius_meters')->default(50);
            $table->unsignedTinyInteger('battery_level')->nullable();
            $table->string('device_model', 120)->nullable();
            $table->timestamp('captured_at');
            $table->timestamp('server_recorded_at');
            $table->boolean('synced_from_offline')->default(false);
            $table->timestamps();

            $table->index(['company_id', 'technician_id', 'captured_at'], 'delivery_ev_comp_tech_cap_idx');
            $table->index(['company_id', 'service_order_id'], 'delivery_ev_comp_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_evidences');
    }
};

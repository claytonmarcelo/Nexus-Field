<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('technician_locations')) {
            Schema::create('technician_locations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
                $table->foreignId('service_order_id')->nullable()->constrained('service_orders')->nullOnDelete();
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->unsignedSmallInteger('accuracy')->nullable();
                $table->decimal('speed', 6, 2)->nullable();
                $table->timestamp('recorded_at')->useCurrent();
                $table->timestamps();

                $table->index(['company_id', 'technician_id', 'recorded_at'], 'tech_loc_company_tech_time_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('technician_locations');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('companies') && Schema::hasColumn('companies', 'plan_id')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->unsignedBigInteger('plan_id')->nullable()->change();
            });
        }

        if (Schema::hasTable('plans')) {
            Schema::table('plans', function (Blueprint $table): void {
                if (! Schema::hasColumn('plans', 'stars')) {
                    $table->unsignedTinyInteger('stars')->default(3)->after('price_monthly');
                }

                if (! Schema::hasColumn('plans', 'icon')) {
                    $table->string('icon', 80)->default('fa-solid fa-layer-group')->after('stars');
                }

                if (! Schema::hasColumn('plans', 'accent_tone')) {
                    $table->string('accent_tone', 20)->default('core')->after('icon');
                }

                if (! Schema::hasColumn('plans', 'sort_order')) {
                    $table->unsignedInteger('sort_order')->default(0)->after('accent_tone');
                }
            });
        }

        if (! Schema::hasTable('subscription_payments')) {
            Schema::create('subscription_payments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('plan_id')->constrained()->restrictOnDelete();
                $table->string('gateway', 30)->default('sandbox');
                $table->string('external_reference', 80)->unique();
                $table->string('gateway_payment_id', 120)->nullable()->unique();
                $table->string('method', 30)->default('pix');
                $table->string('status', 30)->default('pending');
                $table->decimal('amount', 10, 2);
                $table->timestamp('paid_at')->nullable();
                $table->json('payload')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'status']);
            });
        }

        if (! Schema::hasTable('webhook_events')) {
            Schema::create('webhook_events', function (Blueprint $table): void {
                $table->id();
                $table->string('gateway', 30);
                $table->string('event_id', 120)->unique();
                $table->string('event_type', 80)->nullable();
                $table->string('status', 30)->default('processed');
                $table->json('payload')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->text('error')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('subscription_payments');

        if (Schema::hasTable('plans')) {
            Schema::table('plans', function (Blueprint $table): void {
                $colunas = array_values(array_filter(
                    ['stars', 'icon', 'accent_tone', 'sort_order'],
                    static fn (string $col): bool => Schema::hasColumn('plans', $col),
                ));

                if ($colunas !== []) {
                    $table->dropColumn($colunas);
                }
            });
        }
    }
};

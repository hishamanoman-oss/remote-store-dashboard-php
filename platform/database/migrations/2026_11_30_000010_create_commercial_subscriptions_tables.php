<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name_en', 120);
            $table->string('name_ar', 120);
            $table->text('description_en')->nullable();
            $table->text('description_ar')->nullable();
            $table->decimal('monthly_price_reference', 18, 4)->default(0);
            $table->string('currency_code', 10)->default('SAR');
            $table->unsignedInteger('max_users');
            $table->unsignedInteger('max_branches');
            $table->unsignedInteger('max_warehouses');
            $table->unsignedInteger('max_data_sources');
            $table->json('features_json');
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->enum('status', ['trialing', 'active', 'past_due', 'suspended', 'cancelled'])->default('active')->index();
            $table->timestamp('starts_at')->useCurrent();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('billing_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->string('invoice_number', 60)->unique();
            $table->decimal('amount', 18, 4);
            $table->string('currency_code', 10)->default('SAR');
            $table->enum('status', ['draft', 'issued', 'paid', 'void'])->default('issued')->index();
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamp('issued_at')->useCurrent();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_records');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};

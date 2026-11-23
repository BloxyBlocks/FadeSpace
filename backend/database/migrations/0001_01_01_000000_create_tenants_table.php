<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->string('domain', 100)->unique();
            $table->string('business_name', 150);
            $table->enum('subscription_plan', ['free_chair', 'pro_barbershop', 'enterprise'])
                ->default('free_chair');
            $table->enum('status', ['active', 'suspended'])->default('active');
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->index(['status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};

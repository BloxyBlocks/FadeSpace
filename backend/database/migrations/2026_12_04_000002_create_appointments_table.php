<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->char('tenant_id', 36);
            $table->char('booking_reference', 8);
            $table->foreignId('barber_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->enum('status', ['pending', 'confirmed', 'in_chair', 'completed', 'cancelled', 'no_show']);
            $table->date('scheduled_date');
            $table->dateTime('scheduled_start');
            $table->dateTime('scheduled_end');
            $table->unsignedInteger('buffer_minutes')->default(0);
            $table->dateTime('actual_start')->nullable();
            $table->dateTime('actual_end')->nullable();
            $table->boolean('is_walk_in')->default(false);
            $table->unsignedSmallInteger('queue_position')->nullable();
            $table->decimal('total_price', 10, 2)->default(0);
            $table->enum('source', ['web', 'barber_app', 'admin', 'rescue'])->default('web');
            $table->string('idempotency_key', 64)->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->enum('cancelled_by', ['customer', 'barber', 'admin', 'system'])->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'booking_reference']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'barber_id', 'scheduled_date', 'status']);
            $table->index(['tenant_id', 'customer_id', 'scheduled_start']);
            $table->index(['tenant_id', 'status', 'scheduled_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};

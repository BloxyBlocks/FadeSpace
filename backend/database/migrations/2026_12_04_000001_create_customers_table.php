<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->char('tenant_id', 36);
            $table->string('name', 100);
            $table->string('phone', 20);
            $table->unsignedInteger('visits_count')->default(0);
            $table->dateTime('last_visit_at')->nullable();
            $table->foreignId('preferred_barber_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->boolean('whatsapp_opt_in')->default(false);
            $table->dateTime('opt_in_at')->nullable();
            $table->dateTime('anonymized_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'phone']);
            $table->index(['tenant_id', 'last_visit_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};

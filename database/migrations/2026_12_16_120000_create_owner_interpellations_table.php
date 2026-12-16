<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_interpellations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('title', 180);
            $table->string('director_name', 120)->nullable();
            $table->string('category', 40)->default('general');
            $table->string('metric_label', 120)->nullable();
            $table->bigInteger('captured_amount')->nullable(); // Centimes
            $table->string('period_label', 80)->nullable();
            $table->text('note');
            $table->text('adjustment_proposal')->nullable();
            $table->string('status', 20)->default('open'); // open | closed
            $table->text('resolution_note')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'status']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_interpellations');
    }
};

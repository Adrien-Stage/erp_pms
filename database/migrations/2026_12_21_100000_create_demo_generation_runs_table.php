<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_generation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('action', 20)->default('install'); // install | purge
            $table->string('status', 20)->default('pending'); // pending | running | completed | failed
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('current_step', 180)->nullable();
            $table->json('config')->nullable();
            $table->json('logs')->nullable();
            $table->json('result')->nullable();
            $table->text('error_message')->nullable();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_generation_runs');
    }
};

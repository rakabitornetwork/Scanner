<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('target_id')->constrained()->cascadeOnDelete();
            $table->string('mode');
            $table->string('status')->index();
            $table->string('phase');
            $table->unsignedInteger('phase_cursor')->default(0);
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedTinyInteger('security_score')->nullable();
            $table->string('run_token', 40);
            $table->unsignedInteger('requests_count')->default(0);
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->boolean('tls_trusted')->default(true);
            $table->string('notice', 1000)->nullable();
            $table->string('consent_by');
            $table->string('consent_ip', 45)->nullable();
            $table->timestamp('consent_at');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['target_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scans');
    }
};

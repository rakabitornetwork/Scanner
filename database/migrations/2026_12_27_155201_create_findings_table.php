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
        Schema::create('findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('endpoint_id')->constrained()->cascadeOnDelete();
            $table->string('rule_code', 60);
            $table->string('title');
            $table->string('severity', 10);
            $table->string('confidence', 10);
            $table->decimal('risk_score', 3, 1);
            $table->string('cwe', 20);
            $table->string('owasp', 80);
            $table->string('parameter')->nullable();
            $table->text('evidence_sanitized');
            $table->text('remediation_md');
            $table->string('status', 20);
            $table->string('status_note', 1000)->nullable();
            $table->string('fingerprint_hash', 64)->index();
            $table->unsignedInteger('occurrences')->default(1);
            $table->string('retest_status', 20)->nullable();
            $table->string('retest_message', 500)->nullable();
            $table->timestamp('retested_at')->nullable();
            $table->timestamp('verified_fixed_at')->nullable();
            $table->timestamps();

            $table->unique(['scan_id', 'fingerprint_hash']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('findings');
    }
};

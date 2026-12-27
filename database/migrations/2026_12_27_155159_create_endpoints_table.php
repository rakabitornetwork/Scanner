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
        Schema::create('endpoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->string('method', 10);
            $table->text('url');
            $table->string('params_hash', 64);
            $table->json('params')->nullable();
            $table->string('source', 20);
            $table->unsignedTinyInteger('depth')->default(0);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->string('tech_fingerprint')->nullable();
            $table->unsignedInteger('probe_cursor')->default(0);
            $table->timestamp('crawled_at')->nullable();
            $table->timestamp('probed_at')->nullable();
            $table->timestamps();

            $table->unique(['scan_id', 'params_hash']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('endpoints');
    }
};

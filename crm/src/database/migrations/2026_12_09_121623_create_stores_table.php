<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('external_store_id')->unique();
            $table->string('external_owner_id')->index();
            $table->string('store_name');
            $table->string('timezone', 64)->nullable();   // 예: America/Toronto. null이면 SERVICE_TIMEZONE
            $table->string('status', 20)->default('pending');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();

            $table->index(['status', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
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
        Schema::create('agents', function (Blueprint $table) {
           $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('phone_number', 16)->nullable()->unique();
            $table->string('voice', 50);
            $table->json('languages');
            $table->string('direction', 10);
            $table->string('call_type', 5);
            $table->boolean('is_active')->default(true);
            $table->boolean('call_transfer_enabled')->default(false);
            $table->string('transfer_number', 16)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'is_active']);
            $table->index(['direction', 'call_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agents');
    }
};

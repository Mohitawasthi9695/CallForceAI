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
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->string('status', 20)->default('draft')->change();
            $table->string('outbound_number', 16)->nullable()->after('agent_id');
            $table->index(['agent_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::table('campaign_contacts', function (Blueprint $table): void {
            $table->string('status', 20)->default('pending')->change();
            $table->unsignedTinyInteger('attempts')->default(0)->after('status');
            $table->unsignedInteger('duration_seconds')->default(0)->after('attempts');
            $table->text('context')->nullable()->after('name');
            $table->json('custom_fields')->nullable()->after('context');
            $table->string('failure_reason')->nullable()->after('called_at');
            $table->index(['phone', 'campaign_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('campaign_contacts', function (Blueprint $table): void {
            $table->dropIndex(['phone', 'campaign_id']);
            $table->dropColumn(['attempts', 'duration_seconds', 'context', 'custom_fields', 'failure_reason']);
        });

        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropIndex(['agent_id', 'status']);
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn('outbound_number');
        });
    }
};

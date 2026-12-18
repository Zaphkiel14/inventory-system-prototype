<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requests from the PMSS integration to register property that already
 * exists. A reviewer accepts one into a draft ICS/PAR or rejects it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_registration_requests', function (Blueprint $table) {
            $table->id();
            $table->string('source')->default('pmss');
            $table->string('external_ref');
            $table->string('equipment_type_code');
            $table->string('description');
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('property_number_claimed')->nullable();
            $table->string('location_text')->nullable();
            $table->string('custodian_name')->nullable();
            $table->foreignId('inventory_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->string('status')->default('pending');
            $table->foreignId('property_document_line_id')->nullable()->constrained('property_document_lines')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('created_by_token_id')->nullable();
            // The service user that sent it: only they can read it back.
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['source', 'external_ref']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_registration_requests');
    }
};

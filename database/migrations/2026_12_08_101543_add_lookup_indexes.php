<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes for the date filters, date sorts and the attachment lookup.
     */
    public function up(): void
    {
        Schema::table('requisitions', function (Blueprint $table) {
            $table->index('submitted_at');
        });

        Schema::table('inventory_adjustments', function (Blueprint $table) {
            $table->index('created_at');
        });

        Schema::table('property_documents', function (Blueprint $table) {
            $table->index(['type', 'document_date']);
        });

        Schema::table('stock_receipts', function (Blueprint $table) {
            $table->index('received_date');
        });

        Schema::table('attachments', function (Blueprint $table) {
            $table->index(['attachable_type', 'attachable_id']);
        });
    }

    public function down(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->dropIndex(['attachable_type', 'attachable_id']);
        });

        Schema::table('stock_receipts', function (Blueprint $table) {
            $table->dropIndex(['received_date']);
        });

        Schema::table('property_documents', function (Blueprint $table) {
            $table->dropIndex(['type', 'document_date']);
        });

        Schema::table('inventory_adjustments', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });

        Schema::table('requisitions', function (Blueprint $table) {
            $table->dropIndex(['submitted_at']);
        });
    }
};

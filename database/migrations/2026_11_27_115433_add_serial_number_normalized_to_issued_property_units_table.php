<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Serial numbers are unique per item regardless of case or surrounding
 * spaces, enforced by the database: a lowercased, trimmed copy carries the
 * unique index, while serial_number keeps the value as entered.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('issued_property_units', function (Blueprint $table) {
            $table->string('serial_number_normalized')->nullable()->after('serial_number');
        });

        DB::table('issued_property_units')
            ->whereNotNull('serial_number')
            ->update(['serial_number_normalized' => DB::raw('lower(trim(serial_number))')]);

        // Add the new index before dropping the old one: MySQL uses whichever
        // index leads with inventory_item_id to back that foreign key. The
        // name is explicit because the generated one exceeds MySQL's 64 chars.
        Schema::table('issued_property_units', function (Blueprint $table) {
            $table->unique(['inventory_item_id', 'serial_number_normalized'], 'issued_property_units_item_serial_normalized_unique');
            $table->dropUnique(['inventory_item_id', 'serial_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('issued_property_units', function (Blueprint $table) {
            $table->unique(['inventory_item_id', 'serial_number']);
            $table->dropUnique('issued_property_units_item_serial_normalized_unique');
            $table->dropColumn('serial_number_normalized');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Departments: a purchase order line (or a direct purchase line) is bought for a department,
 * which is one of the inventory locations (Kitchen, Bar, Banquet…). When the goods arrive they
 * are handed over from the receiving store with an automatic issue entry (parent_id = the GRN).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_purchase_order_lines', function (Blueprint $t) {
            $t->foreignId('department_id')->nullable()->after('item_id')->constrained('inv_locations')->nullOnDelete();
        });
        Schema::table('inv_document_lines', function (Blueprint $t) {
            $t->foreignId('department_id')->nullable()->after('po_line_id')->constrained('inv_locations')->nullOnDelete();
        });
        Schema::table('inv_documents', function (Blueprint $t) {
            $t->foreignId('parent_id')->nullable()->after('reverses_id')->constrained('inv_documents')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inv_documents', fn (Blueprint $t) => $t->dropConstrainedForeignId('parent_id'));
        Schema::table('inv_document_lines', fn (Blueprint $t) => $t->dropConstrainedForeignId('department_id'));
        Schema::table('inv_purchase_order_lines', fn (Blueprint $t) => $t->dropConstrainedForeignId('department_id'));
    }
};

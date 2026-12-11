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
        Schema::table('tbl_proveedor', function (Blueprint $table) {
            if (!Schema::hasColumn('tbl_proveedor', 'banco')) {
                $table->string('banco', 120)->nullable()->after('telefono');
            }
            if (!Schema::hasColumn('tbl_proveedor', 'numero_cuenta')) {
                $table->string('numero_cuenta', 50)->nullable()->after('banco');
            }
        });

        Schema::table('tbl_pago_proveedor', function (Blueprint $table) {
            if (!Schema::hasColumn('tbl_pago_proveedor', 'banco')) {
                $table->string('banco', 120)->nullable()->after('monto_relacionado');
            }
            if (!Schema::hasColumn('tbl_pago_proveedor', 'numero_cuenta')) {
                $table->string('numero_cuenta', 50)->nullable()->after('banco');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tbl_pago_proveedor', function (Blueprint $table) {
            $columns = array_filter(['banco', 'numero_cuenta'], fn ($col) => Schema::hasColumn('tbl_pago_proveedor', $col));
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('tbl_proveedor', function (Blueprint $table) {
            $columns = array_filter(['banco', 'numero_cuenta'], fn ($col) => Schema::hasColumn('tbl_proveedor', $col));
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};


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
        Schema::table('tbl_pagos', function (Blueprint $table) {
            if (!Schema::hasColumn('tbl_pagos', 'nro_referencia_financiero')) {
                $table->string('nro_referencia_financiero')->nullable()->after('fecha_pago_financiero');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tbl_pagos', function (Blueprint $table) {
            if (Schema::hasColumn('tbl_pagos', 'nro_referencia_financiero')) {
                $table->dropColumn('nro_referencia_financiero');
            }
        });
    }
};


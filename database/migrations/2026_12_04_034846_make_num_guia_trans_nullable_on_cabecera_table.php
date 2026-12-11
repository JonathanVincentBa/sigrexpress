<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('cabecera', function (Blueprint $table) {
            $table->integer('num_guia_trans')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('cabecera')->whereNull('num_guia_trans')->exists()) {
            throw new RuntimeException('No se puede revertir la nulabilidad de cabecera.num_guia_trans mientras existan guías sin número de transportista.');
        }

        Schema::table('cabecera', function (Blueprint $table) {
            $table->integer('num_guia_trans')->nullable(false)->change();
        });
    }
};

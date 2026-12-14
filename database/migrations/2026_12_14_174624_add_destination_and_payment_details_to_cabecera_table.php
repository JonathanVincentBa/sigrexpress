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
        Schema::table('cabecera', function (Blueprint $table) {
            $table->foreignId('id_sucursal_destino')->nullable()->constrained('sucursal', 'id_sucursal');
            $table->string('banco', 100)->nullable();
            $table->string('numero_comprobante', 100)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cabecera', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_sucursal_destino');
            $table->dropColumn(['banco', 'numero_comprobante']);
        });
    }
};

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
        $supportsFullText = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::table('persona', function (Blueprint $table) use ($supportsFullText): void {
            $table->index(['tipo_persona', 'estado', 'nombre'], 'persona_client_name_idx');
            $table->index(['tipo_persona', 'estado', 'num_dni'], 'persona_client_dni_idx');

            if ($supportsFullText) {
                $table->fullText('nombre', 'persona_client_name_fulltext');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $supportsFullText = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::table('persona', function (Blueprint $table) use ($supportsFullText): void {
            if ($supportsFullText) {
                $table->dropFullText('persona_client_name_fulltext');
            }

            $table->dropIndex('persona_client_name_idx');
            $table->dropIndex('persona_client_dni_idx');
        });
    }
};

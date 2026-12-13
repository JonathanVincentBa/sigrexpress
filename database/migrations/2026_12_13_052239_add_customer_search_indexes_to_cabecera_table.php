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

        Schema::table('cabecera', function (Blueprint $table) use ($supportsFullText): void {
            $table->index('nom_remitente', 'cabecera_report_customer_idx');

            if ($supportsFullText) {
                $table->fullText('nom_remitente', 'cabecera_report_customer_fulltext');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $supportsFullText = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::table('cabecera', function (Blueprint $table) use ($supportsFullText): void {
            if ($supportsFullText) {
                $table->dropFullText('cabecera_report_customer_fulltext');
            }

            $table->dropIndex('cabecera_report_customer_idx');
        });
    }
};

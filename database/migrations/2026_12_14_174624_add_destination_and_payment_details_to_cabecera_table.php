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
        if (! Schema::hasColumn('cabecera', 'id_sucursal_destino')) {
            Schema::table('cabecera', function (Blueprint $table): void {
                $table->foreignId('id_sucursal_destino')->nullable()->constrained('sucursal', 'id_sucursal');
            });
        }

        $missingBank = ! Schema::hasColumn('cabecera', 'banco');
        $missingVoucher = ! Schema::hasColumn('cabecera', 'numero_comprobante');
        if (! $missingBank && ! $missingVoucher) {
            return;
        }

        $connection = Schema::getConnection();
        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $originalMode = (string) $connection->selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
            $migrationMode = implode(',', array_values(array_diff(explode(',', $originalMode), [
                'NO_ZERO_DATE', 'NO_ZERO_IN_DATE', 'STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES',
            ])));
            // The legacy table contains zero dates; a DDL copy must preserve them, not reject the migration.
            $connection->statement('SET SESSION sql_mode = ?', [$migrationMode]);
            try {
                $this->addPaymentColumns($missingBank, $missingVoucher);
            } finally {
                $connection->statement('SET SESSION sql_mode = ?', [$originalMode]);
            }

            return;
        }

        $this->addPaymentColumns($missingBank, $missingVoucher);
    }

    private function addPaymentColumns(bool $missingBank, bool $missingVoucher): void
    {
        Schema::table('cabecera', function (Blueprint $table) use ($missingBank, $missingVoucher): void {
            if ($missingBank) {
                $table->string('banco', 100)->nullable();
            }
            if ($missingVoucher) {
                $table->string('numero_comprobante', 100)->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasDestinationForeignKey = collect(Schema::getForeignKeys('cabecera'))
            ->contains(fn (array $key): bool => in_array('id_sucursal_destino', $key['columns'], true));
        if ($hasDestinationForeignKey) {
            Schema::table('cabecera', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('id_sucursal_destino');
            });
        }
        $columns = array_values(array_filter(['banco', 'numero_comprobante'], fn (string $column): bool => Schema::hasColumn('cabecera', $column)));
        if ($columns === []) {
            return;
        }
        Schema::table('cabecera', function (Blueprint $table) use ($columns): void {
            $table->dropColumn($columns);
        });
    }
};

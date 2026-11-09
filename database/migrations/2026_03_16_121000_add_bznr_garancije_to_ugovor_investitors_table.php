<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ugovor_investitors', function (Blueprint $table) {
            $columns = [
                'bznr' => 'ugovor_dokument_google_file_id',
                'otpad' => 'bznr',
                'bankarska_garancija' => 'otpad',
                'menica' => 'bankarska_garancija',
                'garancija_avans' => 'menica',
                'garancija_dobro_izvrsenje_posla' => 'garancija_avans',
                'garancija_garantni_rok' => 'garancija_dobro_izvrsenje_posla',
                'garancija_depozit' => 'garancija_garantni_rok',
            ];

            foreach ($columns as $columnName => $after) {
                if (Schema::hasColumn('ugovor_investitors', $columnName)) {
                    continue;
                }

                $column = $table->boolean($columnName)->default(false);
                if (Schema::hasColumn('ugovor_investitors', $after)) {
                    $column->after($after);
                }
            }
        });
    }

    public function down(): void
    {
        $columns = [
            'bznr',
            'otpad',
            'bankarska_garancija',
            'menica',
            'garancija_avans',
            'garancija_dobro_izvrsenje_posla',
            'garancija_garantni_rok',
            'garancija_depozit',
        ];
        $columns = array_values(array_filter(
            $columns,
            static fn (string $column): bool => Schema::hasColumn('ugovor_investitors', $column)
        ));

        if ($columns !== []) {
            Schema::table('ugovor_investitors', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};

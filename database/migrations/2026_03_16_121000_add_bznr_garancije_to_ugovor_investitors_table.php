<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ugovor_investitors', function (Blueprint $table) {
            $table->boolean('bznr')->default(false)->after('ugovor_dokument_google_file_id');
            $table->boolean('otpad')->default(false)->after('bznr');
            $table->boolean('bankarska_garancija')->default(false)->after('otpad');
            $table->boolean('menica')->default(false)->after('bankarska_garancija');
            $table->boolean('garancija_avans')->default(false)->after('menica');
            $table->boolean('garancija_dobro_izvrsenje_posla')->default(false)->after('garancija_avans');
            $table->boolean('garancija_garantni_rok')->default(false)->after('garancija_dobro_izvrsenje_posla');
            $table->boolean('garancija_depozit')->default(false)->after('garancija_garantni_rok');
        });
    }

    public function down(): void
    {
        Schema::table('ugovor_investitors', function (Blueprint $table) {
            $table->dropColumn([
                'bznr',
                'otpad',
                'bankarska_garancija',
                'menica',
                'garancija_avans',
                'garancija_dobro_izvrsenje_posla',
                'garancija_garantni_rok',
                'garancija_depozit',
            ]);
        });
    }
};


<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('ugovor_investitors', function (Blueprint $table) {
            $table->json('bank_garancije')->nullable()->after('poslovni_partner_id');
            $table->boolean('menica')->default(false)->after('bank_garancije');
            $table->unsignedSmallInteger('avans_procenat')->nullable()->after('menica');
            $table->unsignedInteger('privremena_situacija_dana')->nullable()->after('avans_procenat');
            $table->unsignedInteger('okoncana_situacija_dana')->nullable()->after('privremena_situacija_dana');
            $table->string('polisa_osiguranja')->nullable()->after('okoncana_situacija_dana');
            $table->string('bank_garancija_dokument_google_file_id')->nullable()->after('polisa_osiguranja');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('ugovor_investitors', function (Blueprint $table) {
            $table->dropColumn([
                'bank_garancije',
                'menica',
                'avans_procenat',
                'privremena_situacija_dana',
                'okoncana_situacija_dana',
                'polisa_osiguranja',
                'bank_garancija_dokument_google_file_id',
            ]);
        });
    }
};

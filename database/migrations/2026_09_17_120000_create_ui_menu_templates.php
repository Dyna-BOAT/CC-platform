<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ui_menu_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->boolean('is_enabled')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('menu_template_code', 40)->nullable()->after('is_active')->index();
        });

        DB::table('ui_menu_templates')->insert([
            [
                'code' => 'template_1',
                'name' => 'Template 1',
                'description' => 'Postojeći kontrolni panel i projektni meni.',
                'is_enabled' => true,
                'sort_order' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'level_2',
                'name' => 'Template 2',
                'description' => 'Levi bočni meni grupisan prema ulozi korisnika.',
                'is_enabled' => false,
                'sort_order' => 20,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('menu_template_code');
        });
        Schema::dropIfExists('ui_menu_templates');
    }
};

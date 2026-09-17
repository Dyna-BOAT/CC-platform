<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\PlatformLanguageController;
use App\Services\PlatformTranslationService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Lang;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PlatformTranslationCatalogTest extends TestCase
{
    public function test_serbian_catalog_is_valid_and_contains_stable_keys(): void
    {
        $catalog = app(PlatformTranslationService::class)->sourceCatalog();

        $this->assertSame('Kontrolni panel', $catalog['ui.dashboard']);
        $this->assertSame('Jezici i prevodi', $catalog['language.admin_title']);
        $this->assertSame('Dinamika izvođenja', $catalog['nav.execution_schedule']);
        $this->assertArrayHasKey('validation.required', $catalog);
    }

    public function test_all_catalog_keys_and_values_are_non_empty_strings(): void
    {
        $catalog = app(PlatformTranslationService::class)->sourceCatalog();

        $this->assertNotEmpty($catalog);
        foreach ($catalog as $key => $value) {
            $this->assertIsString($key);
            $this->assertIsString($value);
            $this->assertNotSame('', trim($key));
            $this->assertNotSame('', trim($value));
            $this->assertStringContainsString('.', $key);
        }
    }

    public function test_english_catalog_covers_every_serbian_key(): void
    {
        $serbian = app(PlatformTranslationService::class)->sourceCatalog();
        $english = json_decode(
            (string) file_get_contents(base_path('lang/en.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertSame([], array_diff_key($serbian, $english));
        $this->assertSame([], array_diff_key($english, $serbian));
        foreach ($english as $value) {
            $this->assertIsString($value);
            $this->assertNotSame('', trim($value));
        }
    }

    public function test_completed_english_excel_can_be_generated(): void
    {
        $response = (new PlatformLanguageController)->downloadEnglish(
            app(PlatformTranslationService::class)
        );
        $path = $response->getFile()->getPathname();

        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
            $this->assertSame('ključ', $sheet->getCell('A1')->getValue());
            $this->assertSame('srpski pojam', $sheet->getCell('B1')->getValue());
            $this->assertSame('prevod', $sheet->getCell('C1')->getValue());
            $this->assertGreaterThan(50, $sheet->getHighestRow());
        } finally {
            @unlink($path);
        }
    }

    public function test_semantic_english_lines_are_resolved_by_laravel_translator(): void
    {
        $english = json_decode(
            (string) file_get_contents(base_path('lang/en.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        Lang::addLines($english, 'en');
        App::setLocale('en');

        $this->assertSame('Activate', __('language.activate'));
        $this->assertSame('Dashboard', __('ui.dashboard'));
    }
}

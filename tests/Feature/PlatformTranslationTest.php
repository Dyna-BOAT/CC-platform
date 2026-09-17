<?php

namespace Tests\Feature;

use App\Models\PlatformLanguage;
use App\Models\PlatformTranslationImport;
use App\Models\User;
use App\Services\PlatformTranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlatformTranslationTest extends TestCase
{
    use RefreshDatabase;

    public function test_translation_version_can_be_published_activated_and_rolled_back(): void
    {
        $service = app(PlatformTranslationService::class);
        $service->syncSourceCatalog();

        $language = $service->publish('en', 'English', [
            'ui.dashboard' => 'Dashboard',
        ], 'english.xlsx', null);
        $firstImport = PlatformTranslationImport::where('platform_language_id', $language->id)->firstOrFail();
        $service->activate($language);

        $this->assertSame('en', $service->activeLanguage()?->code);
        $this->assertSame('Dashboard', $service->linesFor($language)['ui.dashboard']);

        $language = $service->publish('en', 'English', [
            'ui.dashboard' => 'Control panel',
        ], 'english-v2.xlsx', null);
        $this->assertSame(2, $language->current_version);

        $service->rollback($language, $firstImport);
        $this->assertSame(1, $language->fresh()->current_version);
        $this->assertSame('Dashboard', $service->linesFor($language->fresh())['ui.dashboard']);
    }

    public function test_admin_can_preview_and_publish_excel_translation(): void
    {
        Role::create(['name' => 'admin']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $file = $this->translationExcel([
            ['ui.dashboard', 'Kontrolni panel', 'Dashboard'],
        ]);

        $preview = $this->actingAs($admin)->post(route('admin.languages.preview'), [
            'name' => 'English',
            'code' => 'en',
            'file' => $file,
        ]);

        $preview->assertOk()->assertViewIs('admin.languages.preview');
        $token = $preview->viewData('token');
        $this->actingAs($admin)->post(route('admin.languages.publish'), ['token' => $token])
            ->assertRedirect(route('admin.languages.index'));

        $this->assertDatabaseHas('platform_languages', [
            'code' => 'en',
            'name' => 'English',
            'current_version' => 1,
        ]);
        $this->assertDatabaseHas('platform_translation_values', ['value' => 'Dashboard']);
    }

    public function test_non_admin_cannot_open_language_admin(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.languages.index'))->assertForbidden();
    }

    public function test_active_language_uses_serbian_for_missing_translation(): void
    {
        $service = app(PlatformTranslationService::class);
        $language = $service->publish('en', 'English', [
            'ui.dashboard' => 'Dashboard',
        ], 'english.xlsx', null);
        $service->activate($language);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Uputstva');
    }

    private function translationExcel(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(array_merge([['ključ', 'srpski pojam', 'prevod']], $rows));
        $path = tempnam(sys_get_temp_dir(), 'translation_test_').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile(
            $path,
            'translation.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }
}

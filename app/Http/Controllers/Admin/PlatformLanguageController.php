<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformLanguage;
use App\Models\PlatformTranslationImport;
use App\Services\PlatformTranslationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PlatformLanguageController extends Controller
{
    public function index(PlatformTranslationService $translations)
    {
        $translations->syncSourceCatalog();
        $languages = PlatformLanguage::with('imports')->orderByDesc('is_active')->orderBy('name')->get();
        $stats = $languages->mapWithKeys(fn ($language) => [
            $language->id => $translations->stats($language),
        ]);

        return view('admin.languages.index', compact('languages', 'stats'));
    }

    public function downloadTemplate(PlatformTranslationService $translations)
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Prevodi');
        $sheet->fromArray([['ključ', 'srpski pojam', 'prevod']], null, 'A1');

        $row = 2;
        foreach ($translations->sourceCatalog() as $key => $serbian) {
            $sheet->setCellValue('A'.$row, $key);
            $sheet->setCellValue('B'.$row, $serbian);
            $row++;
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:C'.max(2, $row - 1));
        $sheet->getColumnDimension('A')->setWidth(38);
        $sheet->getColumnDimension('B')->setWidth(55);
        $sheet->getColumnDimension('C')->setWidth(55);
        $sheet->getStyle('A1:C1')->getFont()->setBold(true);

        $path = tempnam(sys_get_temp_dir(), 'platform_prevodi_');
        if ($path === false) {
            abort(500, 'Nije moguće pripremiti Excel šablon.');
        }
        $xlsxPath = $path.'.xlsx';
        @unlink($path);
        (new Xlsx($spreadsheet))->save($xlsxPath);
        $spreadsheet->disconnectWorksheets();

        return response()->download($xlsxPath, 'srpski-pojmovi-prevod.xlsx')->deleteFileAfterSend(true);
    }

    public function downloadEnglish(PlatformTranslationService $translations)
    {
        $englishPath = base_path('lang/en.json');
        $english = is_file($englishPath)
            ? json_decode((string) file_get_contents($englishPath), true, 512, JSON_THROW_ON_ERROR)
            : [];

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('English');
        $sheet->fromArray([['ključ', 'srpski pojam', 'prevod']], null, 'A1');
        $row = 2;
        foreach ($translations->sourceCatalog() as $key => $serbian) {
            $sheet->setCellValue('A'.$row, $key);
            $sheet->setCellValue('B'.$row, $serbian);
            $sheet->setCellValue('C'.$row, (string) ($english[$key] ?? ''));
            $row++;
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:C'.max(2, $row - 1));
        $sheet->getColumnDimension('A')->setWidth(38);
        $sheet->getColumnDimension('B')->setWidth(55);
        $sheet->getColumnDimension('C')->setWidth(55);
        $sheet->getStyle('A1:C1')->getFont()->setBold(true);

        $path = tempnam(sys_get_temp_dir(), 'english_translation_');
        if ($path === false) {
            abort(500, 'Nije moguće pripremiti engleski Excel.');
        }
        $xlsxPath = $path.'.xlsx';
        @unlink($path);
        (new Xlsx($spreadsheet))->save($xlsxPath);
        $spreadsheet->disconnectWorksheets();

        return response()->download($xlsxPath, 'engleski-prevod-platforme.xlsx')->deleteFileAfterSend(true);
    }

    public function preview(Request $request, PlatformTranslationService $translations)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'regex:/^[a-zA-Z]{2,3}(?:[-_][a-zA-Z]{2})?$/', 'not_in:sr,sr-RS,sr_RS'],
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        $rows = $this->readExcel($request->file('file')->getRealPath());
        $source = $translations->sourceCatalog();
        $parsed = [];
        $errors = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $key = trim((string) ($row[0] ?? ''));
            $serbian = trim((string) ($row[1] ?? ''));
            $translated = trim((string) ($row[2] ?? ''));
            if ($key === '' && $serbian === '' && $translated === '') {
                continue;
            }
            if ($key === '' || ! array_key_exists($key, $source)) {
                $errors[] = "Red {$line}: nepoznat ili prazan ključ „{$key}”.";
                continue;
            }
            if (isset($parsed[$key])) {
                $errors[] = "Red {$line}: ključ „{$key}” je ponovljen.";
                continue;
            }
            if ($serbian !== '' && $serbian !== $source[$key]) {
                $errors[] = "Red {$line}: srpski pojam za „{$key}” je promenjen; preuzmite nov šablon.";
            }
            if ($translated !== '') {
                $parsed[$key] = $translated;
            }
        }
        if ($parsed === []) {
            $errors[] = 'Fajl nema nijedan popunjen prevod.';
        }

        $token = (string) Str::uuid();
        $stage = [
            'user_id' => auth()->id(),
            'name' => trim($data['name']),
            'code' => Str::lower(str_replace('_', '-', trim($data['code']))),
            'filename' => $request->file('file')->getClientOriginalName(),
            'translations' => $parsed,
            'errors' => $errors,
        ];
        Storage::disk('local')->put(
            'translation_staging/'.$token.'.json',
            json_encode($stage, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );
        session(['translation_stage_'.$token => true]);

        return view('admin.languages.preview', [
            'token' => $token,
            'stage' => $stage,
            'source' => $source,
            'missing' => array_diff_key($source, $parsed),
        ]);
    }

    public function publish(Request $request, PlatformTranslationService $translations)
    {
        $data = $request->validate(['token' => ['required', 'uuid']]);
        $path = 'translation_staging/'.$data['token'].'.json';
        abort_unless(session()->pull('translation_stage_'.$data['token']) && Storage::disk('local')->exists($path), 419);
        $stage = json_decode((string) Storage::disk('local')->get($path), true);
        Storage::disk('local')->delete($path);
        abort_unless(is_array($stage) && (int) ($stage['user_id'] ?? 0) === (int) auth()->id(), 403);
        if (($stage['errors'] ?? []) !== []) {
            return redirect()->route('admin.languages.index')->with('error', 'Prevod nije objavljen jer pregled sadrži greške.');
        }

        $language = $translations->publish(
            $stage['code'],
            $stage['name'],
            $stage['translations'],
            $stage['filename'] ?? null,
            auth()->id()
        );

        return redirect()->route('admin.languages.index')
            ->with('success', "Objavljen je prevod „{$language->name}” verzija {$language->current_version}.");
    }

    public function activate(PlatformLanguage $language, PlatformTranslationService $translations)
    {
        $translations->activate($language);

        return back()->with('success', "Aktivan jezik platforme je „{$language->name}”.");
    }

    public function rollback(
        PlatformLanguage $language,
        PlatformTranslationImport $import,
        PlatformTranslationService $translations
    ) {
        $translations->rollback($language, $import);

        return back()->with('success', "Jezik „{$language->name}” vraćen je na verziju {$import->version}.");
    }

    /**
     * @return list<array<int, mixed>>
     */
    private function readExcel(string $path): array
    {
        $spreadsheet = IOFactory::load($path);
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        $spreadsheet->disconnectWorksheets();
        if ($rows === []) {
            return [];
        }
        $header = array_map(fn ($value) => mb_strtolower(trim((string) $value)), array_shift($rows));
        if (($header[0] ?? '') !== 'ključ' || ($header[1] ?? '') !== 'srpski pojam' || ($header[2] ?? '') !== 'prevod') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'file' => 'Excel mora imati kolone: ključ, srpski pojam, prevod.',
            ]);
        }

        return array_values($rows);
    }
}

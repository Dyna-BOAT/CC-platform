<?php

use App\Http\Controllers\PlanPodugovaranjaController;
use App\Http\Controllers\OdobrenaPonudaPredmerKatController;
use App\Http\Controllers\Admin\KategorijeController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use App\Http\Controllers\Admin\UserRoleController;
use App\Http\Controllers\Admin\NotificationSubscriptionController;
use App\Http\Controllers\Admin\PlatformLanguageController;
use App\Http\Controllers\Admin\UiMenuTemplateController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\IfcModelController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\GoogleOAuthController;
use App\Http\Controllers\KontoController;
use App\Http\Controllers\FinanceController;
use App\Http\Middleware\CheckFinanceAccess;
use App\Http\Controllers\AlarmController;
use App\Http\Controllers\AnalizaPonudaController;
use App\Http\Controllers\AnexUgovorInvestitorController;
use App\Http\Controllers\CommunicationPlanController;
use App\Http\Controllers\ProjectCommunicationController;
use App\Http\Controllers\Dinamika\DinamikaIzvodjenjaController as DinamikaDinamikaIzvodjenjaController;
use App\Http\Controllers\DinamikaIzvodjenjaController;
use App\Http\Controllers\Document\CreateDriveStructureController;
use App\Http\Controllers\Document\CreateFolderController;
use App\Http\Controllers\Document\DeleteFileController;
use App\Http\Controllers\Document\FileController;
use App\Http\Controllers\Document\PoslovniPartneriController;
use App\Http\Controllers\Document\StructureController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\KategorijeRadovaController;
use App\Http\Controllers\NabavkeController;
use App\Http\Controllers\PlaceniMaterijaliController;
use App\Http\Controllers\Notification\NotificationController;
use App\Http\Controllers\PanelDocumentController;
use App\Http\Controllers\PlanNabavkaController;
use App\Http\Controllers\PlanUgovaranjaController;
use App\Http\Controllers\PlanUgovaranjaDocCheckController;
use App\Http\Controllers\ProjectIzlaznaBoqController;
use App\Http\Controllers\Ponude\ListaPonudaController;
use App\Http\Controllers\Ponude\PretragaPonudaController;
use App\Http\Controllers\PoslovniPartnerController;
use App\Http\Controllers\ProjectAccessController;
use App\Http\Controllers\FileProxyController;
use App\Http\Controllers\Role\UserRolesController;
use App\Http\Controllers\SituacijaUlaznaController;
use App\Http\Controllers\SituacijaIzlaznaController;
use App\Http\Controllers\TenderCommunicationController;
use App\Http\Controllers\TenderController;
use App\Http\Controllers\UgovorInvestitorController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ProjectDocumentationReportController;
use App\Http\Controllers\ProjectPonudeIzvestajController;
use App\Http\Controllers\ProjectWeeklyReportController;
use App\Http\Controllers\PredmerAiPrepareController;
use App\Http\Controllers\DirectorVoiceAssistantController;
use App\Http\Controllers\ProjectDeadlineAssistantController;
use App\Http\NabavkeController as HttpNabavkeController;

// Route::resource('projects', ProjectController::class);

// index je namerno na /lista-tendera (auth grupa) kao tenders.index — ne duplirati sa GET /tenders
Route::resource('tenders', TenderController::class)->except(['index']);
Route::delete('/tenders/{tender}/obrisi-sve', [TenderController::class, 'purge'])->name('tenders.purge');

//  Route::resource('lista-upita-ponuda', ListaPonudaController::class);

// Route::resource('projects.communication-plan', CommunicationPlanController::class);


// Route::get('/google/auth/{project}', [GoogleAuthController::class, 'redirect'])->name('google.auth');

Route::post('/google/auth/{project}', [GoogleAuthController::class, 'redirectTender'])->name('google.tender');

// Route::get('/google/callback/', [GoogleAuthController::class, 'callback'])->name('google.callback');

// Route::get('/google/redirect/{project}', [GoogleAuthController::class, 'redirect'])
//     ->name('google.redirect'); 
// Pokreće auth flow za Drive projekat
// Callback za Drive projekat

// Route::get('/google/callback', [GoogleAuthController::class, 'callback'])
//     ->name('google.callback'); 
// -----------------------
// GOOGLE DRIVE - TENDER
// -----------------------
// Route::get('/google/redirect-tender/{tender}', [GoogleAuthController::class, 'redirectTender'])
//     ->name('google.redirectTender'); // Pokreće auth flow za Drive tender

// Route::get('/google/callback-tender', [GoogleAuthController::class, 'callbackTender'])
//     ->name('google.callbackTender'); // Callback za Drive tender

// -----------------------
// GOOGLE GMAIL - USER
// -----------------------
// Route::get('/google/redirect-user', [GoogleAuthController::class, 'redirectUser'])
//     // ->middleware('auth')
//     ->name('google.redirectUser'); // Pokreće auth flow za Gmail korisnika

// Route::get('/google/callback-user', [GoogleAuthController::class, 'callbackUser'])
//     // ->middleware('auth')
//     ->name('google.callbackUser'); // Callback za Gmail korisnika
// Route::get('/google/callback-user', [GoogleAuthController::class, 'callbackUser'])
//     // ->middleware('auth')
//     ->name('google.callbackOut'); // Callback za Gmail korisnika

Route::middleware(['auth'])->group(function () {
    // Link koji korisnik klikne da poveže Gmail nalog
    Route::get('google/redirect-user', [GoogleOAuthController::class, 'redirect'])
        ->name('google.user');

    // Callback URI koji Google vraća posle autorizacije
    Route::get('google/callbackOut', [GoogleOAuthController::class, 'callback'])
        ->name('google.callbackUser');
});

Route::get('/admin/users/', [UserRoleController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('admin.users.index');

Route::post('/admin/users/{user}/roles', [UserRoleController::class, 'updateRoles'])
    ->name('admin.users.updateRoles');

Route::delete('/admin/users/{user}', [UserRoleController::class, 'destroy'])
    ->middleware(['auth', 'verified'])
    ->name('admin.users.destroy');

Route::post('/admin/roles/create', [UserRoleController::class, 'createRole'])
    ->middleware(['auth', 'verified'])
    ->name('admin.roles.create');

Route::put('/admin/roles/{role}', [UserRoleController::class, 'updateRole'])
    ->middleware(['auth', 'verified'])
    ->name('admin.roles.update');

Route::delete('/admin/roles/{role}', [UserRoleController::class, 'deleteRole'])
    ->middleware(['auth', 'verified'])
    ->name('admin.roles.delete');

Route::get('/admin/access-rules', [\App\Http\Controllers\Admin\AccessRulesController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('admin.access-rules.index');

Route::get('/admin/notifications/pregled', [NotificationController::class, 'others'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('admin.notifications.overview');

Route::get('/admin/notifications/subscriptions', [NotificationSubscriptionController::class, 'index'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('admin.notifications.subscriptions');

Route::post('/admin/notifications/subscriptions', [NotificationSubscriptionController::class, 'update'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('admin.notifications.subscriptions.update');

Route::middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->prefix('admin/languages')
    ->name('admin.languages.')
    ->group(function () {
        Route::get('/', [PlatformLanguageController::class, 'index'])->name('index');
        Route::get('/template', [PlatformLanguageController::class, 'downloadTemplate'])->name('template');
        Route::get('/english', [PlatformLanguageController::class, 'downloadEnglish'])->name('english');
        Route::post('/preview', [PlatformLanguageController::class, 'preview'])->name('preview');
        Route::post('/publish', [PlatformLanguageController::class, 'publish'])->name('publish');
        Route::post('/{language}/activate', [PlatformLanguageController::class, 'activate'])->name('activate');
        Route::post('/{language}/rollback/{import}', [PlatformLanguageController::class, 'rollback'])->name('rollback');
    });

Route::middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->prefix('admin/menu-templates')
    ->name('admin.menu-templates.')
    ->group(function () {
        Route::get('/', [UiMenuTemplateController::class, 'index'])->name('index');
        Route::put('/{template}', [UiMenuTemplateController::class, 'update'])->name('update');
    });

Route::middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->prefix('admin/company-brand')
    ->name('admin.company-brand.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\CompanyBrandController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Admin\CompanyBrandController::class, 'update'])->name('update');
        Route::post('/clear-logo', [\App\Http\Controllers\Admin\CompanyBrandController::class, 'clearLogo'])->name('clear-logo');
    });

// ----- Sabloni potpisa za mejlove (Dizajner / admin / Direktor) -----
Route::middleware(['auth'])->prefix('admin/email-signature-templates')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\EmailSignatureTemplateController::class, 'index'])
        ->name('admin.email-signatures.index');
    Route::get('/create', [\App\Http\Controllers\Admin\EmailSignatureTemplateController::class, 'create'])
        ->name('admin.email-signatures.create');
    Route::post('/', [\App\Http\Controllers\Admin\EmailSignatureTemplateController::class, 'store'])
        ->name('admin.email-signatures.store');
    Route::get('/{template}/edit', [\App\Http\Controllers\Admin\EmailSignatureTemplateController::class, 'edit'])
        ->name('admin.email-signatures.edit');
    Route::put('/{template}', [\App\Http\Controllers\Admin\EmailSignatureTemplateController::class, 'update'])
        ->name('admin.email-signatures.update');
    Route::post('/{template}/activate', [\App\Http\Controllers\Admin\EmailSignatureTemplateController::class, 'activate'])
        ->name('admin.email-signatures.activate');
    Route::post('/deactivate-all', [\App\Http\Controllers\Admin\EmailSignatureTemplateController::class, 'deactivateAll'])
        ->name('admin.email-signatures.deactivateAll');
    Route::delete('/{template}', [\App\Http\Controllers\Admin\EmailSignatureTemplateController::class, 'destroy'])
        ->name('admin.email-signatures.destroy');
});

Route::get('/dashboard', function () {
    $projects = \App\Models\Project::query()
        ->where('status', 'aktivan')
        ->orderBy('name')
        ->get(['id', 'name', 'zavodni_broj']);

    return view('dashboard', compact('projects'));
})->middleware(['auth', 'verified'])->name('dashboard');

Route::get('/rokovi-projekata', [\App\Http\Controllers\DirectorDeadlineController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('director.deadlines');

Route::middleware(['auth', 'verified'])->prefix('e-sastanak-zapisnik')->group(function () {
    Route::get('/', [\App\Http\Controllers\MeetingZapisnikController::class, 'index'])
        ->name('meeting.zapisnik.index');
    Route::post('/', [\App\Http\Controllers\MeetingZapisnikController::class, 'create'])
        ->name('meeting.zapisnik.create');
    Route::post('/manual-word', [\App\Http\Controllers\MeetingZapisnikController::class, 'storeManualWord'])
        ->name('meeting.zapisnik.manual-word.store');
    Route::get('/{zapisnik}', [\App\Http\Controllers\MeetingZapisnikController::class, 'show'])
        ->name('meeting.zapisnik.show');
    Route::post('/{zapisnik}/audio', [\App\Http\Controllers\MeetingZapisnikController::class, 'uploadAudio'])
        ->name('meeting.zapisnik.audio');
    Route::post('/{zapisnik}/audio/retry', [\App\Http\Controllers\MeetingZapisnikController::class, 'retryAudio'])
        ->name('meeting.zapisnik.audio.retry');
    Route::get('/{zapisnik}/whisper-status', [\App\Http\Controllers\MeetingZapisnikController::class, 'whisperStatus'])
        ->name('meeting.zapisnik.whisper-status');
    Route::post('/{zapisnik}/format', [\App\Http\Controllers\MeetingZapisnikController::class, 'saveFormat'])
        ->name('meeting.zapisnik.format');
    Route::post('/{zapisnik}/ai-format', [\App\Http\Controllers\MeetingZapisnikController::class, 'aiFormat'])
        ->name('meeting.zapisnik.ai-format');
    Route::get('/{zapisnik}/ai-status', [\App\Http\Controllers\MeetingZapisnikController::class, 'aiStatus'])
        ->name('meeting.zapisnik.ai-status');
    Route::post('/{zapisnik}/attachments', [\App\Http\Controllers\MeetingZapisnikController::class, 'uploadAttachments'])
        ->name('meeting.zapisnik.attachments');
    Route::post('/{zapisnik}/attachments/remove', [\App\Http\Controllers\MeetingZapisnikController::class, 'removeAttachment'])
        ->name('meeting.zapisnik.attachments.remove');
    Route::post('/{zapisnik}/ready', [\App\Http\Controllers\MeetingZapisnikController::class, 'markReady'])
        ->name('meeting.zapisnik.ready');
    Route::get('/{zapisnik}/dokument', [\App\Http\Controllers\MeetingZapisnikController::class, 'document'])
        ->name('meeting.zapisnik.document');
    Route::get('/{zapisnik}/export', [\App\Http\Controllers\MeetingZapisnikController::class, 'export'])
        ->name('meeting.zapisnik.export');
    Route::get('/{zapisnik}/manual-word', [\App\Http\Controllers\MeetingZapisnikController::class, 'downloadManualWord'])
        ->name('meeting.zapisnik.manual-word.download');
    Route::delete('/{zapisnik}', [\App\Http\Controllers\MeetingZapisnikController::class, 'destroy'])
        ->name('meeting.zapisnik.destroy');
});

Route::post('/obavestenja/email', [\App\Http\Controllers\EmailNotificationController::class, 'send'])
    ->middleware(['auth', 'verified'])
    ->name('notifications.email.send');

Route::get('/ai', [\App\Http\Controllers\Ai\AiDashboardController::class, 'index'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.dashboard');

Route::post('/ai/documents', [\App\Http\Controllers\Ai\AiDocumentController::class, 'store'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.documents.store');

Route::get('/ai/normativi', [\App\Http\Controllers\Ai\NormativDocumentController::class, 'index'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.normativi.index');
Route::post('/ai/normativi', [\App\Http\Controllers\Ai\NormativDocumentController::class, 'store'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.normativi.store');
Route::post('/ai/normativi/{normativ}/retry', [\App\Http\Controllers\Ai\NormativDocumentController::class, 'retry'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.normativi.retry');
Route::get('/ai/normativi/{normativ}/pdf', [\App\Http\Controllers\Ai\NormativDocumentController::class, 'show'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.normativi.show');
Route::get('/ai/normativi/{normativ}/download', [\App\Http\Controllers\Ai\NormativDocumentController::class, 'download'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.normativi.download');

Route::post('/ai/web-domains', [\App\Http\Controllers\Ai\AiWebSourceController::class, 'storeDomain'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.web-domains.store');
Route::delete('/ai/web-domains/{domain}', [\App\Http\Controllers\Ai\AiWebSourceController::class, 'destroyDomain'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.web-domains.destroy');
Route::post('/ai/web-sources', [\App\Http\Controllers\Ai\AiWebSourceController::class, 'storeSource'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.web-sources.store');
Route::delete('/ai/web-sources/{source}', [\App\Http\Controllers\Ai\AiWebSourceController::class, 'destroySource'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.web-sources.destroy');
Route::post('/ai/web-sources/{source}/refresh', [\App\Http\Controllers\Ai\AiWebSourceController::class, 'refreshSource'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.web-sources.refresh');
Route::post('/ai/web-sources/refresh-all', [\App\Http\Controllers\Ai\AiWebSourceController::class, 'refreshAll'])
    ->middleware(['auth', 'verified', 'role:admin|superadmin'])
    ->name('ai.web-sources.refresh-all');

Route::get('/prezentacija/assets/{filename}', function (string $filename) {
    $path = base_path('docs/prezentacija-collision-clean/assets/'.$filename);
    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('filename', '[A-Za-z0-9._-]+')->name('prezentacija.asset');

Route::get('/prezentacija', function () {
    $path = base_path('docs/prezentacija-collision-clean/index.html');
    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-cache, must-revalidate',
    ]);
})->name('prezentacija');

Route::get('/uputstvo/organizacija-dokumentacije', function () {
    $disk = Storage::disk('public');
    $base = 'sabloniIzvodjenje';

    // Files directly under sabloniIzvodjenje
    $rootFiles = collect($disk->files($base))->map(function ($path) use ($base) {
        $relative = ltrim(str_replace($base . '/', '', $path), '/');
        return [
            'name' => basename($path),
            'relative' => $relative,
        ];
    })->values()->all();

    // Group files by immediate subdirectory
    $groupedFiles = [];
    foreach ($disk->directories($base) as $dir) {
        $sub = basename($dir);
        $files = collect($disk->files($dir))->map(function ($path) use ($base) {
            $relative = ltrim(str_replace($base . '/', '', $path), '/');
            return [
                'name' => basename($path),
                'relative' => $relative,
            ];
        })->values()->all();

        $groupedFiles[$sub] = $files;
    }

    return view('uputstvo.organizacija-dokumentacije', compact('rootFiles', 'groupedFiles'));
})->middleware(['auth'])->name('uputstvo.organizacija-dokumentacije');

Route::get('/uputstva', function () {
    return view('uputstvo.index');
})->middleware(['auth'])->name('uputstvo.index');

Route::get('/uputstvo/cuvanje-slika-albuma', function () {
    return view('uputstvo.cuvanje-slika-albuma');
})->middleware(['auth', 'verified', 'role:admin|superadmin'])->name('uputstvo.cuvanje-slika-albuma');

Route::redirect('/uputstvo', '/uputstva');

// Serve templates with forced download headers from storage/public/sabloniIzvodjenje
Route::get('/uputstvo/template/download/{path}', function ($path) {
    $path = rawurldecode($path);
    $disk = Storage::disk('public');
    $full = 'sabloniIzvodjenje/' . $path;
    if (! $disk->exists($full)) {
        abort(404);
    }

    return $disk->download($full, basename($path));
})->where('path', '.*')->middleware('auth')->name('uputstvo.template.download');

Route::get('/uputstvo/import-dinamike', function () {
    return view('uputstvo.import-dinamike');
})->middleware(['auth'])->name('uputstvo.import-dinamike');

Route::get('/uputstvo/import-poslovnih-partnera', function () {
    return view('uputstvo.import-poslovnih-partnera');
})->middleware(['auth'])->name('uputstvo.import-poslovnih-partnera');

Route::get('/uputstvo/kreiranje-kategorija', function () {
    return view('uputstvo.kreiranje-kategorija');
})->middleware(['auth'])->name('uputstvo.kreiranje-kategorija');

Route::get('/uputstvo/plan-ugovaranja', function () {
    return view('uputstvo.plan-ugovaranja');
})->middleware(['auth'])->name('uputstvo.plan-ugovaranja');

Route::get('/uputstvo/realizacija-predmer-analiza-ugovor', function () {
    return view('uputstvo.realizacija-predmer-analiza-ugovor');
})->middleware(['auth'])->name('uputstvo.realizacija-predmer-analiza-ugovor');

Route::get('/uputstvo/pracenje-kolicina-gantt', function () {
    return view('uputstvo.pracenje-kolicina-gantt');
})->middleware(['auth'])->name('uputstvo.pracenje-kolicina-gantt');

Route::get('/uputstvo/obavestenja', function () {
    return view('uputstvo.obavestenja');
})->middleware(['auth'])->name('uputstvo.obavestenja');

Route::get('/uputstvo/tenderski-proces', function () {
    return view('uputstvo.tenderski-proces');
})->middleware(['auth'])->name('uputstvo.tenderski-proces');

Route::get('/uputstvo/tender-evidencija', function () {
    return view('uputstvo.tender-evidencija');
})->middleware(['auth'])->name('uputstvo.tender-evidencija');

Route::get('/uputstvo/komunikacija-mail', function () {
    return view('uputstvo.komunikacija-mail');
})->middleware(['auth'])->name('uputstvo.komunikacija-mail');

Route::get('/uputstvo/pravljenje-fakture', function () {
    return view('uputstvo.pravljenje-fakture');
})->middleware(['auth'])->name('uputstvo.pravljenje-fakture');

Route::get('/uputstvo/izlazni-racuni', function () {
    return view('uputstvo.izlazni-racuni');
})->middleware(['auth'])->name('uputstvo.izlazni-racuni');

Route::get('/uputstvo/zapisnik-sastanka', function () {
    return view('uputstvo.zapisnik-sastanka');
})->middleware(['auth'])->name('uputstvo.zapisnik-sastanka');

Route::get('/uputstvo/zapisnik-sastanka-aplikacija', function () {
    return view('uputstvo.zapisnik-sastanka-aplikacija');
})->middleware(['auth'])->name('uputstvo.zapisnik-sastanka-aplikacija');

Route::get('/uputstvo/pracenje-ponuda', function () {
    return view('uputstvo.pracenje-ponuda');
})->middleware(['auth'])->name('uputstvo.pracenje-ponuda');

Route::get('/uputstvo/analiza-ponuda-poredjenje', function () {
    return view('uputstvo.analiza-ponuda-poredjenje');
})->middleware(['auth'])->name('uputstvo.analiza-ponuda-poredjenje');

Route::get('/uputstvo/analiza-ponuda', function () {
    return view('uputstvo.analiza-ponuda-stampa');
})->middleware(['auth'])->name('uputstvo.analiza-ponuda-stampa');

Route::get('/uputstvo/slanje-upita-ponudu', function () {
    return view('uputstvo.slanje-upita-ponudu');
})->middleware(['auth'])->name('uputstvo.slanje-upita-ponudu');

Route::get('/', function () {
    return view('welcome');
});

// Public route serving the Politika korišćenja Blade view
Route::get('/politika-koriscenja', function () {
    return view('politika_koriscenja');
})->name('politika.koriscenja');

// Privatnost (Privacy) page
Route::get('/privatnost', function () {
    return view('privatnost');
})->name('privatnost');

// Uslovi korišćenja (Terms) page
Route::get('/uslovi', function () {
    return view('uslovi');
})->name('uslovi');
Route::middleware('auth')->group(function () {
    // Ugovori sa investitorom — Pravnik, admin/superadmin, Direktor, Izvršni direktor
    Route::middleware('ugovor_investitor')->group(function () {
        Route::get('ugovor-investitor/lista/{projectID}', [UgovorInvestitorController::class, 'lista'])->name('ugovor-investitor.lista');
        Route::get('ugovor-investitor/create/{projectID}', [UgovorInvestitorController::class, 'create'])->name('ugovor-investitor.create');
        Route::get('ugovor-investitor/{projectID}/edit/{ugovorId}', [UgovorInvestitorController::class, 'edit'])->name('ugovor-investitor.edit');
        Route::post('ugovor-investitor/{projectID}/extract-rekapitulacija/{ugovorId?}', [UgovorInvestitorController::class, 'extractRekapitulacija'])
            ->name('ugovor-investitor.extract-rekapitulacija');
        Route::post('ugovor-investitor/{projectID}/{ugovorId?}', [UgovorInvestitorController::class, 'update'])->name('ugovor-investitor.update');
        Route::delete('ugovor-investitor/{projectID}/{ugovorId}', [UgovorInvestitorController::class, 'delete'])->name('ugovor-investitor.delete');
        Route::get('ugovor-investitor/{projectID}/aneksi/{ugovorId}', [UgovorInvestitorController::class, 'aneksi'])->name('ugovor-investitor.aneksi');
        Route::get('ugovor-investitor/{projectID}', [UgovorInvestitorController::class, 'index'])->name('ugovor-investitor');

        Route::get('/anex-ugovor-investitor/{projectId}/create', [AnexUgovorInvestitorController::class, 'create'])->name('anex-ugovor-investitor.create');
        Route::get('/anex-ugovor-investitor/{projectId}/edit/{anex}', [AnexUgovorInvestitorController::class, 'edit'])->name('anex-ugovor-investitor.edit');
        Route::get('/anex-ugovor-investitor/{projectId}', [AnexUgovorInvestitorController::class, 'create'])->name('anex-ugovor-investitor');
        Route::post('/anex-ugovor-investitor-post', [AnexUgovorInvestitorController::class, 'update'])->name('anex-ugovor-investitor.update');
    });

    Route::get('plan-nabavka/project/{project}', [PlanNabavkaController::class, 'showByProject'])->name('plan-nabavka.project.show');
    Route::get('plan-nabavka/{project}/template', [PlanNabavkaController::class, 'downloadTemplate'])->name('plan-nabavka.template.download');
    Route::post('plan-nabavka/{project}/import', [PlanNabavkaController::class, 'import'])->name('plan-nabavka.import');
    Route::post('plan-nabavka/{project}/generate-from-dinamika-predmer', [PlanNabavkaController::class, 'generateFromDinamikaPredmer'])
        ->name('plan-nabavka.generate-from-dinamika-predmer');
    Route::post('plan-nabavka/{project}/manual-version', [PlanNabavkaController::class, 'createManualVersion'])
        ->name('plan-nabavka.manual-version');
    Route::post('plan-nabavka/{project}', [PlanNabavkaController::class, 'update'])->name('plan_nabavkas.update');
    Route::post('plan-nabavka/{project}/confirm-version/{verzija}', [PlanNabavkaController::class, 'confirmVersion'])
        ->name('plan-nabavka.confirmVersion');

    Route::get('nabavke/nalog', [HttpNabavkeController::class, 'nalogForm'])
        ->name('nabavke.nalog.form');

    Route::post('nabavke/nalog/export', [HttpNabavkeController::class, 'exportNalog'])
        ->name('nabavke.nalog.export');
    
    // Search page for all nalog entries
    Route::get('nabavke/nalozi', [HttpNabavkeController::class, 'nalozi'])
        ->name('nabavke.nalozi');
    
    // Store invoice (račun) for a nalog
    Route::post('nabavke/nalog/{nalog}/racun', [HttpNabavkeController::class, 'storeRacun'])
        ->name('nabavke.nalog.racun.store');

    // Update nalog status (no invoice)
    Route::patch('nabavke/nalog/{nalog}/status', [HttpNabavkeController::class, 'updateStatus'])
        ->name('nabavke.nalog.status.update');

    Route::delete('nabavke/nalog/{nalog}', [HttpNabavkeController::class, 'destroyNalog'])
        ->name('nabavke.nalog.destroy');

    Route::post('nabavke/nalog/{nalog}/otpremnica', [HttpNabavkeController::class, 'storeOtpremnica'])
        ->name('nabavke.nalog.otpremnica.store');
    Route::post('nabavke/nalog/{nalog}/signed', [HttpNabavkeController::class, 'storeSignedNalog'])
        ->name('nabavke.nalog.signed.store');
    Route::patch('nabavke/nalog-item/{item}', [HttpNabavkeController::class, 'updateNalogItem'])
        ->name('nabavke.nalog-item.update');
    Route::post('nabavke/nalog-item/{item}/note', [HttpNabavkeController::class, 'updateNalogItemNote'])
        ->name('nabavke.nalog-item.note');
    Route::post('nabavke/otpremnica/{otpremnica}/replace', [HttpNabavkeController::class, 'replaceOtpremnica'])
        ->name('nabavke.otpremnica.replace');
    Route::delete('nabavke/otpremnica/{otpremnica}', [HttpNabavkeController::class, 'destroyOtpremnica'])
        ->name('nabavke.otpremnica.destroy');

    // Route::put('plan-nabavka/{project}', [PlanNabavkaController::class, 'update'])->name('plan-nabavkas.update');
    // AJAX endpoint to fetch minimal items for first tab
    Route::get('plan-nabavka/{project}/items', [PlanNabavkaController::class, 'items'])->name('plan-nabavka.items');
    Route::post('plan-nabavka/{plan}/approve', [PlanNabavkaController::class, 'approve'])->name('plan-nabavka.approve');
    Route::delete('plan-nabavka/{plan}', [PlanNabavkaController::class, 'destroy'])
        ->name('plan-nabavka.destroy');
    Route::post('plan-nabavka/item/{plan}', [PlanNabavkaController::class, 'updateItem'])
        ->name('plan-nabavka.item.update');
    Route::post('plan-nabavka/item/{plan}/otpremnica', [PlanNabavkaController::class, 'storePlanOtpremnica'])
        ->name('plan-nabavka.otpremnica.store');
    Route::post('plan-nabavka/otpremnice/{planNabavkaOtpremnica}/replace', [PlanNabavkaController::class, 'replacePlanOtpremnica'])
        ->name('plan-nabavka.otpremnica.replace');
    Route::delete('plan-nabavka/otpremnice/{planNabavkaOtpremnica}', [PlanNabavkaController::class, 'destroyPlanOtpremnica'])
        ->name('plan-nabavka.otpremnica.destroy');

    Route::post('tenderski-tim/{tenderId}', [CommunicationPlanController::class, 'store'])->name('tenderski-tim.store');
    Route::put('tenderski-tim/{tenderId}', [CommunicationPlanController::class, 'store'])->name('tenderski-tim.update');
    // Explicit nested routes for updating and deleting communication plan entries (authenticated)
    Route::put('/projects/{project}/communication-plan/{communication_plan}', [CommunicationPlanController::class, 'update'])
        ->name('projects.communication-plan.update');

    Route::delete('/projects/{project}/communication-plan/{communication_plan}', [CommunicationPlanController::class, 'destroy'])
        ->name('projects.communication-plan.destroy');
    Route::get('/projects/{project}/communication-plan/partneri', [TenderCommunicationController::class, 'searchProjectPartners'])
        ->name('projects.communication-plan.partners');
    Route::post('/projects/{project}/communication-plan/partner-kontakt', [TenderCommunicationController::class, 'storeProjectPartnerContact'])
        ->name('projects.communication-plan.partner-contact');
    Route::get('/tenders/{tender}/komunikacija', [TenderCommunicationController::class, 'show'])
        ->name('tenders.communication');
    Route::get('/tenders/{tender}/komunikacija/partneri', [TenderCommunicationController::class, 'searchPartners'])
        ->name('tenders.communication.partners');
    Route::post('/tenders/{tender}/komunikacija/partner-kontakt', [TenderCommunicationController::class, 'storePartnerContact'])
        ->name('tenders.communication.partner-contact');
    Route::post('/tenders/{tender}/komunikacija/posalji', [TenderCommunicationController::class, 'send'])
        ->name('tenders.communication.send');
    Route::post('/tenders/{tender}/komunikacija/{list}/{mail}/odobri', [TenderCommunicationController::class, 'approve'])
        ->name('tenders.communication.approve');

    Route::resource('plan-ugovaranja', PlanUgovaranjaController::class);

    Route::get('/roles', [UserRolesController::class, 'index'])->name('roles.index');

    Route::put('/user-role/{role}', [UserRolesController::class, 'update'])->name('role.update');

    Route::post('/create-folder', [CreateFolderController::class, 'createFolder'])->name('create.folder');

    Route::post('/delete-folder', [CreateFolderController::class, 'deleteFolder'])->name('delete.folder');
    Route::post('/rename-folder', [CreateFolderController::class, 'renameFolder'])->name('rename.folder');

    Route::post('/delete-fIle', [DeleteFileController::class, 'deleteFile'])->name('delete.file');

    Route::get('/structura-control', [StructureController::class, 'index'])->name('structure');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');

    Route::get('/moji-albumi', [\App\Http\Controllers\UserPhotoAlbumController::class, 'index'])
        ->name('user-photos.index');
    Route::post('/moji-albumi', [\App\Http\Controllers\UserPhotoAlbumController::class, 'start'])
        ->name('user-photos.start');
    Route::get('/moji-albumi/sesija', [\App\Http\Controllers\UserPhotoAlbumController::class, 'poll'])
        ->name('user-photos.poll');
    Route::get('/moji-albumi/{album}', [\App\Http\Controllers\UserPhotoAlbumController::class, 'show'])
        ->name('user-photos.show');
    Route::post('/moji-albumi/{album}/dodaj', [\App\Http\Controllers\UserPhotoAlbumController::class, 'add'])
        ->name('user-photos.add');
    Route::delete('/moji-albumi/{album}', [\App\Http\Controllers\UserPhotoAlbumController::class, 'destroy'])
        ->name('user-photos.destroy');
    Route::get('/moji-albumi/{album}/slike/{photo}', [\App\Http\Controllers\UserPhotoAlbumController::class, 'image'])
        ->name('user-photos.image');
    Route::post('/moji-albumi/{album}/slike/{photo}/prilog', [\App\Http\Controllers\UserPhotoAlbumController::class, 'attach'])
        ->name('user-photos.prilog');

    Route::get('/plan-ugovaranja-projekta/{project}', [PlanUgovaranjaController::class, 'index'])->name('plan-ugovaranja-projekta');

    // Čekiranje parametara pre predloga ugovora
    Route::get('/plan-ugovaranja-projekta/{project}/plan/{plan}/doc-check', [PlanUgovaranjaDocCheckController::class, 'show'])
        ->name('plan-ugovaranja.doc-check.show');
    Route::post('/plan-ugovaranja-projekta/{project}/plan/{plan}/doc-check', [PlanUgovaranjaDocCheckController::class, 'confirm'])
        ->name('plan-ugovaranja.doc-check.confirm');

    // Uvoz predmera/predračuna iz prihvaćene izlazne ponude
    Route::get('/projekat/{project}/izlazna-boq', [ProjectIzlaznaBoqController::class, 'status'])
        ->name('project.izlazna-boq.status');
    Route::post('/projekat/{project}/izlazna-boq/import', [ProjectIzlaznaBoqController::class, 'import'])
        ->name('project.izlazna-boq.import');

    // Plan Ugovaranja Timeline History
    Route::get('/plan-ugovaranja/{plan}/timeline-history', [PlanUgovaranjaController::class, 'timelineHistory'])->name('plan-ugovaranja.timeline-history');

    // Plan Ugovaranja Gantt View
    Route::get('/plan-ugovaranja-gantt/{project}', [PlanUgovaranjaController::class, 'ganttView'])->name('plan-ugovaranja.gantt-view');
    Route::post('/plan-ugovaranja-gantt/{project}/dinamika/{dinamika}/akvizacioni-trosak', [PlanUgovaranjaController::class, 'toggleAkvizacioniTrosak'])
        ->name('plan-ugovaranja.gantt-akvizacioni.toggle');
    Route::post('/plan-ugovaranja-gantt/{project}/gk-kolicina', [PlanUgovaranjaController::class, 'storeGkKolicina'])
        ->name('plan-ugovaranja.gantt-gk-kolicina.store');
    Route::post('/plan-ugovaranja-gantt/{project}/gk-kolicina/import-odobrena-ponuda', [PlanUgovaranjaController::class, 'importGkKolicinaFromOdobrenaPonuda'])
        ->middleware(\App\Http\Middleware\BlockTenderCommercialAccess::class)
        ->name('plan-ugovaranja.gantt-gk-kolicina.import-odobrena');
    Route::post('/plan-ugovaranja-gantt/{project}/gk-kolicina/pdf-boq/extract', [PlanUgovaranjaController::class, 'extractGkPdfBoqDraft'])
        ->name('plan-ugovaranja.gantt-gk-kolicina.pdf-boq.extract');
    Route::post('/plan-ugovaranja-gantt/{project}/gk-kolicina/pdf-boq/confirm', [PlanUgovaranjaController::class, 'confirmGkPdfBoqDraft'])
        ->name('plan-ugovaranja.gantt-gk-kolicina.pdf-boq.confirm');
    Route::put('/plan-ugovaranja-gantt/{project}/gk-kolicina/{kolicina}/realizacija', [PlanUgovaranjaController::class, 'storeGkKolicinaRealizacija'])
        ->name('plan-ugovaranja.gantt-gk-kolicina.realizacija');
    Route::post('/plan-ugovaranja-gantt/{project}/gk-kolicina/{kolicina}/zatvori', [PlanUgovaranjaController::class, 'toggleGkKolicinaZatvorena'])
        ->name('plan-ugovaranja.gantt-gk-kolicina.zatvori');
    Route::delete('/plan-ugovaranja-gantt/{project}/gk-kolicina/{kolicina}', [PlanUgovaranjaController::class, 'destroyGkKolicina'])
        ->name('plan-ugovaranja.gantt-gk-kolicina.destroy');

    // Plan Ugovaranja Analiza Pokrivanja - samo za određene role
    Route::get('/plan-ugovaranja-analiza/{project}', [PlanUgovaranjaController::class, 'analizaPokrivanja'])
        ->name('plan-ugovaranja.analiza-pokrivanja')
        ->middleware('role:Koordinator projekta|Direktor|Izvršni direktor|admin');

    // Plan Ugovaranja Document Management
    Route::post('/plan-ugovaranja/{plan}/upload-document', [PlanUgovaranjaController::class, 'uploadDocument'])->name('plan-ugovaranja.upload-document');
    Route::get('/plan-ugovaranja/document/{file}/download', [PlanUgovaranjaController::class, 'downloadDocument'])->name('plan-ugovaranja.download-document');
    Route::delete('/plan-ugovaranja/document/{file}', [PlanUgovaranjaController::class, 'deleteDocument'])->name('plan-ugovaranja.delete-document');

    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/menu-template', [ProfileController::class, 'updateMenuTemplate'])->name('profile.menu-template');

    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');


    Route::get('/project/izabrani-partneri/{project}', [PoslovniPartneriController::class, 'index'])
        ->name('projects.izabrani-partneri.index');

    Route::post('/izabrani-izvodjaci/export', [PoslovniPartneriController::class, 'izabraniIzvodjaciExport'])
        ->name('izabrani-izvodjaci.export');

    Route::post('/plan-ugovaranja/export/', [PlanUgovaranjaController::class, 'planUgovaranjaExport'])
        ->name('plan-ugovaranja.export');

    // Route::delete('/plan-ugovaranja/{project}/{stavka}', [PlanUgovaranjaController::class, 'deleteStavka'])->name('plan-ugovaranja.deleteStavka'); Route::get('/plan-ugovaranja/template', [PlanUgovaranjaController::class, 'downloadTemplate'])
    //     ->name('plan-ugovaranja.deleteStavka');

    Route::patch('/plan-ugovaranja/document/{file}/currency', [PlanUgovaranjaController::class, 'updateDocumentCurrency'])->name('plan-ugovaranja.update-document-currency');
    Route::get('/plan-ugovaranja/{plan}/dinamika', [PlanUgovaranjaController::class, 'showDinamika'])
        ->name('plan-ugovaranja.show-dinamika');
    Route::delete('/plan-ugovaranja/{plan}/dinamika/{dinamika}', [PlanUgovaranjaController::class, 'unlinkDinamika'])
        ->name('plan-ugovaranja.unlink-dinamika');
    Route::patch('/plan-ugovaranja/{plan}/kategorije', [PlanUgovaranjaController::class, 'updatePlanKategorije'])
        ->name('plan-ugovaranja.update-kategorije');
    Route::patch('/plan-ugovaranja/{plan}/dinamika/{dinamika}/kategorije', [PlanUgovaranjaController::class, 'updateDinamikaKategorije'])
        ->name('plan-ugovaranja.update-dinamika-kategorije');

    // Plan podugovaranja + odobrena ponuda / dinamika (samo ulogovani)
    Route::post('projects/{project}/plan-podugovaranja/upload', [PlanPodugovaranjaController::class, 'upload'])->name('plan.podugovaranja.upload');
    Route::post('projects/{project}/plan-podugovaranja/ugovor/{ugovor}/update', [PlanPodugovaranjaController::class, 'updateUgovor'])->name('plan.podugovaranja.ugovor.update');
    Route::delete('projects/{project}/plan-podugovaranja/ugovor/{ugovor}', [PlanPodugovaranjaController::class, 'deleteUgovor'])->name('plan.podugovaranja.ugovor.delete');
    Route::post('projects/{project}/plan-podugovaranja/tag', [PlanPodugovaranjaController::class, 'tag'])->name('plan.podugovaranja.tag');
    Route::post('projects/{project}/plan-podugovaranja/link-odobrena', [PlanPodugovaranjaController::class, 'linkOdobrenaPonuda'])->name('plan.podugovaranja.linkOdobrena');
    Route::get('projects/{project}/azuriranje-ugovaranja', [PlanPodugovaranjaController::class, 'index'])->name('plan.podugovaranja.index');
    Route::get('projects/{project}/azuriranje-ugovaranja/export', [PlanPodugovaranjaController::class, 'exportAzuriranjeUgovaranja'])->name('plan.podugovaranja.azuriranje.export');
    Route::get('projects/{project}/plan-podugovaranja', [PlanPodugovaranjaController::class, 'planPoFazama'])->name('plan.podugovaranja.plan');
    Route::get('projects/{project}/plan-podugovaranja/export', [PlanPodugovaranjaController::class, 'exportPodugovaranje'])->name('plan.podugovaranja.export');
    Route::post('projects/{project}/plan-podugovaranja/assign-dinamika', [PlanPodugovaranjaController::class, 'assignDinamikaToPlan'])->name('plan.podugovaranja.assign-dinamika');
    Route::post('projects/{project}/plan-podugovaranja/manualna-vrednost', [PlanPodugovaranjaController::class, 'setManualPlaniranaVrednost'])->name('plan.podugovaranja.manualna-vrednost');
    Route::middleware(\App\Http\Middleware\BlockTenderCommercialAccess::class)->group(function () {
    Route::get('projects/{project}/azuriranje-odobrene-ponude', [PlanPodugovaranjaController::class, 'indexOdobrenaPonuda'])->name('plan.odobrena-ponuda.index');
    Route::post('projects/{project}/azuriranje-odobrene-ponude/link', [PlanPodugovaranjaController::class, 'linkOdobrenaPonudaToDinamika'])->name('plan.odobrena-ponuda.link');
    Route::post('projects/{project}/azuriranje-odobrene-ponude/assign-dinamika', [PlanPodugovaranjaController::class, 'assignDinamikaToPlan'])->name('plan.odobrena-ponuda.assign-dinamika');
    Route::post('projects/{project}/azuriranje-odobrene-ponude/delete-empty-plan', [PlanPodugovaranjaController::class, 'deleteEmptyGroupedPlan'])->name('plan.odobrena-ponuda.delete-empty-plan');
    Route::post('projects/{project}/azuriranje-odobrene-ponude/upload', [PlanPodugovaranjaController::class, 'uploadOdobrenaPonuda'])->name('plan.odobrena-ponuda.upload');
    Route::post('projects/{project}/azuriranje-odobrene-ponude/update-links', [PlanPodugovaranjaController::class, 'updateOdobrenaPonudaLinks'])->name('plan.odobrena-ponuda.update-links');
    Route::get('projects/{project}/azuriranje-odobrene-ponude/{listaPonuda}/predmer-kategorije', [OdobrenaPonudaPredmerKatController::class, 'show'])->name('plan.odobrena-ponuda.predmer-kategorije');
    Route::post('projects/{project}/azuriranje-odobrene-ponude/{listaPonuda}/predmer-kategorije/reload', [OdobrenaPonudaPredmerKatController::class, 'reload'])->name('plan.odobrena-ponuda.predmer-kategorije.reload');
    Route::post('projects/{project}/azuriranje-odobrene-ponude/{listaPonuda}/predmer-kategorije', [OdobrenaPonudaPredmerKatController::class, 'save'])->name('plan.odobrena-ponuda.predmer-kategorije.save');
    });


    Route::get('/lista-projekata', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/lista-projekata/export/azuriranje-ugovaranja', [ProjectController::class, 'exportAzuriranjeUgovaranjaAll'])
        ->name('projects.azuriranje-ugovaranja.export-all');

    Route::get('/lista-tendera', [TenderController::class, 'index'])->name('tenders.index');
    Route::put('/tenders/{tender}/tep0', [TenderController::class, 'updateTep0'])->name('tenders.tep0.update');

    Route::get('/tenders/{tender}/analiza-dokumentacije', [\App\Http\Controllers\TenderDokumentacijaAnalizaController::class, 'show'])
        ->name('tenders.analiza-dokumentacije');
    Route::get('/tenders/{tender}/analiza-dokumentacije/sheets', [\App\Http\Controllers\TenderDokumentacijaAnalizaController::class, 'listSheets'])
        ->name('tenders.analiza-dokumentacije.sheets');
    Route::post('/tenders/{tender}/analiza-dokumentacije', [\App\Http\Controllers\TenderDokumentacijaAnalizaController::class, 'run'])
        ->name('tenders.analiza-dokumentacije.run');
    Route::post('/tenders/{tender}/analiza-dokumentacije/{analiza}/retry', [\App\Http\Controllers\TenderDokumentacijaAnalizaController::class, 'retry'])
        ->name('tenders.analiza-dokumentacije.retry');
    Route::get('/tenders/{tender}/analiza-dokumentacije/{analiza}', [\App\Http\Controllers\TenderDokumentacijaAnalizaController::class, 'showAnaliza'])
        ->name('tenders.analiza-dokumentacije.show');
    Route::post('/tenders/{tender}/analiza-dokumentacije/checklist/{item}/toggle', [\App\Http\Controllers\TenderDokumentacijaAnalizaController::class, 'toggleChecklist'])
        ->name('tenders.analiza-dokumentacije.checklist.toggle');
    Route::post('/tenders/{tender}/analiza-dokumentacije/{analiza}/komentari', [\App\Http\Controllers\TenderDokumentacijaAnalizaController::class, 'storeComment'])
        ->name('tenders.analiza-dokumentacije.comments.store');
    Route::get('/nabavke', [NabavkeController::class, 'index'])->name('nabavke.index');
    Route::get('/nabavke/placeni-materijali', [PlaceniMaterijaliController::class, 'index'])
        ->name('nabavke.placeni-materijali');
    Route::get('/nabavke/placeni-materijali/suggest', [PlaceniMaterijaliController::class, 'suggest'])
        ->name('nabavke.placeni-materijali.suggest');
    Route::post('/nabavke/placeni-materijali/import', [PlaceniMaterijaliController::class, 'import'])
        ->name('nabavke.placeni-materijali.import');

    Route::get('/projects/{project}/presek-podugovaranja', [\App\Http\Controllers\PredmerPodugovaranjePregledController::class, 'show'])
        ->name('projects.presek-podugovaranja');
    Route::get('/projects/{project}/plan-komunikacije', [ProjectController::class, 'communicationPlan'])->name('projects.communication-plan');
    Route::get('/projects/{project}/imenik-podizvodjaca', [ProjectController::class, 'podizvodjacKontakti'])->name('projects.podizvodjac-kontakti');
    Route::get('/projects/{project}/imenik-podizvodjaca/firme', [ProjectController::class, 'searchPodizvodjacFirme'])
        ->name('projects.podizvodjac-kontakti.firme');
    Route::post('/projects/{project}/imenik-podizvodjaca/firma', [ProjectController::class, 'attachPodizvodjacImenik'])
        ->name('projects.podizvodjac-kontakti.attach');
    Route::post('/projects/{project}/imenik-podizvodjaca/{partner}/kontakt', [ProjectController::class, 'storePodizvodjacKontakt'])
        ->name('projects.podizvodjac-kontakti.store');
    Route::put('/projects/{project}/imenik-podizvodjaca/{partner}/kontakt/{kontakt}', [ProjectController::class, 'updatePodizvodjacKontakt'])
        ->name('projects.podizvodjac-kontakti.update');
    Route::get('/projects/{project}/komunikacija', [ProjectCommunicationController::class, 'index'])->name('projects.communication.mail');
    Route::get('/projects/{project}/komunikacija/{list}/{mail}/gmail-odgovori', [ProjectCommunicationController::class, 'gmailReplies'])
        ->where('list', 'rfi|rfc|ms|mts|trm|obavestenja|dopisi|td|dopunske_ponude')
        ->whereNumber('mail')
        ->name('projects.communication.mail.gmail-replies');
    Route::get('/projects/{project}/komunikacija/{list}/{mail}/gmail-prilog', [ProjectCommunicationController::class, 'gmailReplyAttachment'])
        ->where('list', 'rfi|rfc|ms|mts|trm|obavestenja|dopisi|td|dopunske_ponude')
        ->whereNumber('mail')
        ->name('projects.communication.mail.gmail-reply-attachment');
    Route::post('/projects/{project}/komunikacija/{list}/{mail}/gmail-prilozi', [ProjectCommunicationController::class, 'importGmailReplyAttachments'])
        ->where('list', 'rfi|rfc|ms|mts|trm|obavestenja|dopisi|td|dopunske_ponude')
        ->whereNumber('mail')
        ->name('projects.communication.mail.gmail-reply-attachments.import');
    Route::post('/projects/{project}/komunikacija', [ProjectCommunicationController::class, 'send'])->name('projects.communication.mail.send');
    Route::post('/projects/{project}/komunikacija/{list}/{mail}/odobri-posalji', [ProjectCommunicationController::class, 'approveAndSend'])
        ->where('list', 'rfi|rfc|ms|mts|trm|obavestenja|dopisi|td|dopunske_ponude')
        ->whereNumber('mail')
        ->name('projects.communication.mail.approve');
    Route::post('/projects/{project}/komunikacija/rucni-unos', [ProjectCommunicationController::class, 'storeManual'])
        ->name('projects.communication.mail.manual');
    Route::post('/projects/{project}/komunikacija/excel-tabela', [ProjectCommunicationController::class, 'buildExcelTable'])->name('projects.communication.mail.excel');
    Route::get('/projects/{project}/komunikacija/excel-upit/{upit}/filter', [ProjectCommunicationController::class, 'filterExcelUpit'])
        ->whereNumber('upit')
        ->name('projects.communication.mail.excel.filter');
    Route::get('/projects/{project}/komunikacija/drive-list', [ProjectCommunicationController::class, 'driveList'])->name('projects.communication.mail.drive-list');
    Route::post('/projects/{project}/komunikacija/drive-create-folder', [ProjectCommunicationController::class, 'driveCreateFolder'])->name('projects.communication.mail.drive-create-folder');
    Route::post('/projects/{project}/komunikacija/status', [ProjectCommunicationController::class, 'setStatus'])->name('projects.communication.mail.status');
    Route::post('/projects/{project}/komunikacija/reminder', [ProjectCommunicationController::class, 'setReminder'])->name('projects.communication.mail.reminder');
    Route::post('/projects/{project}/komunikacija/komentar', [ProjectCommunicationController::class, 'storeComment'])->name('projects.communication.mail.comment.store');
    Route::put('/projects/{project}/komunikacija/komentar/{comment}', [ProjectCommunicationController::class, 'updateComment'])->name('projects.communication.mail.comment.update');
    Route::post('/projects/{project}/komunikacija/attachment', [ProjectCommunicationController::class, 'uploadTypedAttachment'])->name('projects.communication.mail.attachment');

    // Store communication plan entry for a project
    Route::post('/projects/{project}/communication-plan', [CommunicationPlanController::class, 'store'])
        ->name('projects.communication-plan.store');
    // Project Access Management (Google Drive Permissions) — samo admin
    Route::middleware('role:admin|superadmin')->group(function () {
        Route::get('/projects/{project}/access', [ProjectAccessController::class, 'listProjectUsers'])->name('projects.access');
        Route::post('/projects/{project}/access/add', [ProjectAccessController::class, 'addUserToProject'])->name('projects.access.add');
        Route::delete('/projects/{project}/access/remove', [ProjectAccessController::class, 'removeUserFromProject'])->name('projects.access.remove');
        Route::post('/projects/{project}/access/add-all', [ProjectAccessController::class, 'addAllProjectUsers'])->name('projects.access.addAll');
    });

    // File Proxy Routes - servira fajlove kroz aplikacione kredencijale umesto direktnih Google Drive linkova
    Route::get('/projects/{project}/file/{fileId}', [FileProxyController::class, 'viewFile'])->name('projects.file.view');
    Route::get('/projects/{project}/file/{fileId}/download', [FileProxyController::class, 'downloadFile'])->name('projects.file.download');

    Route::put('/projects/{project}', [ProjectController::class, 'update'])
        ->name('projects.update')
        ->middleware('role:admin|superadmin');

    Route::post('/projects', [\App\Http\Controllers\ProjectController::class, 'store'])->name('projects.store');

    Route::get('/projects/{project}/overview', [ProjectController::class, 'overview'])->name('projects.overview');
    Route::get('/projects/{project}/rokovi', [\App\Http\Controllers\DirectorDeadlineController::class, 'forProject'])
        ->name('projects.deadlines');
    Route::get('/asistent-direktora', [DirectorVoiceAssistantController::class, 'show'])->name('asistent-direktora');
    Route::post('/asistent-direktora/ask', [DirectorVoiceAssistantController::class, 'ask'])->name('asistent-direktora.ask');
    Route::post('/asistent-direktora/transcribe', [DirectorVoiceAssistantController::class, 'transcribe'])->name('asistent-direktora.transcribe');
    Route::post('/asistent-direktora/tts', [DirectorVoiceAssistantController::class, 'tts'])->name('asistent-direktora.tts');
    Route::get('/projects/{project}/assistant', [ProjectDeadlineAssistantController::class, 'show'])->name('projects.assistant');
    Route::post('/projects/{project}/assistant/chat', [ProjectDeadlineAssistantController::class, 'chat'])->name('projects.assistant.chat');
    Route::get('/projects/{project}/assistant/chat/{jobId}', [ProjectDeadlineAssistantController::class, 'chatStatus'])->name('projects.assistant.chat.status');
    Route::post('/projects/{project}/assistant/refresh', [ProjectDeadlineAssistantController::class, 'refresh'])->name('projects.assistant.refresh');
    Route::get('/projects/{project}/assistant/drive-index-status', [ProjectDeadlineAssistantController::class, 'driveIndexStatus'])->name('projects.assistant.drive-index-status');
    Route::get('/projects/{project}/licna-karta', [ProjectController::class, 'licnaKarta'])
        ->name('projects.licna-karta')
        ->middleware('role:admin|superadmin|Direktor|Izvršni direktor|Izvrsni direktor|Pravnik');
    Route::put('/projects/{project}/licna-karta', [ProjectController::class, 'saveLicnaKarta'])
        ->name('projects.licna-karta.save')
        ->middleware('role:admin|superadmin|Direktor|Izvršni direktor|Izvrsni direktor|Pravnik');
    Route::get('/projects/{project}/mesecno-pracenje', [ProjectController::class, 'mesecnoPracenje'])
        ->name('projects.mesecno-pracenje')
        ->middleware('role:Pravnik|Direktor|admin|superadmin|Direktor razvoja|Direktor istraživanje i razvoj|Direktor istrazivanje i razvoj|Rukovodilac službe tehnicke pripreme|Rukovodilac radova na gradilištu AG|Rukovodilac radova na gradilistu AG');
    Route::put('/projects/{project}/mesecno-pracenje', [ProjectController::class, 'saveMesecnoPracenje'])
        ->name('projects.mesecno-pracenje.save')
        ->middleware('role:Pravnik|Direktor|admin|superadmin|Direktor razvoja|Direktor istraživanje i razvoj|Direktor istrazivanje i razvoj|Rukovodilac službe tehnicke pripreme|Rukovodilac radova na gradilištu AG|Rukovodilac radova na gradilistu AG');
    // Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');

    // Route::get('/projects/{project}/root', [ProjectController::class, 'rootFolders'])
    //     ->name('projects.root');

    Route::middleware('folder_permissions')->group(function () {
        Route::get('/panel/{project}/folders', [PanelDocumentController::class, 'rollesFolders'])
            ->name('roles.folders.root');

        Route::get('/panel/folders', [PanelDocumentController::class, 'showFolders'])
            ->name('panel.folders');

        Route::post('/folders/assign-role', [FolderController::class, 'assignRoleStoreGlobal'])
            ->name('folders.assignRoleGlobal');

        Route::delete('/folders/remove-role', [FolderController::class, 'removeRoleGlobal'])
            ->name('folders.removeRoleGlobal');

        Route::post('/panel/folders/refresh-cache', [FolderController::class, 'refreshProjectFolderCache'])
            ->name('panel.folders.refresh-cache');

        Route::post('/folders/{folder}/assign-role', [FolderController::class, 'assignRoleStore'])
            ->name('folders.assignRoleStore');
    });

    Route::get('/projects/{project}/prikaz-predmera', [\App\Http\Controllers\ProjectPredmerPrikazController::class, 'show'])
        ->name('projects.prikaz-predmera');
    Route::get('/projects/{project}/prikaz-predmera/odobrena-bez-cena', [\App\Http\Controllers\ProjectPredmerPrikazController::class, 'downloadApproved'])
        ->name('projects.prikaz-predmera.bez-cena');

    Route::get('/projects/{project}/folder/{path?}', [ProjectController::class, 'folder'])
        ->where('path', '.*')
        ->name('projects.folder');

    Route::get('/tenders/{tender}/folder/{path?}', [TenderController::class, 'folder'])
        ->where('path', '.*')
        ->name('tender.folder');
    Route::post('/tenders/{tender}/folder-komentari', [TenderController::class, 'storeDokumentComment'])
        ->name('tender.folder.comments.store');
    Route::put('/tenders/{tender}/folder-komentari/{dokumentComment}', [TenderController::class, 'updateDokumentComment'])
        ->name('tender.folder.comments.update');
    Route::delete('/tenders/{tender}/folder-komentari/{dokumentComment}', [TenderController::class, 'destroyDokumentComment'])
        ->name('tender.folder.comments.destroy');

    Route::get('/projects/{project}/download/{path}', [ProjectController::class, 'download'])
        ->where('path', '.*')
        ->name('projects.download');

    Route::get('/projects/{project}/documentation-stats', ProjectDocumentationReportController::class)
        ->name('projects.documentation-stats');

    Route::get('/projects/{project}/izvestaji-ponude', [ProjectPonudeIzvestajController::class, 'show'])
        ->middleware(\App\Http\Middleware\BlockTenderCommercialAccess::class)
        ->name('projects.ponude-izvestaj');

    Route::get('/projects/{project}/izvestaji/nedeljni', [ProjectWeeklyReportController::class, 'show'])
        ->name('projects.nedeljni-izvestaj');
    Route::post('/projects/{project}/izvestaji/nedeljni', [ProjectWeeklyReportController::class, 'save'])
        ->name('projects.nedeljni-izvestaj.save');
    Route::post('/projects/{project}/izvestaji/nedeljni/procenti', [ProjectWeeklyReportController::class, 'savePercents'])
        ->name('projects.nedeljni-izvestaj.save-procenti');
    Route::get('/projects/{project}/izvestaji/nedeljni/export-docx', [ProjectWeeklyReportController::class, 'exportDocx'])
        ->name('projects.nedeljni-izvestaj.export-docx');
    Route::post('/projects/{project}/izvestaji/nedeljni/archive-drive', [ProjectWeeklyReportController::class, 'archiveToDrive'])
        ->name('projects.nedeljni-izvestaj.archive-drive');

    Route::get('/projects/{project}/fotodokumentacija', [\App\Http\Controllers\ProjectFotodokumentacijaController::class, 'show'])
        ->name('projects.fotodokumentacija');

    Route::get('/projects/{project}/foto-izvestaj', [\App\Http\Controllers\ReportPhotoController::class, 'index'])
        ->name('projects.foto-izvestaj');
    Route::post('/projects/{project}/foto-izvestaj', [\App\Http\Controllers\ReportPhotoController::class, 'start'])
        ->name('projects.foto-izvestaj.start');
    Route::get('/projects/{project}/foto-izvestaj/sesija', [\App\Http\Controllers\ReportPhotoController::class, 'poll'])
        ->name('projects.foto-izvestaj.poll');
    Route::post('/projects/{project}/foto-izvestaj/{photo}/prilog', [\App\Http\Controllers\ReportPhotoController::class, 'toggle'])
        ->name('projects.foto-izvestaj.prilog');
    Route::post('/projects/{project}/foto-izvestaj/{photo}/ai', [\App\Http\Controllers\ReportPhotoController::class, 'processAi'])
        ->name('projects.foto-izvestaj.ai');
    Route::post('/projects/{project}/foto-izvestaj/ai-batch', [\App\Http\Controllers\ReportPhotoController::class, 'processAiBatch'])
        ->name('projects.foto-izvestaj.ai-batch');
    Route::get('/projects/{project}/gradevinska-knjiga', [\App\Http\Controllers\ReportPhotoController::class, 'diary'])
        ->name('projects.gradevinska-knjiga');
    Route::get('/projects/{project}/foto-izvestaj/{photo}/slika', [\App\Http\Controllers\ReportPhotoController::class, 'image'])
        ->name('projects.foto-izvestaj.image');

    Route::get('/projects/{project}/cash-flow', [\App\Http\Controllers\ProjectCashFlowController::class, 'show'])
        ->name('projects.cash-flow');
    Route::post('/projects/{project}/cash-flow/items', [\App\Http\Controllers\ProjectCashFlowController::class, 'storeItem'])
        ->name('projects.cash-flow.items.store');
    Route::put('/projects/{project}/cash-flow/items/{item}', [\App\Http\Controllers\ProjectCashFlowController::class, 'updateItem'])
        ->name('projects.cash-flow.items.update');
    Route::delete('/projects/{project}/cash-flow/items/{item}', [\App\Http\Controllers\ProjectCashFlowController::class, 'destroyItem'])
        ->name('projects.cash-flow.items.destroy');
    Route::post('/projects/{project}/cash-flow/refresh-period', [\App\Http\Controllers\ProjectCashFlowController::class, 'refreshPeriod'])
        ->name('projects.cash-flow.refresh-period');

    Route::get('/projects/{project}/{parentFolder?}', [ProjectController::class, 'show'])
        ->name('projects.show');

    Route::get('/kontos/import', [KontoController::class, 'importForm'])
        ->name('kontos.importForm')
        ->middleware(CheckFinanceAccess::class);
    Route::post('/kontos/import', [KontoController::class, 'import'])
        ->name('kontos.import')
        ->middleware(CheckFinanceAccess::class);

    // Route::get('/structure/create', [CreateDriveStructureController::class, 'create'])->name('structure.create');
    Route::post('/structure/create/{project}', [CreateDriveStructureController::class, 'create'])->name('structure.create');


    Route::post('/projects/{project}/upload', [GoogleAuthController::class, 'uploadForm'])
        ->name('google.upload');

    Route::post('/projects/{project}/upload-form', [GoogleAuthController::class, 'uploadForm'])->name('google.uploadForm');
    Route::post('/projects/{project}/drive-file/{file}/rename', [\App\Http\Controllers\DriveFileController::class, 'rename'])->name('projects.drive.rename');

    Route::get('/finansije/konto', [FinanceController::class, 'kontoStavke'])
        ->name('finances.kontoStavke')
        ->middleware(CheckFinanceAccess::class);

    Route::get('/finansije/bilans-uspeha', [FinanceController::class, 'bilansUspeha'])
        ->name('finances.bilans-uspeha')
        ->middleware(CheckFinanceAccess::class);

    Route::get('/finansije/bilans-stanja', [FinanceController::class, 'bilansStanja'])
        ->name('finances.bilans-stanja')
        ->middleware(CheckFinanceAccess::class);

    Route::get('/finansije/{project}', [FinanceController::class, 'finansijskiPresek'])
        ->name('finances.finansijskiPresek')
        ->middleware(CheckFinanceAccess::class);

    Route::get('/finansije', [FinanceController::class, 'finansije'])->name('finances.finansije')
        ->middleware(CheckFinanceAccess::class);

    Route::post('/alarms', [AlarmController::class, 'store'])->name('alarms.store');
    Route::put('/alarms/{alarm}', [AlarmController::class, 'update'])->name('alarms.update');

    Route::get('/users/search', [UserController::class, 'search'])->name('users.search');
    Route::get('/partners/search', [PoslovniPartneriController::class, 'search'])->name('partners.search');
    Route::get('/partners/suggestions', [PoslovniPartneriController::class, 'suggestions'])->name('partners.suggestions');

    Route::post('/file-link', [FileController::class, 'getGoogleLink']);

    // Dinamika Izvodjenja Routes
    Route::prefix('dinamika')->group(function () {
        Route::get('/', [DinamikaDinamikaIzvodjenjaController::class, 'index'])->name('dinamika.index');
        Route::get('/project/{project}', [DinamikaDinamikaIzvodjenjaController::class, 'manage'])->name('dinamika.manage');
        Route::post('/project/{project}', [DinamikaDinamikaIzvodjenjaController::class, 'store'])->name('dinamika.store');
        Route::put('/project/{project}/stavka/{dinamika}', [DinamikaDinamikaIzvodjenjaController::class, 'update'])->name('dinamika.update');
        Route::post('/project/{project}/stavka/{dinamika}/kasnjenje-naslednici', [DinamikaDinamikaIzvodjenjaController::class, 'delayImpact'])
            ->name('dinamika.delay-impact');
        Route::delete('/project/{project}/stavka/{dinamika}', [DinamikaDinamikaIzvodjenjaController::class, 'destroy'])->name('dinamika.destroy');
        Route::get('/project/{project}/stavka/{dinamika}/diff', [DinamikaDinamikaIzvodjenjaController::class, 'diff'])
            ->name('dinamika.diff');
        Route::get('/project/{project}/stavka/{dinamika}/history', [DinamikaDinamikaIzvodjenjaController::class, 'stavkaChangeHistory'])
            ->name('dinamika.stavka-history');
        Route::get('/project/{project}/istorija-izmena', [DinamikaDinamikaIzvodjenjaController::class, 'projectChangeHistory'])
            ->name('dinamika.change-history');
        Route::post('/project/{project}/stavka/{dinamika}/pin', [DinamikaDinamikaIzvodjenjaController::class, 'savePin'])
            ->name('dinamika.save-pin');
        Route::post('/project/{project}/relink-plan', [DinamikaDinamikaIzvodjenjaController::class, 'relinkPlanFromPrevious'])->name('dinamika.relink-plan');
        Route::post('/project/{project}/new-version', [DinamikaDinamikaIzvodjenjaController::class, 'createNewVersion'])->name('dinamika.createVersion');
        Route::post('/project/{project}/confirm-version/{verzija}', [DinamikaDinamikaIzvodjenjaController::class, 'confirmVersion'])->name('dinamika.confirmVersion');
        Route::get('/project/{project}/export/{verzija}', [DinamikaDinamikaIzvodjenjaController::class, 'export'])->name('dinamika.export');
        Route::get('/project/{project}/plan-files', [DinamikaDinamikaIzvodjenjaController::class, 'planFiles'])->name('dinamika.plan-files');
        Route::post('/project/{project}/plan-files', [DinamikaDinamikaIzvodjenjaController::class, 'uploadPlanFile'])->name('dinamika.plan-files.upload');
        Route::get('/export-template', [DinamikaDinamikaIzvodjenjaController::class, 'exportTemplate'])->name('dinamika.export-template');
        Route::middleware('role:'.implode('|', array_unique(array_merge(
            \App\Support\PredmerCommercialAccess::preparePriceRoles(),
            ['Koordinator projekta'],
        ))))->group(function () {
            Route::get('/project/{project}/predmer-prepare', [PredmerAiPrepareController::class, 'show'])
                ->name('dinamika.predmer-prepare');
            Route::post('/project/{project}/predmer-prepare/upload', [PredmerAiPrepareController::class, 'upload'])
                ->name('dinamika.predmer-prepare.upload');
            Route::post('/project/{project}/predmer-prepare/grupa', [PredmerAiPrepareController::class, 'storeGrupa'])
                ->name('dinamika.predmer-prepare.store-grupa');
            Route::post('/project/{project}/predmer-prepare/kategorija', [PredmerAiPrepareController::class, 'storeKategorija'])
                ->name('dinamika.predmer-prepare.store-kategorija');
            Route::post('/project/{project}/predmer-prepare/match-dinamika', [PredmerAiPrepareController::class, 'matchDinamika'])
                ->name('dinamika.predmer-prepare.match-dinamika');
            Route::get('/project/{project}/predmer-prepare/draft/{draft}', [PredmerAiPrepareController::class, 'showDraft'])
                ->name('dinamika.predmer-prepare.draft');
            Route::get('/project/{project}/predmer-prepare/draft/{draft}/ai-status', [PredmerAiPrepareController::class, 'aiEnrichmentStatus'])
                ->name('dinamika.predmer-prepare.draft.ai-status');
            Route::post('/project/{project}/predmer-prepare/draft/{draft}/ai-retry', [PredmerAiPrepareController::class, 'retryAiEnrichment'])
                ->name('dinamika.predmer-prepare.draft.ai-retry');
            Route::post('/project/{project}/predmer-prepare/draft/{draft}/propose', [PredmerAiPrepareController::class, 'proposeDinamika'])
                ->name('dinamika.predmer-prepare.propose');
            Route::post('/project/{project}/predmer-prepare', [PredmerAiPrepareController::class, 'run'])
                ->name('dinamika.predmer-prepare.run');
        });
    });
});


Route::middleware(['auth'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}', [NotificationController::class, 'show'])->name('notifications.show');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.markAllRead');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.markAsRead');
    Route::post('/notifications/{id}/unread', [NotificationController::class, 'markAsUnread'])->name('notifications.markAsUnread');
});

Route::get('/model/{project}/ifc-preview', [ProjectController::class, 'ifcPreview'])->name('model.ifc-preview');

    // IFC tooling under /model/*
    Route::get('/model/{project}/ifc-models', [IfcModelController::class, 'index'])->name('model.ifc-models.index');
    Route::post('/model/{project}/ifc-models', [IfcModelController::class, 'store'])->name('model.ifc-models.store');
    Route::post('/model/{project}/ifc-models/{model}/active', [IfcModelController::class, 'setActive'])->name('model.ifc-models.active');
    Route::get('/model/{project}/ifc-models/{model}/download', [IfcModelController::class, 'download'])->name('model.ifc-models.download');
    Route::delete('/model/{project}/ifc-models/{model}', [IfcModelController::class, 'destroy'])->name('model.ifc-models.destroy');



Route::get('/dinamika-import', [DinamikaIzvodjenjaController::class, 'showImportForm'])->name('dinamika.import.form');
Route::post('/dinamika-import', [DinamikaIzvodjenjaController::class, 'import'])->name('dinamika.import');

Route::prefix('tenders')->middleware('auth')->group(function () {
    Route::post('google-config', [TenderController::class, 'updateGoogleConfig'])
        ->name('tenders.google-config');

    Route::get('{tender}/folders/{path?}', [TenderController::class, 'folder'])
        ->where('path', '.*')
        ->name('tenders.folder');

    Route::post('folders-create', [TenderController::class, 'createFolder'])
        ->name('tenders.folder.create');

    Route::post('{tender}/files/upload', [TenderController::class, 'uploadFile'])
        ->name('tenders.file.upload'); // manualni upload dokumenata

    Route::delete('files/delete', [TenderController::class, 'deleteFile'])
        ->name('tenders.file.delete');

    Route::delete('folders/delete', [TenderController::class, 'deleteFolder'])
        ->name('tenders.folder.delete');

    Route::post('izvodjenje-dokument', [TenderController::class, 'markIzvodjenjeDokumenta'])
        ->name('tenders.izvodjenje-dokument');
});

Route::middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])->group(function () {
Route::get('/tender/ponuda/{tenderId}', [TenderController::class, 'uploadTenderskaPonuda'])
    ->middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])
    ->name('tender-ponuda');
Route::post('/tender/ponuda', [TenderController::class, 'uploadPonuda'])
    ->middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])
    ->name('tender-ponuda.upload');
Route::put('/tender/ponuda/{ponuda}', [TenderController::class, 'updatePonuda'])
    ->middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])
    ->name('tender-ponuda.update');
Route::post('/ponude/upload', [ListaPonudaController::class, 'upload'])->name('ponude.upload');
Route::put('/ponude/dokumenti/{ponudaDokument}', [ListaPonudaController::class, 'updateDokument'])
    ->name('ponude.dokumenti.update')
    ->middleware('auth');
Route::delete('/ponude/dokumenti/{ponudaDokument}', [ListaPonudaController::class, 'destroyDokument'])
    ->name('ponude.dokumenti.destroy')
    ->middleware('auth');
Route::post('/ponude/dokumenti/{ponudaDokument}/delete', [ListaPonudaController::class, 'destroyDokument'])
    ->name('ponude.dokumenti.delete')
    ->middleware('auth');
Route::post('/ponude/{ponuda}/vrednost', [ListaPonudaController::class, 'updateVrednostRadova'])
    ->name('ponude.update-vrednost')
    ->middleware('auth');
Route::post('/ponude/{ponuda}/tip-angazovanja', [ListaPonudaController::class, 'updateTipAngazovanja'])
    ->name('ponude.update-tip-angazovanja')
    ->middleware('auth');
Route::post('/ponude/{ponuda}/odgovor-tekst', [ListaPonudaController::class, 'updateOdgovorTekst'])
    ->name('ponude.odgovor-tekst')
    ->middleware('auth');
Route::post('/ponude/{ponuda}/prosledi-odgovor', [ListaPonudaController::class, 'proslediOdgovorNaObradu'])
    ->name('ponude.prosledi-odgovor')
    ->middleware('auth');
Route::post('/ponude/{ponuda}/saglasnost-investitora', [ListaPonudaController::class, 'proslediNaSaglasnostInvestitoru'])
    ->name('ponude.saglasnost-investitora')
    ->middleware('auth');
Route::post('/ponude/{ponuda}/saglasnost-investitora/odgovor', [ListaPonudaController::class, 'sacuvajSaglasnostInvestitora'])
    ->name('ponude.saglasnost-investitora.odgovor')
    ->middleware('auth');
Route::post('/ponude/{ponuda}/ponuda-iz-nabavke', [ListaPonudaController::class, 'potraziPonuduIzNabavke'])
    ->name('ponude.ponuda-iz-nabavke')
    ->middleware('auth');
Route::post('/ponude/{ponuda}/oznaci-poruceno', [ListaPonudaController::class, 'oznaciPoruceno'])
    ->name('ponude.oznaci-poruceno')
    ->middleware('auth');
Route::delete('/ponude/{ponuda}', [ListaPonudaController::class, 'destroy'])
    ->name('ponude.destroy')
    ->middleware('auth');

// Also accept POST for delete to support forms that prefer POST (avoids method-spoofing issues)
Route::post('/ponude/{ponuda}/delete', [ListaPonudaController::class, 'destroy'])
    ->name('ponude.delete')
    ->middleware('auth');
Route::get('/ponude/{ponuda}/gmail-odgovori', [ListaPonudaController::class, 'gmailReplies'])
    ->name('ponude.gmail-replies')
    ->middleware('auth');
Route::get('/ponude/{ponuda}/gmail-prilog', [ListaPonudaController::class, 'gmailReplyAttachment'])
    ->name('ponude.gmail-reply-attachment')
    ->middleware('auth');
Route::post('/ponude/{ponuda}/gmail-prilozi/dodaj', [ListaPonudaController::class, 'importGmailReplyAttachments'])
    ->name('ponude.gmail-reply-attachments.import')
    ->middleware('auth');

Route::get('/lista-upita-za-ponudu', [ListaPonudaController::class, 'globalLista'])
    ->middleware('auth')
    ->name('lista-upita-ponuda.global');
});
Route::get('/lista-upita-ponuda/{tender}', [ListaPonudaController::class, 'show'])
    ->middleware('auth')
    ->name('lista-upita-ponuda');
Route::middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])->group(function () {
Route::post('/lista-upita-ponuda/{tender}/import-ulazne', [ListaPonudaController::class, 'importUlaznePonude'])
    ->middleware('auth')
    ->name('lista-upita-ponuda.import-ulazne');

Route::post('lista-ponuda', [ListaPonudaController::class, 'store'])->name('lista-ponuda.store');
Route::match(['get', 'post'], 'lista-ponuda/{tender}', [PretragaPonudaController::class, 'pretrazi'])->name('pretraga.ponuda');

Route::get('posalji-upit/{tender}', [ListaPonudaController::class, 'sendUpitPage'])->name('sendUpitPage');
Route::get('posalji-upit/{tender}/resend/{listaPonuda}', [ListaPonudaController::class, 'resendUpitPage'])
    ->middleware('auth')
    ->name('upit.resend');
Route::get('posalji-upit/{tender}/drive-list', [ListaPonudaController::class, 'driveListForUpit'])
    ->middleware('auth')
    ->name('upit.drive-list');
Route::put('ponude/update/{ponuda}', [ListaPonudaController::class, 'update'])->name('ponude.update');

Route::put('ponude/setFinal', [ListaPonudaController::class, 'setFinal'])->name('ponude.setFinal');

Route::post('/posalji-upit/{tender}', [ListaPonudaController::class, 'sendUpite'])
    ->name('upit.sendMail');

// Slanje upita za ponudu sa nivoa projekta (projekat → povezani tender)
Route::get('/send-upit-projekat/{project}', [ListaPonudaController::class, 'sendUpitForProject'])
    ->name('projects.sendUpitPonuda');

// Globalna forma — izbor aktivnog projekta (direktori, admin, referenti TP i nabavke)
Route::get('/posalji-upit-ponudu', [ListaPonudaController::class, 'sendUpitGlobalPage'])
    ->middleware('auth')
    ->name('upit-ponuda.global');
});

Route::get('/ajax/search-materijal', [ListaPonudaController::class, 'searchMaterijal'])
    ->middleware('auth')
    ->name('ajax.search-materijal');

Route::middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])->group(function () {
Route::get('/posalji-upit-ponudu/forma/{project}', [ListaPonudaController::class, 'sendUpitGlobalFormFragment'])
    ->middleware('auth')
    ->name('upit-ponuda.global.form');

Route::get('/posalji-upit-ponudu/forma-tender/{tender}', [ListaPonudaController::class, 'sendUpitGlobalTenderFormFragment'])
    ->middleware('auth')
    ->name('upit-ponuda.global.form.tender');
});

Route::get('/vrste-radova/search', [NabavkeController::class, 'getOsnovnaVrstaRadova'])->name('vrste-radova.search');

Route::middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])->group(function () {
Route::get('/odobrena-ponuda/{tender}', [PlanUgovaranjaController::class, 'linkPonuda'])->name('odobrena.ponuda');
Route::post('/plan-ugovaranja/{tender}/link-ponuda', [PlanUgovaranjaController::class, 'storeLinkPonuda'])->name('plan.storeLinkPonuda');
});

Route::get('/saglasnosti-na-ponude', [AnalizaPonudaController::class, 'globalSaglasnosti'])
    ->middleware('auth')
    ->name('saglasnosti.ponude.index');
Route::middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])->group(function () {
Route::get('/saglasnosti-na-ponude/{ponuda}/istorija', [AnalizaPonudaController::class, 'istorijaAktivnosti'])
    ->middleware('auth')
    ->name('saglasnosti.ponude.istorija');
Route::post('/saglasnosti-na-ponude/{ponuda}/odustali', [AnalizaPonudaController::class, 'updateOdustali'])
    ->middleware('auth')
    ->name('saglasnosti.ponude.odustali');
Route::post('/saglasnosti-na-ponude/dokument/{ponudaDokument}/pregled', [AnalizaPonudaController::class, 'sacuvajPregled'])
    ->middleware('auth')
    ->name('saglasnosti.ponude.pregled');
});
Route::get('/analiza-ponuda/{tender}/{grupaRadova?}', [AnalizaPonudaController::class, 'pregledAnaliza'])
    ->middleware('auth')
    ->name('analiza.ponuda');
Route::middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])->group(function () {
Route::post('/analiza-ponuda/{tender}', [AnalizaPonudaController::class, 'linkAnalizaPonuda'])
    ->whereNumber('tender')
    ->middleware(\App\Http\Middleware\BlockTenderCommercialAccess::class)
    ->name('analiza.ponuda.sacuvaj');
Route::post('/analiza-ponuda/{tender}/{grupaRadova?}/link-analiza-ponuda', [AnalizaPonudaController::class, 'linkAnalizaPonuda'])
    ->middleware(\App\Http\Middleware\BlockTenderCommercialAccess::class)
    ->name('link.analiza.ponuda');
Route::get('/analiza-ponuda/{tender}/{grupaRadova}', [AnalizaPonudaController::class, 'showUploadForm'])
    ->middleware(\App\Http\Middleware\BlockTenderCommercialAccess::class)
    ->name('analiza.upload.form');
Route::post('/tender/{tender}/grupa/{grupa}/upload', [AnalizaPonudaController::class, 'uploadAnaliza'])
    ->middleware(\App\Http\Middleware\BlockTenderCommercialAccess::class)
    ->name('analiza.upload');
});

Route::middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])->group(function () {
    Route::get('/poredjenje-ponuda', [\App\Http\Controllers\OfferComparisonController::class, 'index'])
        ->name('offer-comparison.index');
    Route::post('/poredjenje-ponuda/izvor-predmera', [\App\Http\Controllers\OfferComparisonController::class, 'updatePredmerSource'])
        ->name('offer-comparison.predmer-source');
    Route::get('/poredjenje-ponuda/novo', [\App\Http\Controllers\OfferComparisonController::class, 'create'])
        ->name('offer-comparison.create');
    Route::get('/poredjenje-ponuda/lista-dokumenta', [\App\Http\Controllers\OfferComparisonController::class, 'listaDocuments'])
        ->name('offer-comparison.lista-documents');
    Route::post('/poredjenje-ponuda', [\App\Http\Controllers\OfferComparisonController::class, 'store'])
        ->name('offer-comparison.store');
    Route::delete('/poredjenje-ponuda/tender/{tender}/obrisi', [\App\Http\Controllers\OfferComparisonController::class, 'destroyTenderComparisons'])
        ->name('offer-comparison.tender.destroy');
    Route::get('/poredjenje-ponuda/{comparison}', [\App\Http\Controllers\OfferComparisonController::class, 'show'])
        ->name('offer-comparison.show');
    Route::get('/poredjenje-ponuda/{comparison}/status', [\App\Http\Controllers\OfferComparisonController::class, 'statusJson'])
        ->name('offer-comparison.status');
    Route::post('/poredjenje-ponuda/{comparison}/ponovo-obradi', [\App\Http\Controllers\OfferComparisonController::class, 'retryProcessing'])
        ->name('offer-comparison.retry');
    Route::post('/poredjenje-ponuda/{comparison}/kolone', [\App\Http\Controllers\OfferComparisonController::class, 'confirmColumns'])
        ->name('offer-comparison.confirm-columns');
    Route::get('/poredjenje-ponuda/{comparison}/partneri', [\App\Http\Controllers\OfferComparisonController::class, 'partnersJson'])
        ->name('offer-comparison.partners');
    Route::get('/poredjenje-ponuda/{comparison}/log', [\App\Http\Controllers\OfferComparisonController::class, 'activities'])
        ->name('offer-comparison.log');
    Route::get('/poredjenje-ponuda/{comparison}/slika/{file}', [\App\Http\Controllers\OfferComparisonController::class, 'gridImage'])
        ->where('file', '[a-f0-9]{16}\.jpg')
        ->name('offer-comparison.grid-image');
    Route::post('/poredjenje-ponuda/{comparison}/prikaz', [\App\Http\Controllers\OfferComparisonController::class, 'saveViewPrefs'])
        ->name('offer-comparison.view-prefs');
    Route::get('/poredjenje-ponuda/{comparison}/dostupni-dokumenti-liste', [\App\Http\Controllers\OfferComparisonController::class, 'availableListaDocsJson'])
        ->name('offer-comparison.available-lista-docs');
    Route::post('/poredjenje-ponuda/{comparison}/dodaj-ponudu', [\App\Http\Controllers\OfferComparisonController::class, 'addBidsFromLista'])
        ->name('offer-comparison.add-bids');
    Route::post('/poredjenje-ponuda/{comparison}/bids/{bid}/komentar', [\App\Http\Controllers\OfferComparisonController::class, 'updateBidComment'])
        ->name('offer-comparison.bids.comment');
    Route::post('/poredjenje-ponuda/{comparison}/sheet-komentar', [\App\Http\Controllers\OfferComparisonController::class, 'storeSheetComment'])
        ->name('offer-comparison.sheet-comment');
    Route::post('/poredjenje-ponuda/{comparison}/sheet-samo-materijal', [\App\Http\Controllers\OfferComparisonController::class, 'toggleSheetMaterialOnly'])
        ->name('offer-comparison.sheet-material-only');
    Route::post('/poredjenje-ponuda/{comparison}/dokument-oznaka', [\App\Http\Controllers\OfferComparisonController::class, 'toggleFileGridRole'])
        ->name('offer-comparison.file-grid-role');
    Route::post('/poredjenje-ponuda/{comparison}/celija-izmena', [\App\Http\Controllers\OfferComparisonController::class, 'storeCellNote'])
        ->name('offer-comparison.cell-note');
    Route::post('/poredjenje-ponuda/{comparison}/celija-vrsta-cene', [\App\Http\Controllers\OfferComparisonController::class, 'storeBidCellType'])
        ->name('offer-comparison.cell-type');
    Route::get('/poredjenje-ponuda/{comparison}/celija-istorija', [\App\Http\Controllers\OfferComparisonController::class, 'cellNoteHistory'])
        ->name('offer-comparison.cell-history');
    Route::post('/poredjenje-ponuda/{comparison}/pecat', [\App\Http\Controllers\OfferComparisonController::class, 'stampSelectedPrices'])
        ->name('offer-comparison.stamp');
    Route::post('/poredjenje-ponuda/{comparison}/linija/{line}/predmer-fi', [\App\Http\Controllers\OfferComparisonController::class, 'updateSelectedPredmerFi'])
        ->name('offer-comparison.predmer-fi');
    Route::post('/poredjenje-ponuda/{comparison}/kolone-vrednosti', [\App\Http\Controllers\OfferComparisonController::class, 'saveValueColumns'])
        ->name('offer-comparison.value-columns');
    Route::post('/poredjenje-ponuda/{comparison}/format-cene', [\App\Http\Controllers\OfferComparisonController::class, 'savePriceFormat'])
        ->name('offer-comparison.price-format');
    Route::post('/poredjenje-ponuda/{comparison}/izlazna-draft/{draft}/komentar', [\App\Http\Controllers\OfferComparisonController::class, 'updateDraftComment'])
        ->name('offer-comparison.izlazna-draft.comment');
    Route::post('/poredjenje-ponuda/{comparison}/linija/{line}/izbor', [\App\Http\Controllers\OfferComparisonController::class, 'selectLine'])
        ->name('offer-comparison.lines.select');
    Route::post('/poredjenje-ponuda/{comparison}/linija/{line}/ukljuci-u-obradu', [\App\Http\Controllers\OfferComparisonController::class, 'includeInObrada'])
        ->name('offer-comparison.lines.include');
    Route::post('/poredjenje-ponuda/{comparison}/ukljuci-sve-u-obradu', [\App\Http\Controllers\OfferComparisonController::class, 'includeAllInObrada'])
        ->name('offer-comparison.lines.include-all');
    Route::post('/poredjenje-ponuda/{comparison}/formule', [\App\Http\Controllers\OfferComparisonController::class, 'refreshFormulas'])
        ->name('offer-comparison.formulas.refresh');
    Route::post('/poredjenje-ponuda/{comparison}/rekapitulacija/obracun', [\App\Http\Controllers\OfferComparisonController::class, 'calculateListFiRecap'])
        ->name('offer-comparison.recap.calculate');
    Route::post('/poredjenje-ponuda/{comparison}/rekapitulacija/opis', [\App\Http\Controllers\OfferComparisonController::class, 'saveRecapGroupOpis'])
        ->name('offer-comparison.recap.opis');
    Route::post('/poredjenje-ponuda/{comparison}/dokument-obrade', [\App\Http\Controllers\OfferComparisonController::class, 'downloadObradaDokument'])
        ->name('offer-comparison.obrada-dokument');
    Route::post('/poredjenje-ponuda/{comparison}/export-bid-prices', [\App\Http\Controllers\OfferComparisonController::class, 'exportBidPrices'])
        ->name('offer-comparison.export-bid-prices');
    Route::get('/poredjenje-ponuda/{comparison}/izlazna-zip', [\App\Http\Controllers\OfferComparisonController::class, 'downloadStyledIzlazna'])
        ->name('offer-comparison.izlazna-zip');
    Route::get('/poredjenje-ponuda/{comparison}/tender-pack-docs', [\App\Http\Controllers\OfferComparisonController::class, 'tenderPackDocsJson'])
        ->name('offer-comparison.tender-pack-docs');
    Route::post('/poredjenje-ponuda/{comparison}/izlazna-ponuda', [\App\Http\Controllers\OfferComparisonController::class, 'formIzlazna'])
        ->name('offer-comparison.form-izlazna');
    Route::post('/poredjenje-ponuda/{comparison}/osnovni-predmer', [\App\Http\Controllers\OfferComparisonController::class, 'formOsnovniPredmer'])
        ->name('offer-comparison.form-osnovni-predmer');
    Route::post('/poredjenje-ponuda/{comparison}/sheets', [\App\Http\Controllers\OfferComparisonController::class, 'updateSheets'])
        ->name('offer-comparison.sheets');
    Route::post('/poredjenje-ponuda/{comparison}/sheet-ready', [\App\Http\Controllers\OfferComparisonController::class, 'toggleSheetReady'])
        ->name('offer-comparison.sheet-ready');
    Route::post('/poredjenje-ponuda/{comparison}/bids/{bid}/pdf-boq/extract', [\App\Http\Controllers\OfferComparisonController::class, 'extractBidPdfBoq'])
        ->name('offer-comparison.bids.pdf-boq.extract');
    Route::post('/poredjenje-ponuda/{comparison}/bids/{bid}/pdf-boq/confirm', [\App\Http\Controllers\OfferComparisonController::class, 'confirmBidPdfBoq'])
        ->name('offer-comparison.bids.pdf-boq.confirm');
    Route::post('/poredjenje-ponuda/{comparison}/bids/manual', [\App\Http\Controllers\OfferComparisonController::class, 'storeManualBid'])
        ->name('offer-comparison.bids.manual');
    Route::post('/poredjenje-ponuda/{comparison}/bids/{bid}/manual-lines', [\App\Http\Controllers\OfferComparisonController::class, 'storeManualLines'])
        ->name('offer-comparison.bids.manual-lines');
    Route::post('/poredjenje-ponuda/{comparison}/lines/manual', [\App\Http\Controllers\OfferComparisonController::class, 'storeManualPredmerLine'])
        ->name('offer-comparison.lines.manual');
    Route::post('/poredjenje-ponuda/{comparison}/izlazna-draft', [\App\Http\Controllers\OfferComparisonController::class, 'saveIzlaznaDraft'])
        ->name('offer-comparison.izlazna-draft.save');
    Route::post('/poredjenje-ponuda/{comparison}/izlazna-draft/{draft}/kopija', [\App\Http\Controllers\OfferComparisonController::class, 'copyIzlaznaDraft'])
        ->name('offer-comparison.izlazna-draft.copy');
    Route::post('/poredjenje-ponuda/{comparison}/izlazna-draft/{draft}/otvori', [\App\Http\Controllers\OfferComparisonController::class, 'openIzlaznaDraft'])
        ->name('offer-comparison.izlazna-draft.open');
    Route::post('/poredjenje-ponuda/{comparison}/izlazna-draft/{draft}/obrisi', [\App\Http\Controllers\OfferComparisonController::class, 'destroyIzlaznaDraft'])
        ->name('offer-comparison.izlazna-draft.destroy');
    Route::get('/poredjenje-ponuda/{comparison}/izlazna-draft/{draft}/{kind}', [\App\Http\Controllers\OfferComparisonController::class, 'downloadIzlaznaDraft'])
        ->where('kind', 'predmer|predracun')
        ->name('offer-comparison.izlazna-draft.download');
    Route::post('/poredjenje-ponuda/{comparison}/izlazna-draft/{draft}/objavi', [\App\Http\Controllers\OfferComparisonController::class, 'publishIzlaznaDraft'])
        ->name('offer-comparison.izlazna-draft.publish');
    Route::post('/poredjenje-ponuda/{comparison}/obrisi', [\App\Http\Controllers\OfferComparisonController::class, 'destroy'])
        ->name('offer-comparison.destroy');
});

Route::middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])->group(function () {
Route::post('/analiza-ponuda/saglasnost/{ponudaDokument}', [AnalizaPonudaController::class, 'uploadSaglasnost'])
    ->middleware('auth')
    ->name('analiza.saglasnost.upload');
Route::get('/analiza-ponuda/anotacija/{ponudaDokument}/preview', [AnalizaPonudaController::class, 'previewDokumentZaAnotaciju'])
    ->middleware('auth')
    ->name('analiza.anotacija.preview');
Route::post('/analiza-ponuda/anotacija/{ponudaDokument}/drive-copy', [AnalizaPonudaController::class, 'copyDokumentZaIzmenuNaDrive'])
    ->middleware('auth')
    ->name('analiza.anotacija.drive-copy');
Route::post('/analiza-ponuda/anotacija/{ponudaDokument}', [AnalizaPonudaController::class, 'saveAnotacija'])
    ->middleware('auth')
    ->name('analiza.anotacija.save');

Route::post('/analiza-ponuda/update-kategorije/{ponuda}', [AnalizaPonudaController::class, 'updateKategorije'])
    ->middleware('auth')
    ->name('analiza.update-kategorije');
Route::post('/analiza-ponuda/revidovanje/{ponuda}', [AnalizaPonudaController::class, 'setRevidovanje'])
    ->middleware('auth')
    ->name('analiza.set-revidovanje');
Route::post('/analiza-ponuda/dokument/{ponudaDokument}/odobri', [AnalizaPonudaController::class, 'odobriDokument'])
    ->middleware('auth')
    ->name('analiza.dokument.odobri');

Route::post('/analiza-ponuda/{tender}/dodaj-ponudu', [AnalizaPonudaController::class, 'dodajPonudu'])
    ->name('analiza.dodaj-ponudu');

Route::post('/tender/{tender}/grupa/{grupa}/odobri', [AnalizaPonudaController::class, 'odobriPonude'])
    ->name('ponude.odobri');

Route::post('/plan/set-odobrena', [PlanUgovaranjaController::class, 'setOdobrena']);
});

Route::get('/ajax/search-grupa', [KategorijeRadovaController::class, 'searchGrupa']);
Route::get('/ajax/search-kategorije', [KategorijeRadovaController::class, 'searchKategorije'])
    ->name('ajax.search-kategorije');
Route::post('/ajax/kategorije', [KategorijeRadovaController::class, 'storeQuick'])
    ->middleware('auth')
    ->name('ajax.kategorije.store');
Route::get('/ajax/vrste-radova/{grupaId}', [KategorijeRadovaController::class, 'searchVrsteByGrupa']);
Route::get('/ajax/pozicije-radova/{vrstaId}', [KategorijeRadovaController::class, 'searchPozicije']);
Route::get('/ajax/podpozicije-radova/{pozicijaId}', [KategorijeRadovaController::class, 'searchPodpozicije']);

Route::middleware(['auth'])->group(function () {
    Route::get('/partners', [PoslovniPartnerController::class, 'index'])->name('partners.index');
    Route::get('/partners/create', [PoslovniPartnerController::class, 'create'])->name('partners.create');
    Route::post('/partners', [PoslovniPartnerController::class, 'store'])->name('partners.store');
    Route::get('/partners/export-template', [PoslovniPartnerController::class, 'exportTemplate'])->name('partners.export-template');
    Route::get('/partners/import', [PoslovniPartnerController::class, 'importForm'])->name('partners.import.form');
    Route::post('/partners/import', [PoslovniPartnerController::class, 'import'])->name('partners.import');
    Route::get('/partners/{partner}/edit', [PoslovniPartnerController::class, 'edit'])->name('partners.edit');
    Route::put('/partners/{partner}', [PoslovniPartnerController::class, 'update'])->name('partners.update');
    // POST path for Loopia/shared hosting where DELETE spoofing 404s.
    Route::delete('/partners/{partner}', [PoslovniPartnerController::class, 'destroy']);
    Route::post('/partners/{partner}/delete', [PoslovniPartnerController::class, 'destroy'])->name('partners.destroy');
    Route::get(
        '/poslovni-partner/{partner}',
        [PoslovniPartnerController::class, 'panel']
    )->name('poslovni-partner.panel');

    // Admin partners meta management
    Route::get('/admin/partners/meta', [\App\Http\Controllers\Admin\PartnerMetaController::class, 'index'])
        ->name('admin.partners.meta.index');
    Route::post('/admin/partners/meta', [\App\Http\Controllers\Admin\PartnerMetaController::class, 'store'])
        ->name('admin.partners.meta.store');
    Route::delete('/admin/partners/meta', [\App\Http\Controllers\Admin\PartnerMetaController::class, 'destroy'])
        ->name('admin.partners.meta.destroy');

    Route::post('partner/{partner}/kontakt', [PoslovniPartnerController::class, 'dodajKontakt'])
        ->name('partner.kontakt.store');

    Route::put('partner/{partner}/kontakt/{kontakt}', [PoslovniPartnerController::class, 'updateKontakt'])
        ->name('partner.kontakt.update');
});

Route::post('partner/{partner}/rating', [PoslovniPartnerController::class, 'upsertRating'])
    ->name('partner.rating.upsert');

Route::post('partner/{partner}/kategorije', [PoslovniPartnerController::class, 'dodajKategoriju'])
    ->name('partner.kategorije.store');

Route::delete('partner/{partner}/kategorije/{kategorija}', [PoslovniPartnerController::class, 'ukloniKategoriju'])
    ->name('partner.kategorije.destroy');


// Route::prefix('tenders')->group(function () {
//     Route::get('{tender}/folder/{path?}', [TenderController::class, 'folder'])->name('tender.folder');
//     Route::post('{tender}/upload', [TenderController::class, 'upload'])->name('google.upload');
//     Route::post('{tender}/create-folder', [TenderController::class, 'createFolder'])->name('create.folder'); 
// });
Route::prefix('admin/kategorije')->group(function () {
    // Route::get('/', [KategorijeRadovaController::class, 'index'])->name('kategorije.index');

    Route::post('/grupa', [KategorijeController::class, 'storeGrupa'])->name('kategorije.grupa.store');
    Route::post('/vrsta', [KategorijeController::class, 'storeVrsta'])->name('kategorije.vrsta.store');
    Route::post('/pozicija', [KategorijeController::class, 'storePozicija'])->name('kategorije.pozicija.store');
    Route::post('/podpozicija', [KategorijeController::class, 'storePodpozicija'])->name('kategorije.podpozicija.store');
    Route::get('/next-sifra', [KategorijeController::class, 'nextSifra'])->name('kategorije.next_sifra');
});

Route::get('/kategorije', [KategorijeController::class, 'index'])->name('kategorije.index');
Route::get('/kategorije/spisak', [KategorijeController::class, 'spisak'])->name('kategorije.spisak');
Route::get('/kategorije/export', [KategorijeController::class, 'export'])->name('kategorije.export');

Route::post('/tender-ponuda/update-status', [TenderController::class, 'updatePonudaStatus'])
    ->middleware(['auth', \App\Http\Middleware\BlockTenderCommercialAccess::class])
    ->name('tender-ponuda.update-status');

Route::post('/plan-ugovaranja/{plan}/files-upload', [PlanUgovaranjaController::class, 'uploadFiles'])
    ->name('plan.files.upload');

// POST paths (…/update, …/delete) for Loopia/shared hosting where PUT/DELETE spoofing 404s.
Route::middleware(['auth'])->group(function () {
    Route::put('/kategorije/grupa/{grupa}', [KategorijeController::class, 'updateGrupa']);
    Route::put('/kategorije/vrsta/{vrsta}', [KategorijeController::class, 'updateVrsta']);
    Route::put('/kategorije/pozicija/{pozicija}', [KategorijeController::class, 'updatePozicija']);
    Route::put('/kategorije/podpozicija/{podpozicija}', [KategorijeController::class, 'updatePodpozicija']);

    Route::post('/kategorije/grupa/{grupa}/update', [KategorijeController::class, 'updateGrupa'])->name('kategorije.grupa.update');
    Route::post('/kategorije/vrsta/{vrsta}/update', [KategorijeController::class, 'updateVrsta'])->name('kategorije.vrsta.update');
    Route::post('/kategorije/pozicija/{pozicija}/update', [KategorijeController::class, 'updatePozicija'])->name('kategorije.pozicija.update');
    Route::post('/kategorije/podpozicija/{podpozicija}/update', [KategorijeController::class, 'updatePodpozicija'])->name('kategorije.podpozicija.update');

    Route::delete('/kategorije/grupa/{grupa}', [KategorijeController::class, 'deleteGrupa']);
    Route::delete('/kategorije/vrsta/{vrsta}', [KategorijeController::class, 'deleteVrsta']);
    Route::delete('/kategorije/pozicija/{pozicija}', [KategorijeController::class, 'deletePozicija']);
    Route::delete('/kategorije/podpozicija/{podpozicija}', [KategorijeController::class, 'deletePodpozicija']);

    Route::post('/kategorije/grupa/{grupa}/delete', [KategorijeController::class, 'deleteGrupa'])->name('kategorije.grupa.delete');
    Route::post('/kategorije/vrsta/{vrsta}/delete', [KategorijeController::class, 'deleteVrsta'])->name('kategorije.vrsta.delete');
    Route::post('/kategorije/pozicija/{pozicija}/delete', [KategorijeController::class, 'deletePozicija'])->name('kategorije.pozicija.delete');
    Route::post('/kategorije/podpozicija/{podpozicija}/delete', [KategorijeController::class, 'deletePodpozicija'])->name('kategorije.podpozicija.delete');
});

Route::get('/faktura-ulazna/{project}', [SituacijaUlaznaController::class, 'index'])->name('lista-faktura-ulazna');
Route::post('/faktura-ulazna/{project}', [SituacijaUlaznaController::class, 'store'])->name('faktura-ulazna.store');
Route::get('/faktura-ulazna/{project}/obracun-preview', [SituacijaUlaznaController::class, 'obracunPreview'])->name('faktura-ulazna.obracun-preview');
Route::put('/faktura-ulazna/{project}/{situacija}', [SituacijaUlaznaController::class, 'update'])->name('faktura-ulazna.update');
Route::delete('/faktura-ulazna/{project}/{situacija}', [SituacijaUlaznaController::class, 'destroy'])->name('faktura-ulazna.destroy');
Route::post('/faktura-ulazna/{project}/generate-invoice', [SituacijaUlaznaController::class, 'generateInvoice'])->name('faktura-ulazna.generateInvoice');
Route::get('/faktura-ulazna/{project}/psit-lookup', [SituacijaUlaznaController::class, 'lookupPsit'])->name('faktura-ulazna.psit-lookup');
Route::get('/faktura-ulazna/{project}/psit-list', [SituacijaUlaznaController::class, 'listPsitInvoices'])->name('faktura-ulazna.psit-list');
Route::get('/faktura-ulazna/{project}/{kooperant}/kategorije', [SituacijaUlaznaController::class, 'getKategorijeByKooperant'])->name('faktura-ulazna.kooperant.kategorije');

Route::middleware(['auth'])->group(function () {
    Route::get('/situacija-izlazna/{project}', [SituacijaIzlaznaController::class, 'index'])->name('lista-situacija-izlazna');
    Route::post('/situacija-izlazna/{project}', [SituacijaIzlaznaController::class, 'store'])->name('situacija-izlazna.store');
    Route::put('/situacija-izlazna/{project}/{situacija}', [SituacijaIzlaznaController::class, 'update'])->name('situacija-izlazna.update');
    Route::delete('/situacija-izlazna/{project}/{situacija}', [SituacijaIzlaznaController::class, 'destroy'])->name('situacija-izlazna.destroy');
    Route::post('/situacija-izlazna/{project}/export-obracun-excel', [SituacijaIzlaznaController::class, 'exportObracunExcel'])->name('situacija-izlazna.export-obracun-excel');
    Route::get('/situacija-izlazna/{project}/{situacija}/obracun-excel', [SituacijaIzlaznaController::class, 'downloadSituacijaObracunExcel'])->name('situacija-izlazna.obracun-excel-download');
    Route::post('/situacija-izlazna/{project}/rekapitulacija-redovi', [SituacijaIzlaznaController::class, 'saveRekapitulacijaRedovi'])->name('situacija-izlazna.rekapitulacija-redovi');
    Route::get('/situacija-izlazna/{project}/obracun-preview', [SituacijaIzlaznaController::class, 'obracunPreview'])->name('situacija-izlazna.obracun-preview');
    Route::get('/situacija-izlazna/{project}/psit-lookup', [SituacijaIzlaznaController::class, 'lookupPsit'])->name('situacija-izlazna.psit-lookup');
    Route::get('/situacija-izlazna/{project}/psit-list', [SituacijaIzlaznaController::class, 'listPsitInvoices'])->name('situacija-izlazna.psit-list');
    Route::post('/situacija-izlazna/{project}/generate-invoice', [SituacijaIzlaznaController::class, 'generateInvoice'])->name('situacija.izlazna.generateInvoice');
});


require __DIR__ . '/auth.php';
require __DIR__ . '/google.php';

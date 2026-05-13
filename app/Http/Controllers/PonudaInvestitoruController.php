<?php

namespace App\Http\Controllers;

use App\Models\DinamikaIzvodjenja;
use App\Models\Kategorije\GrupaRadova;
use App\Models\PonudaInvestitoru;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\UgovorInvestitor;
use App\Services\MailService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PonudaInvestitoruController extends Controller
{
    /**
     * Kreiranje/slanje nove ponude investitoru.
     * Po dogovoru: Referent tehničke pripreme i Project Manager (plus admin/superadmin) mogu da šalju.
     */
    private const SEND_ROLES = [
        'admin', 'superadmin',
        'Referent tehnicke pripreme', 'Referent tehničke pripreme',
        'Project Manager',
    ];

    /**
     * Menjanje statusa (odobrena / odbijena / vraćena) i brisanje.
     */
    private const STATUS_ROLES = [
        'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor',
        'Koordinator projekta', 'Plan i analiza',
        'Project Manager',
    ];

    private function denyUnless(array $roles): void
    {
        $u = Auth::user();
        if (!$u || !$u->hasAnyRole($roles)) {
            abort(403, 'Nemate dozvolu za ovu akciju.');
        }
    }

    /**
     * Vrati partnera-investitora vezanog za projekat (kroz UgovorInvestitor, ako postoji).
     */
    private function defaultInvestitor(Project $project): ?PoslovniPartner
    {
        $ug = UgovorInvestitor::where('project_id', $project->id)
            ->with('poslovniPartner')
            ->orderByDesc('id')
            ->first();
        if ($ug && $ug->poslovniPartner) {
            return $ug->poslovniPartner;
        }
        return null;
    }

    public function index(Project $project)
    {
        // Lista je vidljiva svima koji su prijavljeni (svi članovi projekta).
        // Kreiranje i menjanje statusa imaju posebne uloge.
        if (!auth()->check()) {
            abort(403);
        }

        $ponude = PonudaInvestitoru::where('project_id', $project->id)
            ->with([
                'investitor:id,naziv,pib,email',
                'grupaRadova:id,sifra,naziv',
                'vrstaRadova:id,sifra,naziv,grupa_radova_id',
                'pozicijaRadova:id,sifra,naziv,vrsta_radova_id',
                'dinamikaIzvodjenja:id,project_id,verzija_br,opis_radova',
                'sentBy:id,name',
                'statusChangedBy:id,name',
            ])
            ->orderByDesc('id')
            ->paginate(20);

        $summary = [
            'poslata'  => PonudaInvestitoru::where('project_id', $project->id)->where('status', 'poslata')->count(),
            'odobrena' => PonudaInvestitoru::where('project_id', $project->id)->where('status', 'odobrena')->count(),
            'odbijena' => PonudaInvestitoru::where('project_id', $project->id)->where('status', 'odbijena')->count(),
        ];

        $user = auth()->user();
        $canSend   = $user && $user->hasAnyRole(self::SEND_ROLES);
        $canStatus = $user && $user->hasAnyRole(self::STATUS_ROLES);
        $canDelete = $user && $user->hasAnyRole(['admin', 'superadmin', 'Koordinator projekta']);

        return view('ponude_investitoru.index', compact('project', 'ponude', 'summary', 'canSend', 'canStatus', 'canDelete'));
    }

    public function create(Project $project, Request $request)
    {
        $this->denyUnless(self::SEND_ROLES);

        $defaultInvestitor = $this->defaultInvestitor($project);
        $grupeRadova = GrupaRadova::orderBy('sifra')->get(['id', 'sifra', 'naziv']);

        // Prefill iz stavke dinamike izvođenja (kad se klikne "Pošalji ponudu investitoru" sa Dinamike)
        $dinamika = null;
        $prefill = [
            'dinamika_izvodjenja_id' => null,
            'dopunska_ponuda' => false,
            'grupa_radova_id' => null,
            'vrsta_radova_id' => null,
            'pozicija_radova_id' => null,
            'naslov' => null,
            'predmet' => null,
            'vrednost' => null,
            'email_subject' => null,
        ];

        $dinamikaId = (int) $request->query('dinamika_id', 0);
        if ($dinamikaId > 0) {
            $dinamika = DinamikaIzvodjenja::where('project_id', $project->id)
                ->where('id', $dinamikaId)
                ->with(['grupaRadova:id,sifra,naziv', 'vrstaRadova:id,sifra,naziv', 'pozicijaRadova:id,sifra,naziv'])
                ->first();

            if ($dinamika) {
                $grupaTxt = $dinamika->grupaRadova ? trim(($dinamika->grupaRadova->sifra ?? '') . ' ' . ($dinamika->grupaRadova->naziv ?? '')) : '';
                $opisShort = (string) ($dinamika->opis_radova ?: $grupaTxt ?: ('Dopunski radovi #' . $dinamika->id));

                $prefill['dinamika_izvodjenja_id'] = $dinamika->id;
                $prefill['dopunska_ponuda'] = true;
                $prefill['grupa_radova_id'] = $dinamika->grupa_radova_id;
                $prefill['vrsta_radova_id'] = $dinamika->vrsta_radova_id;
                $prefill['pozicija_radova_id'] = $dinamika->pozicija_radova_id;
                $prefill['naslov'] = \Illuminate\Support\Str::limit('Dopunska ponuda – ' . $opisShort, 250, '');
                $prefill['predmet'] = trim((string) $dinamika->opis_radova) ?: null;
                $prefill['vrednost'] = $dinamika->planirana_vrednost_radova;
                $prefill['email_subject'] = 'Ponuda za dopunske radove – ' . $project->name
                    . ($grupaTxt !== '' ? ' (' . \Illuminate\Support\Str::limit($grupaTxt, 80) . ')' : '');
            }
        }

        // Kontakti iz Matrice komunikacije za projekat — koriste se za izbor To/CC.
        $kontakti = \App\Models\CommunicationPlan::where('project_id', $project->id)
            ->where(function ($q) {
                $q->whereNull('inactive')->orWhere('inactive', false);
            })
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('contributor_role')
            ->orderBy('name')
            ->get(['id', 'company_name', 'contributor_role', 'position', 'name', 'email']);

        // Sve jedinstvene uloge koje već postoje u matrici (za filter po ulozi)
        $uloge = $kontakti->pluck('contributor_role')
            ->filter(fn ($v) => !empty($v))
            ->unique()
            ->sort()
            ->values();

        return view('ponude_investitoru.create', compact('project', 'defaultInvestitor', 'grupeRadova', 'kontakti', 'uloge', 'dinamika', 'prefill'));
    }

    public function store(Request $request, Project $project)
    {
        $this->denyUnless(self::SEND_ROLES);

        $data = $request->validate([
            'investitor_partner_id' => 'nullable|integer|exists:poslovni_partners,id',
            'grupa_radova_id'       => 'nullable|integer|exists:grupa_radovas,id',
            'vrsta_radova_id'       => 'nullable|integer|exists:vrsta_radovas,id',
            'pozicija_radova_id'    => 'nullable|integer|exists:pozicija_radovas,id',
            'dinamika_izvodjenja_id' => 'nullable|integer|exists:dinamika_izvodjenjas,id',
            'dopunska_ponuda'       => 'nullable|boolean',
            'naslov'                => 'required|string|max:255',
            'predmet'               => 'nullable|string',
            'napomene'              => 'nullable|string',
            'vrednost'              => 'nullable',
            'valuta'                => 'nullable|string|max:10',
            'rok_vazenja'           => 'nullable|date',
            'email_to'              => 'required|email',
            'email_cc'              => 'nullable|array',
            'email_cc.*'            => 'nullable|email',
            'email_subject'         => 'required|string|max:255',
            'email_body'            => 'required|string',
            'google_drive_link'     => 'nullable|string|max:2000',
            'file'                  => 'nullable|file|max:20480',
            'send_email'            => 'nullable',
        ]);

        if (!empty($data['vrednost']) && is_string($data['vrednost'])) {
            $v = str_replace(["\xc2\xa0", ' ', '.'], ['', '', ''], $data['vrednost']);
            $v = str_replace(',', '.', $v);
            $data['vrednost'] = is_numeric($v) ? $v : null;
        }

        $localPath = null;
        if ($request->hasFile('file')) {
            $localPath = $request->file('file')->store('ponude-investitoru/' . $project->id, 'public');
        }

        $googleDriveFileId = null;
        if (!empty($data['google_drive_link'])) {
            if (preg_match('~/d/([A-Za-z0-9_-]{20,})~', $data['google_drive_link'], $m)) {
                $googleDriveFileId = $m[1];
            } elseif (preg_match('~[?&]id=([A-Za-z0-9_-]{20,})~', $data['google_drive_link'], $m)) {
                $googleDriveFileId = $m[1];
            } else {
                $googleDriveFileId = (string) $data['google_drive_link'];
            }
        }

        $ccList = [];
        if (!empty($data['email_cc'])) {
            $ccList = collect($data['email_cc'])
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $ponuda = PonudaInvestitoru::create([
            'project_id'            => $project->id,
            'investitor_partner_id' => $data['investitor_partner_id'] ?? null,
            'grupa_radova_id'       => $data['grupa_radova_id'] ?? null,
            'vrsta_radova_id'       => $data['vrsta_radova_id'] ?? null,
            'pozicija_radova_id'    => $data['pozicija_radova_id'] ?? null,
            'dinamika_izvodjenja_id' => $data['dinamika_izvodjenja_id'] ?? null,
            'dopunska_ponuda'       => !empty($data['dopunska_ponuda']),
            'naslov'                => $data['naslov'],
            'predmet'               => $data['predmet'] ?? null,
            'napomene'              => $data['napomene'] ?? null,
            'vrednost'              => $data['vrednost'] ?? null,
            'valuta'                => $data['valuta'] ?? null,
            'rok_vazenja'           => $data['rok_vazenja'] ?? null,
            'status'                => 'poslata',
            'datum_slanja'          => now(),
            'email_to'              => $data['email_to'],
            'email_cc'              => $ccList ? implode(', ', $ccList) : null,
            'email_subject'         => $data['email_subject'],
            'email_body'            => $data['email_body'],
            'google_drive_file_id'  => $googleDriveFileId,
            'lokalni_attach_path'   => $localPath,
            'sent_by_user_id'       => Auth::id(),
        ]);

        $shouldSend = $request->boolean('send_email', true);
        if ($shouldSend) {
            try {
                $user = Auth::user();
                if (!$user || !$user->google_refresh_token) {
                    throw new \Exception('Korisnik nema povezan Gmail nalog.');
                }

                $bodyHtml = $this->buildEmailBody($data['email_body'], $ponuda, $googleDriveFileId);

                $attachments = [];
                if ($localPath) {
                    $attachments[] = Storage::disk('public')->path($localPath);
                }

                app(MailService::class)->sendUpit(
                    $user,
                    $data['email_to'],
                    $data['email_subject'],
                    $bodyHtml,
                    $attachments,
                    $ccList,
                    true
                );
            } catch (\Throwable $e) {
                Log::error('Greška pri slanju ponude investitoru: ' . $e->getMessage(), [
                    'ponuda_id' => $ponuda->id,
                ]);
                return redirect()->route('ponude-investitoru.index', $project->id)
                    ->with('warning', 'Ponuda je sačuvana, ali nije poslata emailom: ' . $e->getMessage());
            }
        }

        return redirect()->route('ponude-investitoru.index', $project->id)
            ->with('success', 'Ponuda je ' . ($shouldSend ? 'poslata i ' : '') . 'sačuvana.');
    }

    public function updateStatus(Request $request, PonudaInvestitoru $ponuda)
    {
        $this->denyUnless(self::STATUS_ROLES);

        $data = $request->validate([
            'status' => 'required|in:poslata,odobrena,odbijena',
            'status_napomena' => 'nullable|string|max:5000',
        ]);

        $ponuda->fill([
            'status' => $data['status'],
            'status_napomena' => $data['status_napomena'] ?? null,
            'datum_odgovora' => in_array($data['status'], ['odobrena', 'odbijena']) ? now() : null,
            'status_changed_by_user_id' => Auth::id(),
        ]);
        $ponuda->save();

        return back()->with('success', 'Status ponude je promenjen u: ' . $ponuda->status_label);
    }

    public function destroy(PonudaInvestitoru $ponuda)
    {
        $this->denyUnless(self::STATUS_ROLES);

        if ($ponuda->lokalni_attach_path && Storage::disk('public')->exists($ponuda->lokalni_attach_path)) {
            Storage::disk('public')->delete($ponuda->lokalni_attach_path);
        }
        $projectId = $ponuda->project_id;
        $ponuda->delete();

        return redirect()->route('ponude-investitoru.index', $projectId)
            ->with('success', 'Ponuda je obrisana.');
    }

    private function buildEmailBody(string $userBody, PonudaInvestitoru $ponuda, ?string $googleDriveFileId): string
    {
        $parts = [];
        $parts[] = nl2br(e($userBody));

        $meta = [];
        if ($ponuda->naslov)   { $meta[] = '<strong>Predmet:</strong> ' . e($ponuda->naslov); }
        if ($ponuda->vrednost !== null && $ponuda->vrednost > 0) {
            $meta[] = '<strong>Vrednost:</strong> ' . number_format((float) $ponuda->vrednost, 2, ',', '.') . ' ' . e((string) $ponuda->valuta);
        }
        if ($ponuda->rok_vazenja) {
            $meta[] = '<strong>Rok važenja:</strong> ' . Carbon::parse($ponuda->rok_vazenja)->format('d.m.Y');
        }

        if (!empty($meta)) {
            $parts[] = '<hr style="border:0;border-top:1px solid #ddd;margin:12px 0;">';
            $parts[] = '<div>' . implode('<br>', $meta) . '</div>';
        }

        if ($googleDriveFileId) {
            $url = 'https://drive.google.com/file/d/' . $googleDriveFileId . '/view';
            $parts[] = '<p>📎 <a href="' . e($url) . '" target="_blank" rel="noopener">Pogledaj ponudu na Google Drive</a></p>';
        }

        return implode("\n", $parts);
    }
}

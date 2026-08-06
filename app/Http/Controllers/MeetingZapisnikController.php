<?php

namespace App\Http\Controllers;

use App\Models\MeetingZapisnik;
use App\Models\Project;
use App\Services\Meeting\ZapisnikDocxExporter;
use App\Services\Whisper\WhisperApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MeetingZapisnikController extends Controller
{
    public function __construct(
        private readonly WhisperApiClient $whisper,
        private readonly ZapisnikDocxExporter $exporter,
    ) {}

    public function index(Request $request)
    {
        $projectId = $request->integer('project_id') ?: null;
        $project = $projectId ? Project::query()->find($projectId) : null;

        $items = MeetingZapisnik::query()
            ->with('project:id,name')
            ->where('user_id', $request->user()->id)
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->latest()
            ->limit(30)
            ->get();

        $projects = Project::query()
            ->where('status', 'aktivan')
            ->orderBy('name')
            ->get(['id', 'name']);

        $whisperHealth = $this->whisper->enabled() ? $this->whisper->health() : ['status' => 'disabled'];

        return view('meeting.zapisnik-index', compact('items', 'projects', 'project', 'whisperHealth'));
    }

    public function create(Request $request)
    {
        $projectId = $request->integer('project_id') ?: null;
        $project = $projectId ? Project::query()->find($projectId) : null;

        $zapisnik = MeetingZapisnik::query()->create([
            'project_id' => $project?->id,
            'user_id' => $request->user()->id,
            'title' => 'Zapisnik sa sastanka'.($project ? ' — '.$project->name : ''),
            'meeting_date' => now()->toDateString(),
            'export_format' => 'docx',
            'status' => 'draft',
            'attachments' => [],
        ]);

        return redirect()->route('meeting.zapisnik.show', $zapisnik);
    }

    public function show(MeetingZapisnik $zapisnik)
    {
        $this->authorizeOwner($zapisnik);
        $zapisnik->load('project:id,name');

        $projects = Project::query()
            ->where('status', 'aktivan')
            ->orderBy('name')
            ->get(['id', 'name']);

        $whisperHealth = $this->whisper->enabled() ? $this->whisper->health() : ['status' => 'disabled'];

        return view('meeting.zapisnik-wizard', compact('zapisnik', 'projects', 'whisperHealth'));
    }

    public function uploadAudio(Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeOwner($zapisnik);

        $maxMb = (int) config('whisper.max_upload_mb', 200);
        $request->validate([
            'audio' => 'required|file|max:'.($maxMb * 1024),
        ]);

        $file = $request->file('audio');
        $dir = 'meeting-zapisnici/'.$zapisnik->id;
        $stored = $file->storeAs($dir, 'audio_'.Str::random(8).'.'.$file->getClientOriginalExtension(), 'local');
        $absolute = Storage::disk('local')->path($stored);

        if ($zapisnik->audio_path && Storage::disk('local')->exists($zapisnik->audio_path)) {
            Storage::disk('local')->delete($zapisnik->audio_path);
        }

        $zapisnik->update([
            'audio_path' => $stored,
            'audio_original_name' => $file->getClientOriginalName(),
            'whisper_job_id' => null,
            'whisper_status' => 'uploading',
            'transcript_raw' => null,
            'status' => 'transcribing',
        ]);

        try {
            $job = $this->whisper->submit($absolute, $file->getClientOriginalName());
            $zapisnik->update([
                'whisper_job_id' => $job['job_id'],
                'whisper_status' => $job['status'],
            ]);
        } catch (\Throwable $e) {
            $zapisnik->update([
                'whisper_status' => 'error',
                'status' => 'draft',
            ]);

            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('meeting.zapisnik.show', $zapisnik)
            ->with('success', 'Audio je poslat na Whisper. Sačekaj transkript…');
    }

    public function whisperStatus(MeetingZapisnik $zapisnik)
    {
        $this->authorizeOwner($zapisnik);

        if (! $zapisnik->whisper_job_id) {
            return response()->json([
                'status' => $zapisnik->whisper_status ?: 'none',
                'transcript' => $zapisnik->transcript,
            ]);
        }

        try {
            $job = $this->whisper->job($zapisnik->whisper_job_id);
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'error' => $e->getMessage()], 502);
        }

        $status = (string) ($job['status'] ?? 'unknown');
        $zapisnik->whisper_status = $status;

        if ($status === 'done') {
            $text = (string) data_get($job, 'result.text', '');
            if ($text !== '') {
                $zapisnik->transcript_raw = $text;
                // Dok nema AI obrade, transcript = sirovi; AI kasnije piše u transcript.
                if (! in_array((string) $zapisnik->status, ['ready'], true)
                    || trim((string) $zapisnik->transcript) === '') {
                    $zapisnik->transcript = $text;
                }
                if ((string) $zapisnik->status !== 'ready') {
                    $zapisnik->status = 'transcribed';
                }
            }
        } elseif ($status === 'error') {
            $zapisnik->status = 'draft';
        }

        $zapisnik->save();

        return response()->json([
            'status' => $status,
            'queue_position' => $job['queue_position'] ?? null,
            'error' => $job['error'] ?? null,
            'transcript' => $zapisnik->transcript_raw ?: $zapisnik->transcript,
            'duration_sec' => $job['duration_sec'] ?? data_get($job, 'result.duration'),
        ]);
    }

    public function saveFormat(Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeOwner($zapisnik);

        $data = $request->validate([
            'project_id' => 'nullable|exists:projects,id',
            'title' => 'nullable|string|max:255',
            'meeting_date' => 'nullable|date',
            'location' => 'nullable|string|max:255',
            'participants' => 'nullable|string|max:5000',
            'agenda' => 'nullable|string|max:20000',
            'transcript' => 'nullable|string|max:500000',
            'conclusions' => 'nullable|string|max:50000',
            'action_items' => 'nullable|string|max:50000',
            'export_format' => 'required|in:docx,pdf',
        ]);

        $zapisnik->fill($data);
        if (filled($zapisnik->transcript) || filled($zapisnik->conclusions)) {
            $zapisnik->status = 'ready';
        }
        $zapisnik->save();

        return redirect()
            ->route('meeting.zapisnik.show', $zapisnik)
            ->with('success', 'Format zapisnika sačuvan. Nastavi na priloge ili preuzmi dokument.');
    }

    public function aiFormat(\Illuminate\Http\Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeOwner($zapisnik);

        // Uvek preferiraj sačuvan Whisper (transcript_raw), da AI ne „sredi“ već loš AI tekst.
        $fromForm = trim((string) $request->input('transcript', ''));
        $rawStored = trim((string) ($zapisnik->transcript_raw ?? ''));
        $transcript = $rawStored !== '' ? $rawStored : ($fromForm !== '' ? $fromForm : trim((string) $zapisnik->transcript));
        if ($transcript === '') {
            return back()->with('error', 'Nema transkripta. Prvo korak 1: audio → Whisper.');
        }

        if ($rawStored === '') {
            $zapisnik->transcript_raw = $transcript;
            $zapisnik->save();
        }

        try {
            // 1) Tok sastanka: verno prepisivanje ASR → zapisnik (chunk + merge, bez izmišljanja).
            $discussion = $this->aiBuildDiscussionMinutes($zapisnik, $transcript);
            $discussion = $this->dedupeMinutesParagraphs($discussion);

            if ($discussion === ''
                || $this->looksLikeRawAsr($discussion)
                || $this->looksLikeGenericSpam($discussion)
                || $this->tooSimilarToRaw($discussion, $transcript)
            ) {
                return back()->with(
                    'error',
                    'AI nije uspeo da napravi dobar zapisnik (previše generičan, ponavljajući ili skoro isti kao ASR). '
                    .'Proveri Ollamu (OLLAMA_BASE_URL / model) i pokušaj ponovo. Sirovi Whisper transkript nije obrisan.'
                );
            }

            // 2) Agenda / zaključci / zadaci iz već sređenog toka (kratak JSON).
            $parsed = $this->aiExtractMetaFromMinutes($zapisnik, $discussion);
            $norm = $this->normalizeZapisnikAi($parsed, $discussion);
            $norm['transcript_clean'] = $discussion;

            if ($norm['conclusions'] === '') {
                $norm['conclusions'] = '- Nema jasno formulisanih zaključaka u transkriptu (proveri ručno).';
            }
            if ($norm['action_items'] === '') {
                $norm['action_items'] = '- TBD — Nema eksplicitno dodeljenih zadataka u transkriptu — rok TBD';
            }

            $zapisnik->update([
                'transcript' => $norm['transcript_clean'],
                'participants' => $norm['participants'] !== '' ? $norm['participants'] : $zapisnik->participants,
                'agenda' => $norm['agenda'] !== '' ? $norm['agenda'] : $zapisnik->agenda,
                'conclusions' => $norm['conclusions'],
                'action_items' => $norm['action_items'],
                'status' => 'ready',
            ]);
        } catch (\Throwable $e) {
            return back()->with('error', 'AI obrada nije uspela: '.$e->getMessage());
        }

        return redirect()
            ->route('meeting.zapisnik.show', $zapisnik)
            ->with('success', 'AI je prepisao tok sastanka u profesionalni zapisnik — proveri polja pa Word.');
    }

    /**
     * Glavni tok: ASR → profesionalni „Tok sastanka“ (verna sažeta rekonstrukcija).
     */
    private function aiBuildDiscussionMinutes(MeetingZapisnik $zapisnik, string $transcript): string
    {
        $chunks = $this->splitTranscriptChunks($transcript, 5500);
        $parts = [];
        $meta = 'Projekat: '.($zapisnik->project?->name ?: '—')
            ."\nDatum: ".($zapisnik->meeting_date?->format('d.m.Y') ?: '—')
            ."\nNaslov: ".($zapisnik->title ?: '—')
            ."\nUčesnici (ako su poznati): ".($zapisnik->participants ?: '—');

        foreach ($chunks as $i => $chunk) {
            $out = $this->aiRewriteChunkFaithful($meta, $chunk, $i + 1, count($chunks));
            if ($out !== '') {
                $parts[] = $out;
            }
        }

        $merged = trim(implode("\n\n", $parts));
        if ($merged === '') {
            return '';
        }

        if (count($parts) > 1 || $this->looksLikeGenericSpam($merged) || mb_strlen($merged) > 2500) {
            $edited = $this->aiEditorPassMerge($zapisnik, $merged);
            if ($edited !== '' && ! $this->looksLikeRawAsr($edited)) {
                return $edited;
            }
        }

        return $merged;
    }

    private function aiRewriteChunkFaithful(string $meta, string $chunk, int $n, int $total): string
    {
        $ollama = app(\App\Services\AI\Chat\OllamaChatService::class);
        $system = <<<'SYS'
Ti si zapisničar na građevinskom / projektnom sastanku (srpski).
Ulaz = SIROVI Whisper ASR (greške imena, „frljav“ govor).

Zadatak: za OVAJ deo napiši 3–8 KONKRETNIH pasusa zapisnika.

STROGA PRAVILA:
1) Samo činjenice koje se JASNO vide u ovom delu. Ako nije u tekstu — NE PIŠI.
2) ZABRANJENO izmišljati: banke, kredite, EU/eurozonu, konzalting, „preduzetništvo“, zemlje, ugovore, brojeve, firme — osim ako su eksplicitno u ASR.
3) Ispravi očigledne ASR greške samo kad je kontekst jasan (npr. imena ljudi, „project management“, „proizvod“). Ako nisi siguran — ostavi kako jeste ili izostavi.
4) ZABRANJENO šablon: ne počinji svaku rečenicu sa „Razmatrano je / Dogovoreno je / Istaknuto je“. Max 1× svaki od tih fraza u CELOM odgovoru.
5) ZABRANJENO ponavljati istu misao drugim rečima.
6) Piši konkretno: ko, šta, koja zemlja/projekat/uloga — imena iz teksta.
7) Bez JSON-a, bez naslova, bez markdown-a.

Loš primer (NE RADITI OVO):
„Razmatrano je potreba za koordinacijom… Dogovoreno je da se fokusira na revolving kredite…“

Dobar primer:
„Za projekat u Hrvatskoj dogovoreno je da se kontaktira arhitekta koja već ima iskustvo sa gradilištem. Predloženo je da se provere kontakti od Sonje, kao i Zorica i Nemanja zbog iskustva u tom segmentu.“
SYS;

        $user = $meta
            ."\n\n=== DEO {$n}/{$total} SIROVOG TRANSKRIPTA ===\n"
            .$chunk
            ."\n\n=== ZAPISNIK SAMO ZA OVAJ DEO (konkretno, bez izmišljanja) ===";

        $out = trim($ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ], null, null, [
            'temperature' => 0.15,
            'num_predict' => 2800,
            'max_context_chars' => 9000,
        ]));

        $out = preg_replace('/^```.*?\n|\n```$/u', '', $out) ?? $out;

        return trim($out);
    }

    /**
     * Spoji delove, ukloni ponavljanja i generički šum, zadrži samo stvarne teme.
     */
    private function aiEditorPassMerge(MeetingZapisnik $zapisnik, string $draft): string
    {
        $ollama = app(\App\Services\AI\Chat\OllamaChatService::class);
        $system = <<<'SYS'
Uredi nacrt zapisnika sastanka na srpskom.

URADI:
- Spoji iste teme u JEDAN pasus (npr. kadar/troškovi/HR ne smeju da se ponove 5 puta).
- Obriši prazne generičke rečenice tipa „ispuniti potrebe projekta uz minimalne troškove“ ako nemaju novu informaciju.
- Obriši rečenice koje izgledaju kao gibberish / ASR šum bez smisla.
- Zadrži konkretne dogovore, imena, zemlje, firme, zadatke.
- Struktura: kratki pasusi po temi (može numerisano 1) 2) 3)).
- NE dodaj nove teme koje nisu u nacrtu.
- Bez „Razmatrano je / Dogovoreno je / Istaknuto je“ u petlji — normalan poslovni stil.
- Bez JSON-a.
SYS;

        $user = 'Projekat: '.($zapisnik->project?->name ?: '—')
            ."\n\n=== NACRT (očisti i spoji) ===\n"
            .mb_substr($draft, 0, 14000)
            ."\n\n=== FINALNI TOK SASTANKA ===";

        $out = trim($ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ], null, null, [
            'temperature' => 0.1,
            'num_predict' => 4096,
            'max_context_chars' => 16000,
        ]));

        $out = preg_replace('/^```.*?\n|\n```$/u', '', $out) ?? $out;

        return trim($out);
    }

    /**
     * Iz gotovog toka izvuci meta polja (JSON) — ne piše ponovo diskusiju.
     *
     * @return array<string, mixed>
     */
    private function aiExtractMetaFromMinutes(MeetingZapisnik $zapisnik, string $minutes): array
    {
        $ollama = app(\App\Services\AI\Chat\OllamaChatService::class);
        $system = <<<'SYS'
Iz profesionalnog toka sastanka izvuci JSON (samo stringovi). Ne izmišljaj.
{
  "participants": "Ime1; Ime2",
  "agenda": "1. …\n2. …",
  "conclusions": "- …\n- …",
  "action_items": "- Ime — zadatak — rok"
}
Ako nema podataka za polje, stavi "".
SYS;

        $user = 'Naslov: '.($zapisnik->title ?: '—')
            ."\nUčesnici (sa forme): ".($zapisnik->participants ?: '—')
            ."\n\n=== TOK SASTANKA ===\n"
            .mb_substr($minutes, 0, 12000);

        $raw = $ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ], null, null, [
            'format' => 'json',
            'temperature' => 0.1,
            'num_predict' => 2048,
            'max_context_chars' => 14000,
        ]);

        $parsed = json_decode($raw, true);
        if (! is_array($parsed) && preg_match('/\{.*\}/s', $raw, $m)) {
            $parsed = json_decode($m[0], true);
        }

        return is_array($parsed) ? $parsed : [];
    }

    /**
     * @return list<string>
     */
    private function splitTranscriptChunks(string $transcript, int $maxChars): array
    {
        $transcript = trim($transcript);
        if (mb_strlen($transcript) <= $maxChars) {
            return [$transcript];
        }
        $parts = preg_split('/(?<=[.!?])\s+/u', $transcript) ?: [$transcript];
        $chunks = [];
        $buf = '';
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            $candidate = $buf === '' ? $p : ($buf.' '.$p);
            if (mb_strlen($candidate) > $maxChars && $buf !== '') {
                $chunks[] = $buf;
                $buf = $p;
            } else {
                $buf = $candidate;
            }
        }
        if ($buf !== '') {
            $chunks[] = $buf;
        }

        return $chunks !== [] ? $chunks : [$transcript];
    }

    private function looksLikeRawAsr(string $text): bool
    {
        $t = mb_strtolower(trim($text));
        if ($t === '' || mb_strlen($t) < 40) {
            return true;
        }
        $fillers = preg_match_all('/\b(znaš|znas|mislim|ajde|ovaj|ono|kažem|kazem|uhm+|hm+)\b/u', $t) ?: 0;
        $periods = preg_match_all('/[.!?]/u', $text) ?: 0;
        $len = mb_strlen($t);
        if ($fillers >= 6) {
            return true;
        }
        if ($len > 800 && $periods < 4) {
            return true;
        }
        if ($fillers >= 3 && $periods < 5 && $len > 400) {
            return true;
        }

        return false;
    }

    /**
     * Detektuje šablon-spam tipa beskonačno „Razmatrano je… Dogovoreno je…“.
     */
    private function looksLikeGenericSpam(string $text): bool
    {
        $t = mb_strtolower(trim($text));
        if ($t === '') {
            return true;
        }
        $templateHits = preg_match_all('/\b(razmatrano je|dogovoreno je|istaknuto je|predloženo je)\b/u', $t) ?: 0;
        $paras = preg_split('/\n\s*\n/u', trim($text)) ?: [];
        $paras = array_values(array_filter(array_map('trim', $paras)));
        $paraCount = max(1, count($paras));

        if ($templateHits >= 8) {
            return true;
        }
        if ($paraCount >= 6 && ($templateHits / $paraCount) >= 0.7) {
            return true;
        }

        $costLoop = preg_match_all('/minimaln\w*\s+trošk|smanjenj\w*\s+trošk|ograničen\w*\s+kadr/u', $t) ?: 0;
        if ($costLoop >= 4) {
            return true;
        }

        $norm = [];
        foreach ($paras as $p) {
            $n = preg_replace('/\s+/u', ' ', mb_strtolower($p)) ?? '';
            $n = mb_substr($n, 0, 120);
            if ($n !== '') {
                $norm[] = $n;
            }
        }
        if (count($norm) >= 5) {
            $unique = array_unique($norm);
            if (count($unique) / count($norm) < 0.55) {
                return true;
            }
        }

        return false;
    }

    private function tooSimilarToRaw(string $clean, string $raw): bool
    {
        $a = preg_replace('/\s+/u', ' ', mb_strtolower(trim($clean))) ?? '';
        $b = preg_replace('/\s+/u', ' ', mb_strtolower(trim($raw))) ?? '';
        if ($a === '' || $b === '') {
            return true;
        }
        similar_text($a, $b, $pct);

        return $pct >= 65.0;
    }

    /**
     * Ukloni skoro iste pasuse (chunk rewrite često duplira).
     */
    private function dedupeMinutesParagraphs(string $text): string
    {
        $paras = preg_split('/\n\s*\n/u', trim($text)) ?: [];
        $kept = [];
        $sigs = [];
        foreach ($paras as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            $sig = preg_replace('/\s+/u', ' ', mb_strtolower($p)) ?? '';
            $sig = mb_substr($sig, 0, 160);
            $dup = false;
            foreach ($sigs as $prev) {
                similar_text($sig, $prev, $pct);
                if ($pct >= 82.0) {
                    $dup = true;
                    break;
                }
            }
            if ($dup) {
                continue;
            }
            $sigs[] = $sig;
            $kept[] = $p;
        }

        return trim(implode("\n\n", $kept));
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return array{transcript_clean: string, participants: string, agenda: string, conclusions: string, action_items: string}
     */
    private function normalizeZapisnikAi(array $parsed, string $fallbackTranscript): array
    {
        $get = function (array $keys) use ($parsed) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $parsed) && $parsed[$key] !== null && $parsed[$key] !== '' && $parsed[$key] !== []) {
                    return $parsed[$key];
                }
                foreach ($parsed as $k => $v) {
                    if (mb_strtolower((string) $k) === mb_strtolower($key) && $v !== null && $v !== '' && $v !== []) {
                        return $v;
                    }
                }
            }

            return null;
        };

        return [
            'transcript_clean' => $this->aiFieldToText($get(['transcript_clean', 'diskusija', 'tok_sastanka', 'zapisnik', 'tekst']))
                ?: $fallbackTranscript,
            'participants' => str_replace("\n", '; ', $this->aiFieldToText($get(['participants', 'ucesnici', 'učesnici']))),
            'agenda' => $this->aiFieldToText($get(['agenda', 'teme', 'topics', 'dnevni_red'])),
            'conclusions' => $this->aiFieldToText($get(['conclusions', 'zakljucci', 'zaključci', 'findings'])),
            'action_items' => $this->aiFieldToText($get(['action_items', 'aktivnosti', 'actions', 'tasks', 'zadaci'])),
        ];
    }

    private function aiFieldToText(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (is_string($value)) {
            return trim($value);
        }
        if (is_array($value)) {
            $lines = [];
            foreach ($value as $item) {
                if ($item === null || $item === '') {
                    continue;
                }
                if (is_array($item)) {
                    $who = (string) ($item['who'] ?? $item['odgovoran'] ?? $item['assignee'] ?? 'TBD');
                    $what = (string) ($item['what'] ?? $item['task'] ?? $item['zadatak'] ?? $item['text'] ?? '');
                    $when = (string) ($item['due'] ?? $item['rok'] ?? $item['deadline'] ?? 'rok TBD');
                    if ($what !== '') {
                        $lines[] = '- '.$who.' — '.$what.' — '.$when;
                    } else {
                        $lines[] = '- '.implode('; ', array_filter(array_map('strval', $item)));
                    }
                } else {
                    $s = trim((string) $item);
                    $lines[] = str_starts_with($s, '-') ? $s : '- '.$s;
                }
            }

            return implode("\n", $lines);
        }

        return trim((string) $value);
    }

    public function uploadAttachments(Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeOwner($zapisnik);

        $request->validate([
            'images' => 'required|array|min:1|max:20',
            'images.*' => 'file|image|max:10240',
        ]);

        $attachments = is_array($zapisnik->attachments) ? $zapisnik->attachments : [];
        $dir = 'meeting-zapisnici/'.$zapisnik->id.'/prilozi';

        foreach ($request->file('images') as $file) {
            $stored = $file->storeAs(
                $dir,
                'img_'.Str::random(8).'.'.$file->getClientOriginalExtension(),
                'local'
            );
            $attachments[] = [
                'path' => Storage::disk('local')->path($stored),
                'disk_path' => $stored,
                'name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
            ];
        }

        $zapisnik->update(['attachments' => $attachments, 'status' => 'ready']);

        return redirect()
            ->route('meeting.zapisnik.show', $zapisnik)
            ->with('success', 'Prilozi dodati ('.count($request->file('images')).').');
    }

    public function removeAttachment(Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeOwner($zapisnik);
        $index = (int) $request->input('index', -1);
        $attachments = is_array($zapisnik->attachments) ? $zapisnik->attachments : [];

        if ($index < 0 || $index >= count($attachments)) {
            return back()->with('error', 'Prilog nije pronađen.');
        }

        $att = $attachments[$index];
        if (! empty($att['disk_path'])) {
            Storage::disk('local')->delete($att['disk_path']);
        }
        array_splice($attachments, $index, 1);
        $zapisnik->update(['attachments' => array_values($attachments)]);

        return back()->with('success', 'Prilog obrisan.');
    }

    public function export(MeetingZapisnik $zapisnik)
    {
        $this->authorizeOwner($zapisnik);

        if ($zapisnik->export_format === 'pdf') {
            return view('meeting.zapisnik-print', compact('zapisnik'));
        }

        $path = $this->exporter->exportToTempFile($zapisnik);
        $filename = 'Zapisnik_'.Str::slug($zapisnik->title ?: 'sastanak').'_'.now()->format('Ymd_His').'.docx';

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }

    private function authorizeOwner(MeetingZapisnik $zapisnik): void
    {
        abort_unless(
            (int) $zapisnik->user_id === (int) auth()->id()
            || auth()->user()?->hasAnyRole(['admin', 'superadmin']),
            403
        );
    }
}

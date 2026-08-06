<?php

namespace App\Http\Controllers;

use App\Models\MeetingZapisnik;
use App\Models\Project;
use App\Services\Meeting\ZapisnikDocxExporter;
use App\Services\Whisper\WhisperApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
                $zapisnik->transcript = $text;
                $zapisnik->status = 'transcribed';
            }
        } elseif ($status === 'error') {
            $zapisnik->status = 'draft';
        }

        $zapisnik->save();

        return response()->json([
            'status' => $status,
            'queue_position' => $job['queue_position'] ?? null,
            'error' => $job['error'] ?? null,
            'transcript' => $zapisnik->transcript,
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

    public function aiFormat(MeetingZapisnik $zapisnik)
    {
        $this->authorizeOwner($zapisnik);

        $transcript = trim((string) $zapisnik->transcript);
        if ($transcript === '') {
            return back()->with('error', 'Nema transkripta za AI obradu. Unesi ili sačekaj Whisper transkripciju.');
        }

        try {
            // Za dugačke ASR tekstove odmah idi na chunk rewrite (JSON često zadrži đubre).
            if (mb_strlen($transcript) > 6000) {
                $rewritten = $this->aiRewriteDiscussionStrict($zapisnik, $transcript);
                $parsed = $this->aiFormatViaOllamaDirect(
                    $zapisnik,
                    mb_strlen($rewritten) > 200 ? $rewritten : mb_substr($transcript, 0, 12000)
                );
                $norm = $this->normalizeZapisnikAi($parsed, $transcript);
                if ($rewritten !== '' && ! $this->looksLikeRawAsr($rewritten)) {
                    $norm['transcript_clean'] = $rewritten;
                }
            } else {
                $parsed = $this->aiFormatViaOllamaDirect($zapisnik, $transcript);
                $norm = $this->normalizeZapisnikAi($parsed, $transcript);
            }

            if ($norm['transcript_clean'] === ''
                || $this->looksLikeRawAsr($norm['transcript_clean'])
                || $this->tooSimilarToRaw($norm['transcript_clean'], $transcript)
            ) {
                $retry = $this->aiRewriteDiscussionStrict($zapisnik, $transcript);
                if ($retry !== '' && ! $this->looksLikeRawAsr($retry) && ! $this->tooSimilarToRaw($retry, $transcript)) {
                    $norm['transcript_clean'] = $retry;
                }
            }

            if ($norm['transcript_clean'] === ''
                || $this->looksLikeRawAsr($norm['transcript_clean'])
                || $this->tooSimilarToRaw($norm['transcript_clean'], $transcript)
            ) {
                return back()->with(
                    'error',
                    'AI nije uspeo da pretvori transkript u profesionalni zapisnik (vraćen je skoro isti sirovi tekst). '
                    .'Proveri da Ollama radi (OLLAMA_BASE_URL / model) pa pokušaj ponovo. Sirovi transkript nije prepisan.'
                );
            }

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
     * Ollama: od sirovog ASR-a napravi profesionalni zapisnik (ne sme ostati frljav dijalog).
     *
     * @return array<string, mixed>
     */
    private function aiFormatViaOllamaDirect(MeetingZapisnik $zapisnik, string $transcript): array
    {
        $ollama = app(\App\Services\AI\Chat\OllamaChatService::class);
        $system = <<<'SYS'
Ti si profesionalni zapisničar (srpski, poslovni stil).
ULAZ je SIROVI govorni transkript (Whisper ASR) — haotičan, sa greškama, "znaš/mislim/ajde".
IZLAZ mora biti PRAVI ZAPISNIK, ne "očišćen" dijalog.

KRITIČNO za polje transcript_clean:
- Potpuno PREPIŠI sadržaj u formalne pasuse zapisnika.
- ZABRANJENO ostaviti kolokvijalni govor, ponavljanja, unfinished rečenice, ASR šum.
- Koristi stil: „Na sastanku je razmatrano… Dogovoreno je… Istaknuto je da… Predloženo je…“
- Grupiši po temama (nabavka, paneli, tržišta HR/RS, kadar, MEP usluge…).
- Sačuvaj suštinu dogovora; NE izmišljaj brojeve/ugovore koji nisu u tekstu.
- Dužina: sažeti ali potpun (tipično 40–70% kraće od sirovog, jasnije).

Primer transformacije:
SIROVO: "znaš mi treba da fokusiramo revolving i da vucemo uslove iz regiona ajde"
ZAPISNIK: "Dogovoreno je da se fokus stavi na revolving uslove finansiranja i uslove nabavke kod regionalnih dobavljača."

JSON (samo stringovi):
{
  "transcript_clean": "celokupan profesionalni TOK SASTANKA / DISKUSIJA…",
  "participants": "Ime1; Ime2",
  "agenda": "1. …\n2. …",
  "conclusions": "- …\n- …",
  "action_items": "- Ime — zadatak — rok",
  "summary": "2-3 rečenice"
}
SYS;

        $knownParticipants = trim((string) ($zapisnik->participants ?? ''));
        $knownAgenda = trim((string) ($zapisnik->agenda ?? ''));
        $user = 'Naslov: '.($zapisnik->title ?: 'Zapisnik sa sastanka')
            ."\nProjekat: ".($zapisnik->project?->name ?: '—')
            ."\nDatum: ".($zapisnik->meeting_date?->format('d.m.Y') ?: '—')
            ."\nMesto: ".($zapisnik->location ?: '—')
            ."\nUčesnici (sa forme): ".($knownParticipants !== '' ? $knownParticipants : '—')
            ."\nAgenda (sa forme): ".($knownAgenda !== '' ? $knownAgenda : '—')
            ."\n\n=== SIROVI TRANSKRIPT (PREPIŠI U ZAPISNIK, NE KOPIRAJ) ===\n"
            .$transcript;

        $raw = $ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ], null, null, [
            'format' => 'json',
            'temperature' => 0.25,
            'num_predict' => 8192,
            'max_context_chars' => 16000,
        ]);

        $parsed = json_decode($raw, true);
        if (! is_array($parsed) && preg_match('/\{.*\}/s', $raw, $m)) {
            $parsed = json_decode($m[0], true);
        }
        if (! is_array($parsed)) {
            throw new \RuntimeException(
                'Ollama nije vratila validan JSON. Proveri OLLAMA_BASE_URL / OLLAMA_MODEL na serveru.'
            );
        }

        return $parsed;
    }

    /**
     * Drugi pokušaj: samo profesionalni tok sastanka (plain text).
     * Dugačke transkripte obrađuje u delovima pa spaja.
     */
    private function aiRewriteDiscussionStrict(MeetingZapisnik $zapisnik, string $transcript): string
    {
        $ollama = app(\App\Services\AI\Chat\OllamaChatService::class);
        $chunks = $this->splitTranscriptChunks($transcript, 7000);
        $parts = [];
        $meta = 'Projekat: '.($zapisnik->project?->name ?: '—')
            ."\nDatum: ".($zapisnik->meeting_date?->format('d.m.Y') ?: '—')
            ."\nUčesnici: ".($zapisnik->participants ?: '—');

        foreach ($chunks as $i => $chunk) {
            $n = $i + 1;
            $total = count($chunks);
            $system = <<<'SYS'
Prepiši SIROVI sastanak-transkript u profesionalni odeljak „Tok sastanka“ za Word zapisnik.
Samo čist formalni tekst na srpskom (pasusi). Bez JSON-a. Bez navoda sirovog dijaloga.
ZABRANJENO: znaš, mislim, ajde, ovaj, ono (kao filere), ponavljanja ASR.
Stil: „Razmatrano je… Dogovoreno je… Istaknuto je…“
SYS;
            $user = $meta
                ."\nDeo {$n}/{$total} sirovog transkripta — prepiši samo ovaj deo u zapisnik:\n\n"
                .$chunk
                ."\n\nPROFESIONALNI TEKST (deo {$n}):";

            $out = trim($ollama->chat([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ], null, null, [
                'temperature' => 0.3,
                'num_predict' => 4096,
                'max_context_chars' => 9000,
            ]));
            $out = preg_replace('/^```.*?\n|\n```$/u', '', $out) ?? $out;
            $out = trim($out);
            if ($out !== '') {
                $parts[] = $out;
            }
        }

        return trim(implode("\n\n", $parts));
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
        // Tipičan ASR: mnogo zareza, malo strukture
        if ($fillers >= 3 && $periods < 5 && $len > 400) {
            return true;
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
            'transcript_clean' => $this->aiFieldToText($get(['transcript_clean', 'diskusija', 'tok_sastanka', 'zapisnik', 'tekst'])),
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

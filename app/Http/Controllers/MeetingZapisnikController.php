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
            // Samo Ollama: formatiranje / gramatika / zaključci — bez Whisper API-ja.
            $parsed = $this->aiFormatViaOllamaDirect($zapisnik, $transcript);
            $norm = $this->normalizeZapisnikAi($parsed, $transcript);

            if ($norm['conclusions'] === '') {
                $norm['conclusions'] = '- Nema jasno formulisanih zaključaka u transkriptu (proveri ručno).';
            }
            if ($norm['action_items'] === '') {
                $norm['action_items'] = '- TBD — Nema eksplicitno dodeljenih zadataka u transkriptu — rok TBD';
            }

            $zapisnik->update([
                'transcript' => $norm['transcript_clean'] !== '' ? $norm['transcript_clean'] : $zapisnik->transcript,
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
            ->with('success', 'AI obrada gotova — proveri polja pa Word.');
    }

    /**
     * Ollama: od sirovog transkripta napravi profesionalni tekst zapisnika + zaključci/aktivnosti.
     *
     * @return array<string, mixed>
     */
    private function aiFormatViaOllamaDirect(MeetingZapisnik $zapisnik, string $transcript): array
    {
        $ollama = app(\App\Services\AI\Chat\OllamaChatService::class);
        $system = <<<'SYS'
Ti si iskusni poslovni zapisničar (srpski jezik, formalni stil).
Od SIROVOG govornog transkripta (često haotičan, sa greškama ASR) napravi PROFESIONALNI ZAPISNIK SA SASTANKA.

Obavezno:
1) Polje "transcript_clean" = celokupan deo „Tok sastanka / Diskusija“ u zapisniku:
   - povezane, jasne rečenice i pasusi
   - formalan jezik (npr. „Dogovoreno je…“, „Istaknuto je…“, „Predstavnik X je naveo…“)
   - BEZ „uhm“, ponavljanja, unfinished misli, doslovnog dijaloga ako se može sažeti
   - zadrži SVE bitne informacije iz transkripta; NE izmišljaj nove činjenice, brojeve ni dogovore
2) Ispravi gramatiku, imena (ako su očigledna) i interpunkciju.
3) "agenda" = numerisane ili nabrojane tačke dnevnog reda izvedene iz sadržaja.
4) "conclusions" = bullet lista zaključaka (svaki red počinje sa "- ").
5) "action_items" = bullet lista zadataka u obliku "- Ime — zadatak — rok" (rok "TBD" ako nije rečen).
6) "participants" = imena razdvojena sa "; " (dopuni iz konteksta ako fale, ne briši poznata).

Vrati ISKLJUČIVO JSON:
{
  "transcript_clean": "uređen tekst diskusije za Word zapisnik…",
  "participants": "Ime1; Ime2",
  "agenda": "1. …\n2. …",
  "conclusions": "- …\n- …",
  "action_items": "- … — … — …",
  "summary": "kratak sažetak 2-3 rečenice"
}
SYS;

        $knownParticipants = trim((string) ($zapisnik->participants ?? ''));
        $knownAgenda = trim((string) ($zapisnik->agenda ?? ''));
        $user = 'Naslov: '.($zapisnik->title ?: 'Zapisnik sa sastanka')
            ."\nProjekat: ".($zapisnik->project?->name ?: '—')
            ."\nDatum: ".($zapisnik->meeting_date?->format('d.m.Y') ?: '—')
            ."\nMesto: ".($zapisnik->location ?: '—')
            ."\nPoznati učesnici (sa forme): ".($knownParticipants !== '' ? $knownParticipants : '—')
            ."\nPoznata agenda (sa forme): ".($knownAgenda !== '' ? $knownAgenda : '—')
            ."\n\nSIROVI TRANSKRIPT (prepiši u profesionalni zapisnik):\n".$transcript;

        $raw = $ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ], null, null, [
            'format' => 'json',
            'temperature' => 0.2,
            'num_predict' => 8192,
            'max_context_chars' => 16000,
        ]);

        $parsed = json_decode($raw, true);
        if (! is_array($parsed) && preg_match('/\{.*\}/s', $raw, $m)) {
            $parsed = json_decode($m[0], true);
        }
        if (! is_array($parsed)) {
            throw new \RuntimeException(
                'Ollama nije vratila validan JSON. Proveri OLLAMA_BASE_URL na serveru.'
            );
        }

        return $parsed;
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
            'transcript_clean' => $this->aiFieldToText($get(['transcript_clean', 'zapisnik', 'diskusija', 'tekst'])) ?: $fallbackTranscript,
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

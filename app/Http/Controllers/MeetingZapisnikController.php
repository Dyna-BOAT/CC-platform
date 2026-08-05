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
            return back()->with('error', 'Nema transkripta za AI obradu.');
        }

        try {
            $ollama = app(\App\Services\AI\Chat\OllamaChatService::class);
            $system = <<<'SYS'
Ti si profesionalni zapisničar građevinskih sastanaka (Structura Concept / ChatGPT stil).
Ulaz: sirov Whisper transkript (greške, bez interpunkcije).

URADI (ne izmišljaj činjenice kojih nema u transkriptu):
1) Ispravi jezik: srpski latinica, gramatika, interpunkcija.
2) Prepoznaj TEME i strukturiraj diskusiju po temama.
3) Napravi profesionalan zapisnik (sažeto, poslovni ton) — ne sirovi haos.
4) Izvuci SVE prepoznate ZAKLJUČKE kao bullet listu.
5) Izvuci SVE prepoznate AKTIVNOSTI: „Odgovoran — zadatak — rok“ (nema roka → „rok TBD“; nema osobe → „TBD“).

Odgovori ISKLJUČIVO JSON:
{
  "transcript_clean": "profesionalna diskusija po temama",
  "participants": "Učesnik1; Učesnik2",
  "agenda": "1. Tema A\n2. Tema B",
  "conclusions": "- zaključak 1\n- zaključak 2",
  "action_items": "- Ime — šta — rok\n- …",
  "summary": "2-4 rečenice sažetka"
}
SYS;
            $user = 'Naslov: '.($zapisnik->title ?: 'Zapisnik')
                ."\nProjekat: ".($zapisnik->project?->name ?: '—')
                ."\nDatum: ".($zapisnik->meeting_date?->format('d.m.Y') ?: '—')
                ."\n\nSIROVI TRANSKRIPT:\n".$transcript;

            $raw = $ollama->chat([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ], null, null, [
                'format' => 'json',
                'temperature' => 0.15,
                'num_predict' => 6144,
                'max_context_chars' => 14000,
            ]);

            $parsed = json_decode($raw, true);
            if (! is_array($parsed)) {
                if (preg_match('/\{.*\}/s', $raw, $m)) {
                    $parsed = json_decode($m[0], true);
                }
            }
            if (! is_array($parsed)) {
                return back()->with('error', 'AI nije vratio validan JSON.');
            }

            $zapisnik->update([
                'transcript' => (string) ($parsed['transcript_clean'] ?? $zapisnik->transcript),
                'participants' => (string) ($parsed['participants'] ?? $zapisnik->participants),
                'agenda' => (string) ($parsed['agenda'] ?? $zapisnik->agenda),
                'conclusions' => (string) ($parsed['conclusions'] ?? $zapisnik->conclusions),
                'action_items' => (string) ($parsed['action_items'] ?? $zapisnik->action_items),
                'status' => 'ready',
            ]);
        } catch (\Throwable $e) {
            return back()->with('error', 'AI obrada nije uspela: '.$e->getMessage());
        }

        return redirect()
            ->route('meeting.zapisnik.show', $zapisnik)
            ->with('success', 'AI obrada gotova — proveri polja pa Word.');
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

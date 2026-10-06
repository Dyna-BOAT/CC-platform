<?php

namespace App\Http\Controllers;

use App\Models\MeetingZapisnik;
use App\Models\Project;
use App\Models\Kategorije\GrupaRadova;
use App\Notifications\WhisperTranscriptionDoneNotification;
use App\Services\Meeting\ZapisnikDocxExporter;
use App\Services\Meeting\ZapisnikNotificationSender;
use App\Services\Meeting\ZapisnikReadyForSendService;
use App\Services\Whisper\WhisperApiClient;
use App\Support\NotificationSubscriptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MeetingZapisnikController extends Controller
{
    public function __construct(
        private readonly WhisperApiClient $whisper,
        private readonly ZapisnikDocxExporter $exporter,
        private readonly ZapisnikReadyForSendService $readyForSend,
        private readonly ZapisnikNotificationSender $notificationSender,
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'project_id' => 'nullable|integer|exists:projects,id',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);

        $projectId = isset($filters['project_id']) ? (int) $filters['project_id'] : null;
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;
        $project = $projectId ? Project::query()->find($projectId) : null;

        $isAdmin = $request->user()?->hasAnyRole(['admin', 'superadmin']) ?? false;

        // Svi ulogovani vide listu; menjaju/brišu samo autor ili admin
        $items = MeetingZapisnik::query()
            ->with(['project:id,name', 'user:id,name'])
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->when($dateFrom, fn ($q) => $q->whereDate('meeting_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('meeting_date', '<=', $dateTo))
            ->latest()
            ->limit(100)
            ->get();

        $projects = Project::query()
            ->where('status', 'aktivan')
            ->orderBy('name')
            ->get(['id', 'name']);

        $whisperHealth = $this->whisper->enabled() ? $this->whisper->health() : ['status' => 'disabled'];
        $aiServiceBusy = $this->aiServiceBusy();
        $grupeRadova = $this->grupeRadovaOptions();

        return view('meeting.zapisnik-index', compact(
            'items',
            'projects',
            'project',
            'whisperHealth',
            'aiServiceBusy',
            'grupeRadova',
            'isAdmin',
            'dateFrom',
            'dateTo'
        ));
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'project_id' => 'nullable|exists:projects,id',
            'meeting_type' => 'nullable|in:'.implode(',', array_keys(MeetingZapisnik::MEETING_TYPES)),
            'grupa_radova_id' => 'nullable|exists:grupa_radovas,id',
            'record_mode' => 'nullable|in:mic,tab',
        ]);

        $projectId = isset($data['project_id']) ? (int) $data['project_id'] : null;
        $project = $projectId ? Project::query()->find($projectId) : null;
        $meetingType = MeetingZapisnik::normalizeMeetingType($data['meeting_type'] ?? null);
        $grupaId = $meetingType === 'kooperanti'
            ? ($data['grupa_radova_id'] ?? null)
            : null;
        $grupa = $grupaId ? GrupaRadova::query()->find($grupaId) : null;

        $title = MeetingZapisnik::MEETING_TYPES[$meetingType]
            .($project ? ' — '.$project->name : '');
        if ($grupa) {
            $title .= ' — '.trim(($grupa->sifra ? $grupa->sifra.' ' : '').$grupa->naziv);
        }

        $zapisnik = MeetingZapisnik::query()->create([
            'project_id' => $project?->id,
            'user_id' => $request->user()->id,
            'title' => $title,
            'meeting_type' => $meetingType,
            'grupa_radova_id' => $grupa?->id,
            'meeting_date' => now()->toDateString(),
            'record_date' => now()->toDateString(),
            'storage_location' => 'Server',
            'prepared_by' => $request->user()->name,
            'distribution_list' => 'Učesnicima sastanka, Uprava kompanije',
            'export_format' => 'docx',
            'status' => 'draft',
            'attachments' => [],
        ]);
        $zapisnik->update([
            'meeting_number' => sprintf('%03d/%s', $zapisnik->id, now()->format('y')),
        ]);

        $recordMode = $data['record_mode'] ?? null;

        return redirect()->route('meeting.zapisnik.show', array_filter([
            'zapisnik' => $zapisnik,
            'rec' => $recordMode,
        ]));
    }

    public function storeManualWord(Request $request)
    {
        $data = $request->validate([
            'project_id' => 'nullable|exists:projects,id',
            'meeting_type' => 'required|in:'.implode(',', array_keys(MeetingZapisnik::MEETING_TYPES)),
            'title' => 'nullable|string|max:255',
            'meeting_date' => 'nullable|date',
            'manual_docx' => 'required|file|mimes:docx|max:20480',
        ]);

        $file = $request->file('manual_docx');
        $originalName = mb_substr(
            basename(str_replace('\\', '/', $file->getClientOriginalName())),
            0,
            255
        );
        $stored = $file->storeAs(
            'meeting-zapisnici/manual',
            Str::uuid().'.docx',
            'local'
        );

        try {
            $title = trim((string) ($data['title'] ?? ''));
            if ($title === '') {
                $title = pathinfo($originalName, PATHINFO_FILENAME);
            }

            $zapisnik = MeetingZapisnik::query()->create([
                'project_id' => $data['project_id'] ?? null,
                'user_id' => $request->user()->id,
                'title' => $title,
                'meeting_type' => MeetingZapisnik::normalizeMeetingType($data['meeting_type']),
                'meeting_date' => $data['meeting_date'] ?? now()->toDateString(),
                'record_date' => now()->toDateString(),
                'storage_location' => 'Server',
                'prepared_by' => $request->user()->name,
                'distribution_list' => 'Učesnicima sastanka, Uprava kompanije',
                'manual_docx_path' => $stored,
                'manual_docx_original_name' => $originalName,
                'manual_docx_uploaded_at' => now(),
                'export_format' => 'docx',
                'status' => 'uploaded',
                'attachments' => [],
            ]);
            $zapisnik->update([
                'meeting_number' => sprintf(
                    '%03d/%s',
                    $zapisnik->id,
                    $zapisnik->meeting_date?->format('y') ?? now()->format('y')
                ),
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored);
            throw $e;
        }

        return redirect()
            ->route('meeting.zapisnik.index', array_filter(['project_id' => $zapisnik->project_id]))
            ->with('success', 'Gotov Word zapisnik je dodat i dostupan za preuzimanje.');
    }

    public function show(Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeView($zapisnik);
        $zapisnik->load(['project:id,name', 'grupaRadova:id,sifra,naziv', 'user:id,name', 'readyForSendBy:id,name']);
        $canEdit = $this->canEdit($zapisnik);

        if (filled($zapisnik->manual_docx_path)) {
            return view('meeting.zapisnik-manual', compact('zapisnik', 'canEdit'));
        }

        $projects = Project::query()
            ->where('status', 'aktivan')
            ->orderBy('name')
            ->get(['id', 'name']);

        $whisperHealth = $this->whisper->enabled() ? $this->whisper->health() : ['status' => 'disabled'];
        $this->refreshWhisperJob($zapisnik);
        $whisperJobError = $this->whisperErrorOf($zapisnik);
        $aiServiceBusy = $this->aiServiceBusy($zapisnik->id);
        $grupeRadova = $this->grupeRadovaOptions();
        $recordMode = in_array($request->query('rec'), ['mic', 'tab'], true)
            ? $request->query('rec')
            : null;
        $driveFolderPath = $this->readyForSend->driveFolderPath($zapisnik);

        if (! $canEdit) {
            return redirect()->route('meeting.zapisnik.document', $zapisnik);
        }

        return view('meeting.zapisnik-wizard', compact(
            'zapisnik',
            'projects',
            'whisperHealth',
            'aiServiceBusy',
            'grupeRadova',
            'canEdit',
            'recordMode',
            'whisperJobError',
            'driveFolderPath'
        ));
    }

    public function document(MeetingZapisnik $zapisnik)
    {
        $this->authorizeView($zapisnik);
        $zapisnik->load(['project:id,name', 'user:id,name']);

        return view('meeting.zapisnik-dokument', [
            'zapisnik' => $zapisnik,
            'canEdit' => $this->canEdit($zapisnik),
        ]);
    }

    public function uploadAudio(Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeEdit($zapisnik);

        $maxMb = (int) config('whisper.max_upload_mb', 200);
        $request->validate([
            'audio' => 'required|file|max:'.($maxMb * 1024),
        ]);

        $health = $this->whisper->enabled() ? $this->whisper->health() : [];
        $queued = (int) ($health['queue_size'] ?? 0);
        $busy = ! empty($health['busy']) || $queued > 0;
        // Ako je red skoro pun — nemoj ni slati (bolja poruka nego 503)
        $maxQueue = (int) ($health['max_queue'] ?? 20);
        if ($busy && $maxQueue > 0 && $queued >= $maxQueue) {
            return back()->with(
                'error',
                'Whisper servis je zauzet (red je pun). Pokušaj ponovo za nekoliko minuta.'
            );
        }

        $file = $request->file('audio');
        $dir = 'meeting-zapisnici/'.$zapisnik->id;
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if ($ext === '') {
            $mime = (string) $file->getMimeType();
            $ext = str_contains($mime, 'webm') ? 'webm'
                : (str_contains($mime, 'ogg') ? 'ogg'
                : (str_contains($mime, 'mp4') || str_contains($mime, 'm4a') ? 'm4a'
                : (str_contains($mime, 'wav') ? 'wav'
                : (str_contains($mime, 'mpeg') || str_contains($mime, 'mp3') ? 'mp3' : 'webm'))));
        }
        $originalName = $file->getClientOriginalName() ?: ('snimak.'.$ext);
        if (! str_contains($originalName, '.')) {
            $originalName .= '.'.$ext;
        }
        $stored = $file->storeAs($dir, 'audio_'.Str::random(8).'.'.$ext, 'local');
        $absolute = Storage::disk('local')->path($stored);

        if ($zapisnik->audio_path && Storage::disk('local')->exists($zapisnik->audio_path)) {
            Storage::disk('local')->delete($zapisnik->audio_path);
        }

        $zapisnik->update([
            'audio_path' => $stored,
            'audio_original_name' => $originalName,
            'whisper_status' => 'uploading',
            'whisper_notified_at' => null,
            'transcript_raw' => null,
            'status' => 'transcribing',
        ]);
        $this->setWhisperError($zapisnik, null);

        return $this->dispatchWhisperAudio($zapisnik, $absolute, $originalName, $busy);
    }

    public function retryAudio(MeetingZapisnik $zapisnik)
    {
        $this->authorizeEdit($zapisnik);

        $path = (string) ($zapisnik->audio_path ?? '');
        if ($path === '' || ! Storage::disk('local')->exists($path)) {
            return back()->with('error', 'Nema sačuvanog snimka za ponovno slanje. Izaberi fajl ispod.');
        }

        $health = $this->whisper->enabled() ? $this->whisper->health() : [];
        $queued = (int) ($health['queue_size'] ?? 0);
        $busy = ! empty($health['busy']) || $queued > 0;
        $absolute = Storage::disk('local')->path($path);
        $filename = $zapisnik->audio_original_name ?: basename($path);

        $zapisnik->update([
            'whisper_status' => 'uploading',
            'whisper_notified_at' => null,
            'status' => 'transcribing',
        ]);
        $this->setWhisperError($zapisnik, null);

        return $this->dispatchWhisperAudio($zapisnik, $absolute, $filename, $busy);
    }

    public function whisperStatus(MeetingZapisnik $zapisnik)
    {
        $this->authorizeView($zapisnik);

        if (! $zapisnik->whisper_job_id) {
            return response()->json([
                'status' => $zapisnik->whisper_status ?: 'none',
                'error' => $this->whisperErrorOf($zapisnik),
                'transcript' => $zapisnik->transcript_raw ?: $zapisnik->transcript,
            ]);
        }

        try {
            $job = $this->whisper->job($zapisnik->whisper_job_id);
        } catch (\Throwable $e) {
            Log::warning('Whisper poll failed', [
                'zapisnik_id' => $zapisnik->id,
                'job_id' => $zapisnik->whisper_job_id,
                'error' => $e->getMessage(),
            ]);

            if (str_contains($e->getMessage(), 'nije pronađen')) {
                $msg = 'Whisper je restartovan pa ovaj job više ne postoji. Pošalji snimak ponovo.';
                $zapisnik->update([
                    'whisper_status' => 'error',
                    'status' => 'draft',
                ]);
                $this->setWhisperError($zapisnik, $msg);

                return response()->json([
                    'status' => 'error',
                    'error' => $msg,
                    'transcript' => $zapisnik->transcript_raw ?: $zapisnik->transcript,
                ]);
            }

            return response()->json([
                'status' => 'poll_error',
                'error' => $e->getMessage(),
                'transcript' => $zapisnik->transcript_raw ?: $zapisnik->transcript,
            ]);
        }

        $this->applyWhisperJob($zapisnik, $job);

        return response()->json([
            'status' => (string) ($job['status'] ?? $zapisnik->whisper_status),
            'queue_position' => $job['queue_position'] ?? null,
            'error' => $job['error'] ?? $this->whisperErrorOf($zapisnik),
            'transcript' => $zapisnik->transcript_raw ?: $zapisnik->transcript,
            'duration_sec' => $job['duration_sec'] ?? data_get($job, 'result.duration'),
        ]);
    }

    public function saveFormat(Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeEdit($zapisnik);

        $data = $request->validate([
            'project_id' => 'nullable|exists:projects,id',
            'title' => 'nullable|string|max:255',
            'meeting_number' => 'nullable|string|max:50',
            'meeting_type' => 'required|in:'.implode(',', array_keys(MeetingZapisnik::MEETING_TYPES)),
            'grupa_radova_id' => 'nullable|exists:grupa_radovas,id',
            'meeting_date' => 'nullable|date',
            'record_date' => 'nullable|date',
            'location' => 'nullable|string|max:255',
            'storage_location' => 'nullable|string|max:255',
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i',
            'participants' => 'nullable|string|max:5000',
            'absent_participants' => 'nullable|string|max:5000',
            'agenda' => 'nullable|string|max:20000',
            'transcript' => 'nullable|string|max:500000',
            'conclusions' => 'nullable|string|max:50000',
            'action_items' => 'nullable|string|max:50000',
            'prepared_by' => 'nullable|string|max:255',
            'distribution_list' => 'nullable|string|max:5000',
            'export_format' => 'required|in:docx,pdf',
        ]);

        $data['meeting_type'] = MeetingZapisnik::normalizeMeetingType($data['meeting_type'] ?? null);
        if ($data['meeting_type'] !== 'kooperanti') {
            $data['grupa_radova_id'] = null;
        }
        $zapisnik->fill($data);
        $wasReady = $zapisnik->isReadyForSend();
        $zapisnik->save();
        if ($wasReady) {
            $this->readyForSend->clearReady($zapisnik->fresh());
        }

        return redirect()
            ->route('meeting.zapisnik.show', $zapisnik)
            ->with('success', $wasReady
                ? 'Format sačuvan. Spreman za slanje je poništen — ponovo pročitajte i označite dokument.'
                : 'Format zapisnika sačuvan. Pregledajte tekst, pa označite da je spreman za slanje.');
    }

    public function aiFormat(Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeEdit($zapisnik);

        $data = $request->validate([
            'meeting_type' => 'nullable|in:'.implode(',', array_keys(MeetingZapisnik::MEETING_TYPES)),
            'grupa_radova_id' => 'nullable|exists:grupa_radovas,id',
            'transcript' => 'nullable|string|max:500000',
        ]);

        if (! empty($data['meeting_type'])) {
            $zapisnik->meeting_type = MeetingZapisnik::normalizeMeetingType($data['meeting_type']);
        }
        if ($zapisnik->meeting_type === 'kooperanti') {
            $zapisnik->grupa_radova_id = $data['grupa_radova_id'] ?? $zapisnik->grupa_radova_id;
        } else {
            $zapisnik->grupa_radova_id = null;
        }

        // Uvek preferiraj sačuvan Whisper (transcript_raw), da AI ne „sredi“ već loš AI tekst.
        $fromForm = trim((string) ($data['transcript'] ?? ''));
        $rawStored = trim((string) ($zapisnik->transcript_raw ?? ''));
        $transcript = $rawStored !== '' ? $rawStored : ($fromForm !== '' ? $fromForm : trim((string) $zapisnik->transcript));
        if ($transcript === '') {
            return back()->with('error', 'Nema transkripta. Prvo korak 1: audio → Whisper.');
        }

        if ($rawStored === '') {
            $zapisnik->transcript_raw = $transcript;
        }

        if (in_array((string) $zapisnik->ai_status, ['queued', 'processing'], true)) {
            return redirect()
                ->route('meeting.zapisnik.show', $zapisnik)
                ->with('success', 'AI obrada je već u toku — sačekaj da se završi.');
        }

        if ($this->aiServiceBusy($zapisnik->id)) {
            return back()->with(
                'error',
                'AI obrada je trenutno zauzeta drugim zapisnikom. Pokušaj ponovo za nekoliko minuta.'
            );
        }

        // RTX 3050 4GB: Whisper large-v3 drži CUDA; Ollama na GPU = OOM i Whisper umire.
        // Zapisnik AI ide na CPU (num_gpu=0), ali dok Whisper aktivno transkribuje — sačekaj.
        $health = $this->whisper->enabled() ? $this->whisper->health() : [];
        $whisperBusy = ! empty($health['busy']) || (int) ($health['queue_size'] ?? 0) > 0;
        if ($whisperBusy) {
            return back()->with(
                'error',
                'Whisper trenutno radi na GPU-u (isti PC). Sačekaj da završi korak 1, pa tek onda pokreni AI obradu (Ollama na CPU).'
            );
        }

        $zapisnik->ai_status = 'queued';
        $zapisnik->ai_error = null;
        $zapisnik->status = 'ai_processing';
        $zapisnik->save();
        $this->readyForSend->clearReady($zapisnik->fresh());

        // Posle HTTP odgovora — bez 504 dok Ollama radi (može nekoliko minuta na CPU).
        \App\Jobs\FormatMeetingZapisnikJob::dispatchAfterResponse($zapisnik->id);

        return redirect()
            ->route('meeting.zapisnik.show', $zapisnik)
            ->with(
                'success',
                'AI obrada je pokrenuta u pozadini (Ollama na CPU, da Whisper ostane na GPU). Stranica prati status — ne zatvaraj tab.'
            );
    }

    public function aiStatus(MeetingZapisnik $zapisnik)
    {
        $this->authorizeView($zapisnik);

        $zapisnik->refresh();

        return response()->json([
            'status' => $zapisnik->ai_status ?: 'none',
            'error' => $zapisnik->ai_error,
            'zapisnik_status' => $zapisnik->status,
            'updated_at' => optional($zapisnik->updated_at)?->toIso8601String(),
            'model' => (string) config('ai.ollama.zapisnik_model', config('ai.ollama.chat_model')),
            'transcript' => $zapisnik->transcript,
            'participants' => $zapisnik->participants,
            'agenda' => $zapisnik->agenda,
            'conclusions' => $zapisnik->conclusions,
            'action_items' => $zapisnik->action_items,
        ]);
    }

    public function uploadAttachments(Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeEdit($zapisnik);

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

        $wasReady = $zapisnik->isReadyForSend();
        $zapisnik->update(['attachments' => $attachments]);
        if ($wasReady) {
            $this->readyForSend->clearReady($zapisnik->fresh());
        }

        return redirect()
            ->route('meeting.zapisnik.show', $zapisnik)
            ->with('success', 'Prilozi dodati ('.count($request->file('images')).').'
                .($wasReady ? ' Spreman za slanje je poništen — označite dokument ponovo.' : ''));
    }

    public function removeAttachment(Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeEdit($zapisnik);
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
        $wasReady = $zapisnik->isReadyForSend();
        $zapisnik->update(['attachments' => array_values($attachments)]);
        if ($wasReady) {
            $this->readyForSend->clearReady($zapisnik->fresh());
        }

        return back()->with('success', 'Prilog obrisan.'
            .($wasReady ? ' Spreman za slanje je poništen — označite dokument ponovo.' : ''));
    }

    public function markReady(Request $request, MeetingZapisnik $zapisnik)
    {
        $this->authorizeEdit($zapisnik);

        $request->validate([
            'confirmed' => 'accepted',
            'ready_docx' => 'nullable|file|mimes:docx|max:20480',
        ], [
            'confirmed.accepted' => 'Potvrdite da ste pročitali zapisnik i da je spreman za slanje.',
        ]);

        try {
            $result = $this->readyForSend->markReady(
                $zapisnik,
                $request->user(),
                $request->file('ready_docx')
            );
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $zapisnik->refresh()->load(['project:id,name']);
        $notify = $this->notificationSender->send($zapisnik, $request->user());

        return redirect()
            ->back(fallback: route('meeting.zapisnik.show', $zapisnik))
            ->with('success', trim($result['message'].' '.$notify['message']));
    }

    public function export(MeetingZapisnik $zapisnik)
    {
        $this->authorizeView($zapisnik);

        if ($zapisnik->isReadyForSend()
            && $zapisnik->ready_docx_path
            && Storage::disk('local')->exists($zapisnik->ready_docx_path)) {
            return Storage::disk('local')->download(
                $zapisnik->ready_docx_path,
                $zapisnik->ready_docx_original_name ?: 'Zapisnik_sastanka.docx'
            );
        }

        if ($zapisnik->manual_docx_path) {
            return $this->downloadManualWord($zapisnik);
        }

        if ($zapisnik->export_format === 'pdf') {
            return view('meeting.zapisnik-print', compact('zapisnik'));
        }

        $path = $this->exporter->exportToTempFile($zapisnik);
        $filename = 'Zapisnik_'.Str::slug($zapisnik->title ?: 'sastanak').'_'.now()->format('Ymd_His').'.docx';

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }

    public function downloadManualWord(MeetingZapisnik $zapisnik)
    {
        $this->authorizeView($zapisnik);

        if (! $zapisnik->manual_docx_path
            || ! Storage::disk('local')->exists($zapisnik->manual_docx_path)) {
            abort(404, 'Ručni Word zapisnik nije pronađen.');
        }

        return Storage::disk('local')->download(
            $zapisnik->manual_docx_path,
            $zapisnik->manual_docx_original_name ?: 'Zapisnik_sastanka.docx'
        );
    }

    public function destroy(MeetingZapisnik $zapisnik)
    {
        $this->authorizeEdit($zapisnik);

        if ($zapisnik->audio_path && Storage::disk('local')->exists($zapisnik->audio_path)) {
            Storage::disk('local')->delete($zapisnik->audio_path);
        }
        if ($zapisnik->ready_docx_path && Storage::disk('local')->exists($zapisnik->ready_docx_path)) {
            Storage::disk('local')->delete($zapisnik->ready_docx_path);
        }
        if ($zapisnik->manual_docx_path && Storage::disk('local')->exists($zapisnik->manual_docx_path)) {
            Storage::disk('local')->delete($zapisnik->manual_docx_path);
        }

        $attachments = is_array($zapisnik->attachments) ? $zapisnik->attachments : [];
        foreach ($attachments as $att) {
            if (! empty($att['disk_path']) && Storage::disk('local')->exists($att['disk_path'])) {
                Storage::disk('local')->delete($att['disk_path']);
            }
        }

        Storage::disk('local')->deleteDirectory('meeting-zapisnici/'.$zapisnik->id);

        $id = $zapisnik->id;
        $projectId = $zapisnik->project_id;
        $zapisnik->delete();

        return redirect()
            ->route('meeting.zapisnik.index', array_filter(['project_id' => $projectId]))
            ->with('success', 'Zapisnik #'.$id.' je obrisan.');
    }

    private function canEdit(MeetingZapisnik $zapisnik): bool
    {
        return (int) $zapisnik->user_id === (int) auth()->id()
            || (auth()->user()?->hasAnyRole(['admin', 'superadmin']) ?? false);
    }

    /** Pregled + Word: svi ulogovani. */
    private function authorizeView(MeetingZapisnik $zapisnik): void
    {
        abort_unless(auth()->check(), 403);
    }

    /** Izmena/brisanje: autor ili admin. */
    private function authorizeEdit(MeetingZapisnik $zapisnik): void
    {
        abort_unless($this->canEdit($zapisnik), 403);
    }

    /** @deprecated use authorizeEdit */
    private function authorizeOwner(MeetingZapisnik $zapisnik): void
    {
        $this->authorizeEdit($zapisnik);
    }

    /** Da li neki drugi zapisnik trenutno drži AI/Ollama obradu. */
    private function aiServiceBusy(?int $exceptId = null): bool
    {
        return MeetingZapisnik::query()
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->whereIn('ai_status', ['queued', 'processing'])
            ->exists();
    }

    /** @return \Illuminate\Support\Collection<int, GrupaRadova> */
    private function grupeRadovaOptions()
    {
        return GrupaRadova::query()
            ->orderBy('sifra')
            ->orderBy('naziv')
            ->get(['id', 'sifra', 'naziv']);
    }

    private function dispatchWhisperAudio(
        MeetingZapisnik $zapisnik,
        string $absolute,
        string $filename,
        bool $busy
    ) {
        try {
            $job = $this->whisper->submit($absolute, $filename);
            $zapisnik->update([
                'whisper_job_id' => $job['job_id'],
                'whisper_status' => $job['status'],
            ]);
            $this->setWhisperError($zapisnik, null);
        } catch (\Throwable $e) {
            $zapisnik->update([
                'whisper_status' => 'error',
                'status' => 'draft',
            ]);
            $this->setWhisperError($zapisnik, $e->getMessage());

            return back()->with('error', $this->humanizeWhisperError($e->getMessage()));
        }

        $pos = $job['queue_position'] ?? null;
        $msg = 'Audio je poslat na Whisper. Sačekaj transkript…';
        if ($busy || ((int) ($pos ?? 0) >= 1)) {
            $msg = 'Whisper trenutno obrađuje drugi snimak — tvoj je u redu'
                .($pos ? ' (pozicija '.(int) $pos.')' : '')
                .'. Bedž će ostati queued dok prethodni ne završi.';
        }

        return redirect()
            ->route('meeting.zapisnik.show', $zapisnik)
            ->with('success', $msg);
    }

    private function hasWhisperErrorColumn(): bool
    {
        static $has = null;
        if ($has === null) {
            $has = Schema::hasColumn('meeting_zapisnici', 'whisper_error');
        }

        return $has;
    }

    private function whisperErrorOf(MeetingZapisnik $zapisnik): ?string
    {
        $err = '';
        if ($this->hasWhisperErrorColumn()) {
            $err = trim((string) ($zapisnik->whisper_error ?? ''));
        }
        if ($err === '') {
            $err = trim((string) Cache::get('whisper_err:'.$zapisnik->id, ''));
        }

        return $err !== '' ? $this->humanizeWhisperError($err) : null;
    }

    private function setWhisperError(MeetingZapisnik $zapisnik, ?string $error): void
    {
        $value = $error !== null && $error !== ''
            ? mb_substr($error, 0, 2000)
            : null;
        if ($this->hasWhisperErrorColumn()) {
            $zapisnik->whisper_error = $value;
            $zapisnik->save();
        }
        $key = 'whisper_err:'.$zapisnik->id;
        if ($value) {
            Cache::put($key, $value, now()->addHours(12));
        } else {
            Cache::forget($key);
        }
    }

    private function humanizeWhisperError(string $raw): string
    {
        if (str_contains($raw, 'trajanje') || str_contains($raw, 'Neispravan audio')) {
            return 'Chrome WebM snimak nije ušao u red (nema trajanje u fajlu). '
                .'Snimak je sačuvan — klikni „Pošalji ponovo sačuvani snimak“. '
                .'Whisper sada prima WebM u red ako je servis restartovan.';
        }
        if (str_contains($raw, 'nije pronađen')) {
            return 'Whisper je restartovan pa ovaj job više ne postoji. Pošalji snimak ponovo.';
        }

        return $raw;
    }

    /**
     * @param  array<string, mixed>  $job
     */
    private function applyWhisperJob(MeetingZapisnik $zapisnik, array $job): void
    {
        $previousStatus = (string) $zapisnik->whisper_status;
        $status = (string) ($job['status'] ?? 'unknown');
        $zapisnik->whisper_status = $status;

        if ($status === 'done') {
            $text = (string) data_get($job, 'result.text', '');
            if ($text !== '') {
                $zapisnik->transcript_raw = $text;
                if (! in_array((string) $zapisnik->status, ['ready'], true)
                    || trim((string) $zapisnik->transcript) === '') {
                    $zapisnik->transcript = $text;
                }
                if ((string) $zapisnik->status !== 'ready') {
                    $zapisnik->status = 'transcribed';
                }
            }
            if ($this->hasWhisperErrorColumn()) {
                $zapisnik->whisper_error = null;
            }
            $this->setWhisperError($zapisnik, null);
        } elseif ($status === 'error') {
            $zapisnik->status = 'draft';
            $err = (string) ($job['error'] ?? $job['detail'] ?? $job['message'] ?? '');
            if ($this->hasWhisperErrorColumn()) {
                $zapisnik->whisper_error = $err !== '' ? mb_substr($err, 0, 2000) : $zapisnik->whisper_error;
            }
            if ($err !== '') {
                $this->setWhisperError($zapisnik, $err);
            }
        }

        $zapisnik->save();

        if ($status === 'done' && $previousStatus !== 'done') {
            $text = trim((string) ($zapisnik->transcript_raw ?: data_get($job, 'result.text', '')));
            if ($text !== '') {
                $this->maybeNotifyWhisperComplete($zapisnik);
            }
        }
    }

    private function refreshWhisperJob(MeetingZapisnik $zapisnik): void
    {
        if (! $this->whisper->enabled() || ! $zapisnik->whisper_job_id) {
            return;
        }
        // Pri učitavanju stranice povuci status dok je job u toku (ili stuck posle Whisper restarta).
        if (! in_array((string) $zapisnik->whisper_status, ['queued', 'processing', 'uploading'], true)) {
            return;
        }

        try {
            $job = $this->whisper->job($zapisnik->whisper_job_id);
            $this->applyWhisperJob($zapisnik, $job);
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'nije pronađen')) {
                $msg = 'Whisper je restartovan pa ovaj job više ne postoji. Pošalji snimak ponovo.';
                $zapisnik->update([
                    'whisper_status' => 'error',
                    'status' => 'draft',
                ]);
                $this->setWhisperError($zapisnik, $msg);
            }
        }
    }

    private function maybeNotifyWhisperComplete(MeetingZapisnik $zapisnik): void
    {
        if (! $this->hasWhisperNotifiedColumn()) {
            return;
        }

        $zapisnik->loadMissing(['user:id,name,email', 'project:id,name']);

        $user = $zapisnik->user;
        if (! $user?->email) {
            return;
        }

        if (! NotificationSubscriptions::shouldSendTo($user, WhisperTranscriptionDoneNotification::class)) {
            return;
        }

        $claimed = MeetingZapisnik::query()
            ->where('id', $zapisnik->id)
            ->whereNull('whisper_notified_at')
            ->update(['whisper_notified_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        try {
            $user->notify(new WhisperTranscriptionDoneNotification($zapisnik));
        } catch (\Throwable $e) {
            Log::warning('Whisper completion notification failed', [
                'zapisnik_id' => $zapisnik->id,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function hasWhisperNotifiedColumn(): bool
    {
        static $has = null;
        if ($has === null) {
            $has = Schema::hasColumn('meeting_zapisnici', 'whisper_notified_at');
        }

        return $has;
    }
}

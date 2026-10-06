<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingZapisnik extends Model
{
    protected $table = 'meeting_zapisnici';

    /**
     * Tipovi + tačni promptovi iz uputstva (isti tekst za ChatGPT i Ollama AI obradu).
     *
     * @var array<string, array{label: string, lines: list<string>}>
     */
    public const MEETING_TYPE_PROMPTS = [
        'koordinacioni' => [
            'label' => 'Koordinacioni sastanak na gradilištu',
            'lines' => [
                'Izradi profesionalan zapisnik sa sastanka.',
                'Grupiši informacije po projektima iz liste aktivnih projekata u bazi; ASR izokrenuta imena mapiraj na tačan naziv.',
                'Izdvoji zaključke.',
                'Izdvoj potencijalne probleme.',
                'Izdvoji dogovorene aktivnosti.',
                'Navedi odgovorna lica.',
                'Navedi rokove.',
                'Istakni otvorena pitanja.',
                'Istakni šta je nerešeno od prošlog sastanka.',
                'Ukloni vremenske oznake.',
                'Jezik pisma: srpski latinica.',
                'Pripremi zapisnik u Word formatu.',
                'U teme i zaključke stavi SAMO poslovno bitno (projekat, ugovor, rok, nabavka, odgovornost, rizik, cena, kvalitet).',
                'Svaka tema u agendi mora imati kontekst: na šta se odnosi (projekat, država/tržište, firma, materijal ili usluga) — ne samo kratak naslov.',
                'Upadice (šala, privatni razgovor, vreme/parking, ASR šum, ponavljanje bez odluke) IZOSTAVI iz agende/zaključaka ili označi kao upadica.',
                'Ne prepisuj transkript. Svaka tema i konstatacija mora biti konkretna poslovna stavka, ne naslov od 1–3 reči i ne sirova ASR rečenica.',
                'Svaku vraćenu, odbijenu, neprihvaćenu ili pogrešnu ponudu tretiraj kao stavku visokog prioriteta i nikada je ne izostavljaj.',
                'Za ponudu navedi projekat, predmet ponude, razlog vraćanja/odbijanja, sledeći korak, odgovorno lice i rok — samo ako postoje u transkriptu.',
                'Format je kao DI.OB.01: fiksne teme, a unutar teme stavke PO PROJEKTU.',
                'Obavezne teme, ovim redom: BZR; KVALITET RADOVA; DINAMIKA IZVOĐENJA; KAŠNJENJE RADOVA; FINANSIJE; NABAVKA / UGOVARANJE; NOVI PROJEKAT; RAZNO.',
                'DINAMIKA IZVOĐENJA i KAŠNJENJE RADOVA su DVE ODVOJENE teme. Ne mešaj ih.',
                'DINAMIKA IZVOĐENJA = plan, redosled, montaža, isporuka, kada se kreće sa radovima — za svaki pomenuti projekat.',
                'KAŠNJENJE RADOVA = kašnjenje, zaostajanje, pucanje roka, dana ispred/iza plana — za svaki pomenuti projekat.',
                'Ne piši opšte zaključke poput „potrebno rešiti ponudu“ ako transkript sadrži konkretniji podatak.',
            ],
        ],
        'kooperanti' => [
            'label' => 'Sastanak sa kooperantima na gradilištu',
            'lines' => [
                'Izradi profesionalan zapisnik sa sastanka.',
                'Grupiši informacije po kooperantima.',
                'Izdvoji zaključke.',
                'Izdvoj potencijalne probleme.',
                'Izdvoji dogovorene aktivnosti.',
                'Navedi odgovorna lica.',
                'Navedi rokove.',
                'Istakni otvorena pitanja.',
                'Istakni šta je nerešeno od prošlog sastanka.',
                'Ukloni vremenske oznake.',
                'Jezik pisma: srpski latinica.',
                'Pripremi zapisnik u Word formatu.',
                'U teme i zaključke stavi SAMO poslovno bitno (kooperant, obim, rok, nabavka, odgovornost, rizik, cena, kvalitet).',
                'Svaka tema u agendi mora imati kontekst: na šta se odnosi (kooperant, pozicija radova, objekat) — ne samo kratak naslov.',
                'Upadice (šala, privatni razgovor, vreme/parking, ASR šum, ponavljanje bez odluke) IZOSTAVI iz agende/zaključaka ili označi kao upadica.',
                'Ne izmišljaj teme da bi „popunio“ listu — bolje manje tačnih stavki.',
            ],
        ],
        'interni' => [
            'label' => 'Interni sastanak',
            'lines' => [
                'Izradi profesionalan zapisnik sa sastanka.',
                'Izdvoji zaključke.',
                'Izdvoj potencijalne probleme.',
                'Izdvoji dogovorene aktivnosti.',
                'Navedi odgovorna lica.',
                'Navedi rokove.',
                'Istakni otvorena pitanja.',
                'Istakni šta je nerešeno od prošlog sastanka.',
                'Ukloni vremenske oznake.',
                'Jezik pisma: srpski latinica.',
                'Pripremi zapisnik u Word formatu.',
                'U teme i zaključke stavi SAMO poslovno bitno (organizacija, resursi, rok, odgovornost, rizik).',
                'Svaka tema u agendi mora imati kontekst: na šta se odnosi (tim, tržište, proces, alat) — ne samo kratak naslov.',
                'Upadice (šala, privatni razgovor, ASR šum, ponavljanje bez odluke) IZOSTAVI iz agende/zaključaka ili označi kao upadica.',
                'Ne izmišljaj teme da bi „popunio“ listu — bolje manje tačnih stavki.',
            ],
        ],
        'investitori' => [
            'label' => 'Sastanak sa investitorima',
            'lines' => [
                'Izradi profesionalan zapisnik sa sastanka.',
                'Izdvoji zaključke.',
                'Izdvoj potencijalne probleme.',
                'Izdvoji dogovorene aktivnosti.',
                'Navedi odgovorna lica.',
                'Navedi rokove.',
                'Istakni otvorena pitanja.',
                'Istakni šta je nerešeno od prošlog sastanka.',
                'Ukloni vremenske oznake.',
                'Jezik pisma: srpski latinica.',
                'Pripremi zapisnik u Word formatu.',
                'Strogo filtriraj: samo stavke relevantne za investitora (obim, rok, cena, odluke, rizici, zahtevi).',
                'Svaka tema u agendi mora imati kontekst: na šta se odnosi (projekat, obim, rok/cena) — ne samo kratak naslov.',
                'Upadice i interno ćaskanje IZOSTAVI iz agende/zaključaka ili označi kao upadica.',
                'Ne izmišljaj teme da bi „popunio“ listu — bolje manje tačnih stavki.',
            ],
        ],
    ];

    /** @var array<string, string> */
    public const MEETING_TYPES = [
        'koordinacioni' => 'Koordinacioni sastanak na gradilištu',
        'kooperanti' => 'Sastanak sa kooperantima na gradilištu',
        'interni' => 'Interni sastanak',
        'investitori' => 'Sastanak sa investitorima',
    ];

    /** Fiksne teme DI.OB.01 za koordinacioni sastanak. */
    public const KOORDINACIONI_TEME = [
        'BZR',
        'KVALITET RADOVA',
        'DINAMIKA IZVOĐENJA',
        'KAŠNJENJE RADOVA',
        'FINANSIJE',
        'NABAVKA / UGOVARANJE',
        'NOVI PROJEKAT',
        'RAZNO',
    ];

    protected $fillable = [
        'project_id',
        'user_id',
        'title',
        'meeting_number',
        'meeting_type',
        'grupa_radova_id',
        'meeting_date',
        'record_date',
        'location',
        'storage_location',
        'start_time',
        'end_time',
        'participants',
        'absent_participants',
        'transcript',
        'transcript_raw',
        'agenda',
        'conclusions',
        'action_items',
        'prepared_by',
        'distribution_list',
        'whisper_job_id',
        'whisper_status',
        'whisper_error',
        'whisper_notified_at',
        'ai_status',
        'ai_error',
        'audio_path',
        'audio_original_name',
        'manual_docx_path',
        'manual_docx_original_name',
        'manual_docx_uploaded_at',
        'attachments',
        'export_format',
        'status',
        'email_sent_at',
        'ready_for_send_at',
        'ready_for_send_by',
        'ready_docx_path',
        'ready_docx_original_name',
        'drive_file_id',
        'drive_file_name',
        'drive_web_view_link',
    ];

    protected $casts = [
        'meeting_date' => 'date',
        'record_date' => 'date',
        'manual_docx_uploaded_at' => 'datetime',
        'email_sent_at' => 'datetime',
        'ready_for_send_at' => 'datetime',
        'whisper_notified_at' => 'datetime',
        'attachments' => 'array',
    ];

    public function emailWasSent(): bool
    {
        return $this->email_sent_at !== null;
    }

    public function isReadyForSend(): bool
    {
        return $this->ready_for_send_at !== null;
    }

    public function notificationSubject(): string
    {
        $title = $this->title ?: ('Zapisnik #'.$this->id);

        return 'Zapisnik sastanka — '.$title;
    }

    /**
     * Link koji ide u mejl: Drive ako postoji, inače stranica sa dokumentom.
     */
    public function sharedDocumentUrl(): string
    {
        if (filled($this->drive_web_view_link)) {
            return (string) $this->drive_web_view_link;
        }

        return $this->exists
            ? route('meeting.zapisnik.document', $this)
            : url('/');
    }

    public function notificationBody(): string
    {
        $title = $this->title ?: ('Zapisnik #'.$this->id);
        $date = $this->meeting_date?->format('d.m.Y') ?: $this->created_at?->format('d.m.Y');
        $project = $this->project?->name;

        $body = "Poštovani,\n\nDostupan je zapisnik sastanka: {$title}"
            .($date ? "\nDatum: {$date}" : '')
            .($project ? "\nProjekat: {$project}" : '')
            ."\n\nDokument:\n".$this->sharedDocumentUrl()."\n";

        return $body;
    }

    public function statusLabel(): string
    {
        if ($this->emailWasSent()) {
            return 'Mail poslat';
        }
        if ($this->isReadyForSend() && $this->manual_docx_path) {
            return 'Gotov';
        }
        if ($this->isReadyForSend()) {
            return 'Spreman za slanje';
        }
        if ($this->manual_docx_path) {
            return 'Gotov Word';
        }

        return match ((string) $this->status) {
            'uploaded' => 'Gotov Word',
            'transcribing', 'whisper' => 'Transkript',
            'transcribed' => 'Transkript spreman',
            'ai_processing', 'queued', 'processing' => 'AI obrada',
            'ready' => 'Nacrt',
            default => 'Nacrt',
        };
    }

    public function statusBadgeClass(): string
    {
        if ($this->emailWasSent()) {
            return 'bg-secondary';
        }
        if ($this->isReadyForSend()) {
            return 'bg-darkblue';
        }
        if ($this->manual_docx_path) {
            return 'bg-success';
        }

        return 'bg-secondary';
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function readyForSendBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ready_for_send_by');
    }

    public function grupaRadova(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Kategorije\GrupaRadova::class, 'grupa_radova_id');
    }

    public function isCoordinationMeeting(): bool
    {
        if (self::normalizeMeetingType($this->meeting_type) === 'koordinacioni') {
            return true;
        }

        return (bool) preg_match('/koordinacion/iu', (string) $this->title);
    }

    public function meetingTypeLabel(): string
    {
        $key = (string) ($this->meeting_type ?: 'koordinacioni');

        return self::MEETING_TYPES[$key] ?? $key;
    }

    public static function normalizeMeetingType(?string $type): string
    {
        $type = trim((string) $type);

        return array_key_exists($type, self::MEETING_TYPE_PROMPTS) ? $type : 'koordinacioni';
    }

    /**
     * Tačan prompt iz uputstva (linija po linija), za izabrani tip.
     */
    public static function promptForType(?string $type): string
    {
        $type = self::normalizeMeetingType($type);
        $lines = self::MEETING_TYPE_PROMPTS[$type]['lines'] ?? [];

        return implode("\n", $lines);
    }

    /**
     * @return array<string, array{label: string, lines: list<string>}>
     */
    public static function chatgptPromptTemplates(): array
    {
        return self::MEETING_TYPE_PROMPTS;
    }

    /**
     * Primaoci iz polja učesnika (email + prikazno ime).
     *
     * @return list<array{email: string, label: string}>
     */
    public function participantRecipients(): array
    {
        $raw = trim((string) ($this->participants ?? ''));
        if ($raw === '') {
            return [];
        }

        $out = [];
        $seen = [];
        foreach (preg_split('/[;\n]+/u', $raw) ?: [] as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            $label = $part;
            $email = null;
            if (preg_match('/^(.*?)\s*<([^>]+)>\s*$/u', $part, $m)) {
                $label = trim($m[1]) !== '' ? trim($m[1]) : trim($m[2]);
                $email = strtolower(trim($m[2]));
            } elseif (preg_match('/^(.*?)\s*\(([^)]+@[^)]+)\)\s*$/u', $part, $m)) {
                $label = trim($m[1]) !== '' ? trim($m[1]) : trim($m[2]);
                $email = strtolower(trim($m[2]));
            } elseif (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $part, $m)) {
                $email = strtolower($m[0]);
                $label = $part === $m[0] ? $email : trim(str_replace($m[0], '', $part));
                $label = trim($label, " \t\n\r\0\x0B,<>()") ?: $email;
            }

            if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
                continue;
            }
            $seen[$email] = true;
            $out[] = ['email' => $email, 'label' => $label];
        }

        return $out;
    }
}

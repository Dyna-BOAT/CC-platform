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
                'Grupiši informacije po projektima.',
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
                'Ne izmišljaj teme da bi „popunio“ listu — bolje manje tačnih stavki.',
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
    ];

    protected $casts = [
        'meeting_date' => 'date',
        'record_date' => 'date',
        'manual_docx_uploaded_at' => 'datetime',
        'attachments' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function grupaRadova(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Kategorije\GrupaRadova::class, 'grupa_radova_id');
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
}

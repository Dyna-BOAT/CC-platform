<?php

namespace App\Services\AI\Vision;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Vision klijent za gradilišne fotografije — lokalni site-vision-api (nije Ollama).
 * Šalje trenutnu + prethodnu sliku radi poređenja napretka.
 */
class SitePhotoVisionClient
{
    public function enabled(): bool
    {
        return (bool) config('ai.site_vision.enabled', false);
    }

    /**
     * @param  array{
     *   previous_path?: ?string,
     *   previous_description?: ?string,
     *   previous_taken_at?: ?string
     * }  $previous
     * @return array{
     *   description: string,
     *   diary_entry: string,
     *   elements: list<string>,
     *   progress_delta: string,
     *   raw?: string|null
     * }
     */
    public function describe(
        string $absolutePath,
        string $projectName = '',
        ?string $takenAt = null,
        array $previous = []
    ): array {
        if (! $this->enabled()) {
            throw new RuntimeException('SITE_VISION_ENABLED nije uključen.');
        }
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            throw new RuntimeException('Slika nije čitljiva: '.$absolutePath);
        }

        $provider = (string) config('ai.site_vision.provider', 'http');

        return $provider === 'openai'
            ? $this->viaOpenAiCompat($absolutePath, $projectName, $takenAt, $previous)
            : $this->viaHttpService($absolutePath, $projectName, $takenAt, $previous);
    }

    /**
     * @param  array<string, mixed>  $previous
     * @return array{description: string, diary_entry: string, elements: list<string>, progress_delta: string, raw?: string|null}
     */
    private function viaHttpService(string $absolutePath, string $projectName, ?string $takenAt, array $previous): array
    {
        $base = rtrim((string) config('ai.site_vision.base_url'), '/');
        $timeout = (int) config('ai.site_vision.timeout', 300);
        $connect = (int) config('ai.site_vision.connect_timeout', 15);

        $request = Http::timeout($timeout)
            ->connectTimeout($connect)
            ->attach('file', file_get_contents($absolutePath), basename($absolutePath));

        $prevPath = isset($previous['previous_path']) ? (string) $previous['previous_path'] : '';
        if ($prevPath !== '' && is_file($prevPath) && is_readable($prevPath)) {
            $request = $request->attach('previous_file', file_get_contents($prevPath), basename($prevPath));
        }

        $response = $request->post($base.'/v1/describe', [
            'project_name' => $projectName,
            'taken_at' => $takenAt ?? '',
            'previous_description' => (string) ($previous['previous_description'] ?? ''),
            'previous_taken_at' => (string) ($previous['previous_taken_at'] ?? ''),
            'model' => (string) config('ai.site_vision.model', ''),
        ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                'Site vision HTTP '.$response->status().': '.mb_substr($response->body(), 0, 400)
            );
        }

        return $this->normalizePayload($response->json() ?? []);
    }

    /**
     * @param  array<string, mixed>  $previous
     * @return array{description: string, diary_entry: string, elements: list<string>, progress_delta: string, raw?: string|null}
     */
    private function viaOpenAiCompat(string $absolutePath, string $projectName, ?string $takenAt, array $previous): array
    {
        $base = rtrim((string) config('ai.site_vision.base_url', 'https://api.openai.com/v1'), '/');
        if (! str_ends_with($base, '/v1')) {
            $base .= '/v1';
        }
        $key = (string) config('ai.site_vision.api_key', '');
        $model = (string) config('ai.site_vision.model', 'gpt-4o-mini');
        $timeout = (int) config('ai.site_vision.timeout', 300);

        $mime = mime_content_type($absolutePath) ?: 'image/jpeg';
        $b64 = base64_encode((string) file_get_contents($absolutePath));
        $prompt = $this->prompt($projectName, $takenAt, $previous);

        $content = [
            ['type' => 'text', 'text' => $prompt],
            ['type' => 'image_url', 'image_url' => [
                'url' => 'data:'.$mime.';base64,'.$b64,
            ]],
        ];

        $prevPath = isset($previous['previous_path']) ? (string) $previous['previous_path'] : '';
        if ($prevPath !== '' && is_file($prevPath)) {
            $prevMime = mime_content_type($prevPath) ?: 'image/jpeg';
            $prevB64 = base64_encode((string) file_get_contents($prevPath));
            $content[] = ['type' => 'text', 'text' => 'Prethodna fotografija (za poređenje):'];
            $content[] = ['type' => 'image_url', 'image_url' => [
                'url' => 'data:'.$prevMime.';base64,'.$prevB64,
            ]];
        }

        $request = Http::timeout($timeout)->acceptJson();
        if ($key !== '') {
            $request = $request->withToken($key);
        }

        $response = $request->post($base.'/chat/completions', [
            'model' => $model,
            'temperature' => 0.2,
            'messages' => [[
                'role' => 'user',
                'content' => $content,
            ]],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                'Site vision OpenAI '.$response->status().': '.mb_substr($response->body(), 0, 400)
            );
        }

        $text = trim((string) $response->json('choices.0.message.content'));

        return $this->parseModelText($text);
    }

    /**
     * @param  array<string, mixed>  $previous
     */
    public function prompt(string $projectName, ?string $takenAt, array $previous = []): string
    {
        $meta = trim(
            ($projectName !== '' ? 'Projekat: '.$projectName.'. ' : '')
            .($takenAt ? 'Datum snimka: '.$takenAt.'. ' : '')
        );
        $prevDesc = trim((string) ($previous['previous_description'] ?? ''));
        $prevAt = trim((string) ($previous['previous_taken_at'] ?? ''));
        $prevBlock = '';
        if ($prevDesc !== '' || $prevAt !== '') {
            $prevBlock = "\nPrethodni izveštaj".($prevAt !== '' ? " ({$prevAt})" : '').":\n{$prevDesc}\n";
        }

        return <<<TXT
Ti si građevinski nadzornik. Analiziraj fotografiju sa gradilišta.
{$meta}
{$prevBlock}
Odgovori ISKLJUČIVO na srpskom (latinica), u JSON formatu bez markdown ograde:
{
  "description": "Detaljan opis na srpskom: pozicija (sprat/fasada/temelj…), elementi sa BROJEM gde je vidljivo (npr. 4× stub, 2× zid), materijal, oprema",
  "diary_entry": "1 kratak pasus za građevinski dnevnik (formalni ton, srpski)",
  "elements": ["npr. 4× stubovi", "armatura", "oplata"],
  "progress_delta": "Iste pozicije u odnosu na prethodni snimak + šta je novo/odrađeno + promena broja elemenata. Ako nema prethodnog: referentni unos."
}
Obavezno: jezik srpski; broji elemente kad je moguće; upari iste pozicije sa prethodnim snimkom. Ne izmišljaj brojke koje nisu vidljive.
TXT;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{description: string, diary_entry: string, elements: list<string>, progress_delta: string, raw?: string|null}
     */
    private function normalizePayload(array $data): array
    {
        $description = trim((string) ($data['description'] ?? ''));
        $diary = trim((string) ($data['diary_entry'] ?? $data['diary'] ?? ''));
        $progress = trim((string) ($data['progress_delta'] ?? ''));
        $elements = $data['elements'] ?? [];
        if (! is_array($elements)) {
            $elements = [];
        }
        $elements = array_values(array_filter(array_map(
            static fn ($e) => trim((string) $e),
            $elements
        ), static fn ($e) => $e !== ''));

        if ($description === '' && isset($data['raw'])) {
            return $this->parseModelText((string) $data['raw']);
        }
        if ($description === '') {
            throw new RuntimeException('Vision servis nije vratio opis.');
        }
        if ($diary === '') {
            $diary = $description;
        }
        if ($progress !== '' && ! str_contains($description, 'Napredak u odnosu')) {
            $description = rtrim($description)."\n\nNapredak: ".$progress;
        }

        return [
            'description' => $description,
            'diary_entry' => $diary,
            'elements' => $elements,
            'progress_delta' => $progress,
            'raw' => isset($data['raw']) ? (string) $data['raw'] : null,
        ];
    }

    /**
     * @return array{description: string, diary_entry: string, elements: list<string>, progress_delta: string, raw?: string|null}
     */
    private function parseModelText(string $text): array
    {
        $raw = trim($text);
        if ($raw === '') {
            throw new RuntimeException('Vision model je vratio prazan odgovor.');
        }

        if (preg_match('/\{.*\}/s', $raw, $m)) {
            $json = json_decode($m[0], true);
            if (is_array($json)) {
                $description = trim((string) ($json['description'] ?? ''));
                $diary = trim((string) ($json['diary_entry'] ?? $json['diary'] ?? ''));
                $progress = trim((string) ($json['progress_delta'] ?? ''));
                $elements = $json['elements'] ?? [];
                if (! is_array($elements)) {
                    $elements = [];
                }
                if ($description !== '') {
                    if ($progress !== '' && ! str_contains($description, 'Napredak')) {
                        $description = rtrim($description)."\n\nNapredak: ".$progress;
                    }

                    return [
                        'description' => $description,
                        'diary_entry' => $diary !== '' ? $diary : $description,
                        'elements' => array_values(array_filter(array_map(
                            static fn ($e) => trim((string) $e),
                            $elements
                        ))),
                        'progress_delta' => $progress,
                        'raw' => $raw,
                    ];
                }
            }
        }

        return [
            'description' => $raw,
            'diary_entry' => $raw,
            'elements' => [],
            'progress_delta' => '',
            'raw' => $raw,
        ];
    }
}

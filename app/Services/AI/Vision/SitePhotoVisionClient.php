<?php

namespace App\Services\AI\Vision;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Vision klijent za gradilišne fotografije — OpenAI-compat ili lokalni site-vision-api.
 * Namerno nije Ollama.
 */
class SitePhotoVisionClient
{
    public function enabled(): bool
    {
        return (bool) config('ai.site_vision.enabled', false);
    }

    /**
     * @return array{description: string, diary_entry: string, raw?: string}
     */
    public function describe(string $absolutePath, string $projectName = '', ?string $takenAt = null): array
    {
        if (! $this->enabled()) {
            throw new RuntimeException('SITE_VISION_ENABLED nije uključen.');
        }
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            throw new RuntimeException('Slika nije čitljiva: '.$absolutePath);
        }

        $provider = (string) config('ai.site_vision.provider', 'http');

        return $provider === 'openai'
            ? $this->viaOpenAiCompat($absolutePath, $projectName, $takenAt)
            : $this->viaHttpService($absolutePath, $projectName, $takenAt);
    }

    /**
     * @return array{description: string, diary_entry: string, raw?: string}
     */
    private function viaHttpService(string $absolutePath, string $projectName, ?string $takenAt): array
    {
        $base = rtrim((string) config('ai.site_vision.base_url'), '/');
        $timeout = (int) config('ai.site_vision.timeout', 180);
        $connect = (int) config('ai.site_vision.connect_timeout', 15);

        $response = Http::timeout($timeout)
            ->connectTimeout($connect)
            ->attach('file', file_get_contents($absolutePath), basename($absolutePath))
            ->post($base.'/v1/describe', [
                'project_name' => $projectName,
                'taken_at' => $takenAt ?? '',
                'model' => (string) config('ai.site_vision.model', 'gemini-2.0-flash'),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                'Site vision HTTP '.$response->status().': '.mb_substr($response->body(), 0, 400)
            );
        }

        return $this->normalizePayload($response->json() ?? []);
    }

    /**
     * @return array{description: string, diary_entry: string, raw?: string}
     */
    private function viaOpenAiCompat(string $absolutePath, string $projectName, ?string $takenAt): array
    {
        $base = rtrim((string) config('ai.site_vision.base_url', 'https://api.openai.com/v1'), '/');
        if (! str_ends_with($base, '/v1')) {
            $base .= '/v1';
        }
        $key = (string) config('ai.site_vision.api_key', '');
        $model = (string) config('ai.site_vision.model', 'gpt-4o-mini');
        $timeout = (int) config('ai.site_vision.timeout', 180);

        $mime = mime_content_type($absolutePath) ?: 'image/jpeg';
        $b64 = base64_encode((string) file_get_contents($absolutePath));
        $prompt = $this->prompt($projectName, $takenAt);

        $request = Http::timeout($timeout)->acceptJson();
        if ($key !== '') {
            $request = $request->withToken($key);
        }

        $response = $request->post($base.'/chat/completions', [
            'model' => $model,
            'temperature' => 0.2,
            'messages' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'text', 'text' => $prompt],
                    ['type' => 'image_url', 'image_url' => [
                        'url' => 'data:'.$mime.';base64,'.$b64,
                    ]],
                ],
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

    public function prompt(string $projectName, ?string $takenAt): string
    {
        $meta = trim(
            ($projectName !== '' ? 'Projekat: '.$projectName.'. ' : '')
            .($takenAt ? 'Datum snimka: '.$takenAt.'. ' : '')
        );

        return <<<TXT
Ti si građevinski nadzornik. Analiziraj fotografiju sa gradilišta.
{$meta}
Odgovori ISKLJUČIVO na srpskom, u JSON formatu bez markdown ograde:
{
  "description": "2-4 rečenice: šta se vidi (radovi, materijal, oprema, zona objekta, napredak)",
  "diary_entry": "1 kratak pasus pogodan za unos u građevinski dnevnik / knjigu (formalni ton, datum ako postoji)"
}
Ne izmišljaj brojke koje nisu vidljive. Ako je slika nejasna, reci to u description.
TXT;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{description: string, diary_entry: string, raw?: string}
     */
    private function normalizePayload(array $data): array
    {
        $description = trim((string) ($data['description'] ?? ''));
        $diary = trim((string) ($data['diary_entry'] ?? $data['diary'] ?? ''));
        if ($description === '' && isset($data['raw'])) {
            return $this->parseModelText((string) $data['raw']);
        }
        if ($description === '') {
            throw new RuntimeException('Vision servis nije vratio opis.');
        }
        if ($diary === '') {
            $diary = $description;
        }

        return [
            'description' => $description,
            'diary_entry' => $diary,
            'raw' => isset($data['raw']) ? (string) $data['raw'] : null,
        ];
    }

    /**
     * @return array{description: string, diary_entry: string, raw?: string}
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
                if ($description !== '') {
                    return [
                        'description' => $description,
                        'diary_entry' => $diary !== '' ? $diary : $description,
                        'raw' => $raw,
                    ];
                }
            }
        }

        return [
            'description' => $raw,
            'diary_entry' => $raw,
            'raw' => $raw,
        ];
    }
}

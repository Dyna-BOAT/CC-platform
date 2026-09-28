<?php

namespace App\Services\DirectorVoice;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;

class DirectorVoiceTtsService
{
    /**
     * @return array{contents: string, mime: string}
     */
    public function synthesize(string $text): array
    {
        $speech = new OfferSpeechText;
        $text = $speech->forSpeech($text);
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($text === '') {
            throw new RuntimeException('Nema teksta za čitanje.');
        }
        // Duži chunkovi — brojevi kao reči traže više mesta
        $text = mb_substr($text, 0, 450);

        try {
            return $this->viaGoogle($text);
        } catch (\Throwable $e) {
            $fallback = $this->viaEspeak($text);
            if ($fallback !== null) {
                return $fallback;
            }

            throw new RuntimeException('Srpski čitač nije dostupan: '.$e->getMessage());
        }
    }

    /**
     * @return array{contents: string, mime: string}
     */
    private function viaGoogle(string $text): array
    {
        $response = Http::timeout(20)
            ->connectTimeout(8)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => '*/*',
                'Referer' => 'https://translate.google.com/',
            ])
            ->get('https://translate.google.com/translate_tts', [
                'ie' => 'UTF-8',
                'client' => 'tw-ob',
                'tl' => 'sr',
                'q' => $text,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('HTTP '.$response->status());
        }

        $body = $response->body();
        if (strlen($body) < 80) {
            throw new RuntimeException('Prazan audio.');
        }

        return [
            'contents' => $body,
            'mime' => 'audio/mpeg',
        ];
    }

    /**
     * @return array{contents: string, mime: string}|null
     */
    private function viaEspeak(string $text): ?array
    {
        $bin = $this->espeakBinary();
        if ($bin === null) {
            return null;
        }

        $wav = tempnam(sys_get_temp_dir(), 'srtts').'.wav';
        $voice = $this->espeakVoice($bin);
        $process = new Process([$bin, '-v', $voice, '-s', '132', '-w', $wav, $text]);
        $process->setTimeout(20);
        $process->run();

        if (! $process->isSuccessful() || ! is_file($wav) || filesize($wav) < 80) {
            @unlink($wav);

            return null;
        }

        $contents = (string) file_get_contents($wav);
        @unlink($wav);

        return [
            'contents' => $contents,
            'mime' => 'audio/wav',
        ];
    }

    private function espeakBinary(): ?string
    {
        foreach (['espeak-ng', 'espeak'] as $name) {
            $process = new Process(['bash', '-lc', 'command -v '.escapeshellarg($name)]);
            $process->run();
            $path = trim($process->getOutput());
            if ($path !== '' && is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    private function espeakVoice(string $bin): string
    {
        $process = new Process([$bin, '--voices=sr']);
        $process->setTimeout(8);
        $process->run();
        $out = $process->getOutput();
        if (str_contains($out, 'sr-latin') || str_contains($out, 'sr_latin')) {
            return 'sr-latin';
        }

        return 'sr';
    }
}

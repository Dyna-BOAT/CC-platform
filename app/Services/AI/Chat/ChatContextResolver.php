<?php

namespace App\Services\AI\Chat;

class ChatContextResolver
{
    public function __construct(
        private readonly ProjectRagRetriever $retriever,
    ) {}

    /**
     * Proširi kratko follow-up pitanje koristeći prethodni kontekst razgovora.
     *
     * @param  list<array{role: string, content: string, agent?: string|null}>  $history
     */
    public function expandQuestion(string $question, array $history = []): string
    {
        $question = trim($question);
        if ($question === '' || $history === []) {
            return $question;
        }

        if ($this->retriever->detectIntent($question) === 'weather') {
            return $question;
        }

        if (! $this->looksLikeWeatherFollowUp($question)) {
            return $question;
        }

        if (! $this->recentContextIsWeather($history)) {
            return $question;
        }

        $topic = $this->extractWeatherTopic($history);
        $when = $this->normalizeWhenPhrase($question);

        if (preg_match('/naredn|prognoz\w*|vreme\b/u', mb_strtolower($when))
            || preg_match('/\b(beograd|novi\s+sad|ni[sš]|kragujevac|subotica)\b/u', mb_strtolower($when))) {
            return trim('Koja je prognoza za '.$when.' za narednih dana?');
        }

        return trim(sprintf('Da li pada %s %s na gradilištu?', $topic, $when));
    }

    /**
     * @param  list<array{role: string, content: string, agent?: string|null}>  $history
     */
    private function recentContextIsWeather(array $history): bool
    {
        for ($i = count($history) - 1; $i >= 0; $i--) {
            $entry = $history[$i];
            $role = (string) ($entry['role'] ?? '');

            if ($role === 'assistant') {
                return ($entry['agent'] ?? '') === 'weather';
            }

            if ($role === 'user') {
                return $this->retriever->detectIntent((string) ($entry['content'] ?? '')) === 'weather';
            }
        }

        return false;
    }

    /**
     * @param  list<array{role: string, content: string, agent?: string|null}>  $history
     */
    private function extractWeatherTopic(array $history): string
    {
        for ($i = count($history) - 1; $i >= 0; $i--) {
            $entry = $history[$i];
            if (($entry['role'] ?? '') !== 'user') {
                continue;
            }

            $q = mb_strtolower((string) ($entry['content'] ?? ''));
            if (preg_match('/\bsneg\b/u', $q)) {
                return 'sneg';
            }
            if (preg_match('/\bvetar\b/u', $q)) {
                return 'jak vetar';
            }
            if (preg_match('/temperatur/u', $q)) {
                return 'temperatura ekstremna';
            }

            break;
        }

        return 'kiša';
    }

    private function looksLikeWeatherFollowUp(string $question): bool
    {
        $q = mb_strtolower(trim($question, " \t\n\r\0\x0B?.!"));

        if (preg_match('/^(a|pa|i)\s/u', $q)) {
            $q = preg_replace('/^(a|pa|i)\s+/u', '', $q) ?? $q;
        }

        if (preg_match('/^(u|za)\s/u', $q)) {
            return true;
        }

        if (preg_match('/\b(danas|sutra|prekosutra|jutros|ve[cč]eras|veceras|naredn\w*\s+dan)\b/u', $q)) {
            return true;
        }

        if (preg_match('/\b(beograd|novi\s+sad|ni[sš]|kragujevac|subotica|zrenjanin)\b/u', $q)) {
            return true;
        }

        return (bool) preg_match('/\b(ponedeljak|utorak|sreda|[cč]etvrtak|petak|subota|nedelja)\b/u', $q);
    }

    private function normalizeWhenPhrase(string $question): string
    {
        $q = mb_strtolower(trim($question, " \t\n\r\0\x0B?.!"));

        if (preg_match('/^(a|pa|i)\s+(u|za)\s+(.+)$/u', $q, $m)) {
            return trim($m[2].' '.$m[3]);
        }

        if (preg_match('/^(a|pa|i)\s+(.+)$/u', $q, $m)) {
            return trim($m[2]);
        }

        return $q;
    }
}

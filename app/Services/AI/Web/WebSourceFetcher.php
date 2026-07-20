<?php

namespace App\Services\AI\Web;

use App\Models\AiAllowedDomain;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class WebSourceFetcher
{
    /**
     * @return array{title: string, text: string, content_hash: string}
     */
    public function fetch(string $url, bool $ignoreRateLimit = false): array
    {
        $this->assertHttpsUrl($url);
        $host = $this->extractHost($url);
        $this->assertDomainAllowed($host);
        $this->assertNotBlockedPath($url);
        if (! $ignoreRateLimit) {
            $this->enforceRateLimit($host);
        }

        $maxBytes = (int) config('ai.web_sources.max_bytes', 512000);
        $timeout = (int) config('ai.web_sources.timeout_seconds', 25);

        $response = Http::timeout($timeout)
            ->withOptions(['allow_redirects' => ['max' => 3, 'strict' => true, 'protocols' => ['https']]])
            ->withHeaders([
                'User-Agent' => 'StructuraAI-WebIndexer/1.0 (+https://structura)',
                'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
            ])
            ->get($url);

        if (! $response->successful()) {
            throw new \RuntimeException('HTTP '.$response->status().' pri učitavanju stranice.');
        }

        $contentType = strtolower((string) $response->header('Content-Type', ''));
        if (str_contains($contentType, 'application/pdf') || str_ends_with(strtolower(parse_url($url, PHP_URL_PATH) ?? ''), '.pdf')) {
            throw new \RuntimeException('PDF fajlovi nisu podržani bez parsera.');
        }

        if ($contentType !== '' && ! str_contains($contentType, 'text/html') && ! str_contains($contentType, 'text/plain') && ! str_contains($contentType, 'application/xhtml')) {
            throw new \RuntimeException('Nepodržan Content-Type: '.$contentType);
        }

        $body = $this->readBodyWithLimit($response->body(), $maxBytes);
        if ($this->looksLikeLoginPage($url, $body)) {
            throw new \RuntimeException('Stranica izgleda kao login — indeksiranje preskočeno.');
        }

        $title = $this->extractTitle($body) ?: $url;
        $text = $this->htmlToText($body);
        if (mb_strlen(trim($text)) < 20) {
            throw new \RuntimeException('Previše malo teksta na stranici za indeksiranje.');
        }

        return [
            'title' => Str::limit($title, 500, ''),
            'text' => $text,
            'content_hash' => hash('sha256', $text),
        ];
    }

    public function assertHttpsUrl(string $url): void
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https') {
            throw new \InvalidArgumentException('Dozvoljen je samo HTTPS URL (https://…).');
        }
        if (empty($parts['host'])) {
            throw new \InvalidArgumentException('URL nema validan host.');
        }
    }

    public function extractHost(string $url): string
    {
        $host = parse_url(trim($url), PHP_URL_HOST);

        return AiAllowedDomain::normalizeDomain((string) $host);
    }

    public function assertDomainAllowed(string $host): void
    {
        if (! AiAllowedDomain::hostIsAllowed($host)) {
            throw new \InvalidArgumentException('Domen „'.$host.'” nije na whitelist-i. Dodajte ga u panelu pre fetch-a.');
        }
    }

    public function assertNotBlockedPath(string $url): void
    {
        $path = strtolower((string) (parse_url($url, PHP_URL_PATH) ?? ''));
        if (preg_match('#/(login|signin|sign-in|auth|prijava|log-in)(/|$)#u', $path)) {
            throw new \InvalidArgumentException('URL putanja izgleda kao login stranica.');
        }
    }

    public function enforceRateLimit(string $host): void
    {
        $domainCooldown = (int) config('ai.web_sources.rate_limit_domain_seconds', 30);
        $globalMax = (int) config('ai.web_sources.rate_limit_global_per_hour', 10);
        $globalKey = 'ai_web_fetch_global:'.now()->format('YmdH');

        if ($domainCooldown > 0) {
            $domainKey = 'ai_web_fetch_domain:'.$host;
            if (Cache::has($domainKey)) {
                throw new \RuntimeException('Rate limit: sačekajte '.$domainCooldown.'s pre novog fetch-a za domen '.$host.'.');
            }
            Cache::put($domainKey, 1, $domainCooldown);
        }

        if ($globalMax > 0) {
            if (! Cache::has($globalKey)) {
                Cache::put($globalKey, 0, 3600);
            }
            $count = (int) Cache::increment($globalKey);
            if ($count > $globalMax) {
                throw new \RuntimeException('Rate limit: prekoračen globalni limit fetch-ova ('.$globalMax.'/h).');
            }
        }
    }

    private function readBodyWithLimit(string $body, int $maxBytes): string
    {
        if (strlen($body) > $maxBytes) {
            $body = substr($body, 0, $maxBytes);
        }

        return $body;
    }

    private function looksLikeLoginPage(string $url, string $html): bool
    {
        $lower = mb_strtolower($html);

        return (bool) preg_match('/<input[^>]+type=["\']password["\']/u', $lower)
            && (bool) preg_match('/<form\b/u', $lower);
    }

    private function extractTitle(string $html): ?string
    {
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            return trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return null;
    }

    private function htmlToText(string $html): string
    {
        $html = preg_replace('/<(script|style|noscript|iframe)[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $html = preg_replace('/<\/(p|div|h[1-6]|li|tr|br)>/i', "\n", $html) ?? $html;
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }
}

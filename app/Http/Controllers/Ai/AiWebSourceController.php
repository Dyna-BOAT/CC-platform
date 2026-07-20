<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Jobs\FetchWebSourceJob;
use App\Models\AiAllowedDomain;
use App\Models\AiWebSource;
use App\Services\AI\Web\WebSourceFetcher;
use App\Services\AI\Web\WebSourceIngestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AiWebSourceController extends Controller
{
    public function storeDomain(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'domain' => 'required|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);

        $domain = AiAllowedDomain::normalizeDomain($data['domain']);
        if ($domain === '' || ! str_contains($domain, '.')) {
            return back()->withInput()->with('error', 'Unesite validan domen (npr. paragraf.rs).');
        }

        AiAllowedDomain::query()->updateOrCreate(
            ['domain' => $domain],
            ['enabled' => true, 'notes' => $data['notes'] ?? null]
        );

        return back()->with('success', 'Domen „'.$domain.'” dodat na whitelist.');
    }

    public function destroyDomain(AiAllowedDomain $domain): RedirectResponse
    {
        $name = $domain->domain;
        $domain->delete();

        return back()->with('success', 'Domen „'.$name.'” uklonjen sa whitelist-e.');
    }

    public function storeSource(Request $request, WebSourceFetcher $fetcher): RedirectResponse
    {
        $data = $request->validate([
            'url' => 'required|string|max:2048',
            'title' => 'nullable|string|max:512',
            'scope' => 'required|in:global,project',
            'project_id' => 'nullable|integer|exists:projects,id',
            'collection_key' => 'nullable|string|in:web,legal',
            'fetch_now' => 'nullable|boolean',
        ]);

        $url = trim($data['url']);
        try {
            $fetcher->assertHttpsUrl($url);
            $host = $fetcher->extractHost($url);
            $fetcher->assertDomainAllowed($host);
            $fetcher->assertNotBlockedPath($url);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $projectId = ($data['scope'] ?? 'global') === 'project' ? (int) ($data['project_id'] ?? 0) : null;
        if (($data['scope'] ?? '') === 'project' && ! $projectId) {
            return back()->withInput()->with('error', 'Izaberite projekat za opseg „vezano za projekat”.');
        }

        $urlHash = AiWebSource::hashUrl($url);
        if (AiWebSource::query()->where('url_hash', $urlHash)->exists()) {
            return back()->withInput()->with('error', 'Ovaj URL je već dodat.');
        }

        $source = AiWebSource::query()->create([
            'url' => $url,
            'url_hash' => $urlHash,
            'domain' => $host,
            'title' => $data['title'] ?? null,
            'project_id' => $projectId ?: null,
            'collection_key' => $data['collection_key'] ?? 'web',
            'enabled' => true,
            'created_by' => auth()->id(),
        ]);

        if ($request->boolean('fetch_now')) {
            try {
                app(WebSourceIngestService::class)->ingest($source, true);
                return back()->with('success', 'URL sačuvan i indeksiran: '.$url);
            } catch (\Throwable $e) {
                return back()->with('error', 'URL sačuvan, ali fetch nije uspeo: '.$e->getMessage());
            }
        }

        return back()->with('success', 'URL sačuvan. Pokrenite „Osveži sada” ili `php artisan ai:refresh-web-sources --sync`.');
    }

    public function destroySource(AiWebSource $source): RedirectResponse
    {
        $url = $source->url;
        $source->delete();

        return back()->with('success', 'Uklonjen izvor: '.$url);
    }

    public function refreshSource(AiWebSource $source, WebSourceIngestService $ingest): RedirectResponse
    {
        try {
            $result = $ingest->ingest($source, true);

            return back()->with('success', $result['message']);
        } catch (\Throwable $e) {
            return back()->with('error', 'Fetch nije uspeo: '.$e->getMessage());
        }
    }

    public function refreshAll(): RedirectResponse
    {
        $ids = AiWebSource::query()->where('enabled', true)->pluck('id');
        foreach ($ids as $id) {
            FetchWebSourceJob::dispatch((int) $id, false);
        }

        return back()->with('success', 'Poslat fetch za '.$ids->count().' izvor(a) u queue.');
    }
}

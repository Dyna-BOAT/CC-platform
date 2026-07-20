<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiAllowedDomain;
use App\Models\AiDocument;
use App\Models\AiDocumentType;
use App\Models\AiProcessingLog;
use App\Models\AiSetting;
use App\Models\AiWebSource;
use App\Models\Project;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use App\Services\AI\Qdrant\QdrantService;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AiDashboardController extends Controller
{
    public function index(QdrantService $qdrant, QdrantCollectionManager $collections): View
    {
        $health = ['ok' => false, 'status' => 0, 'body' => 'unreachable'];
        $collectionRows = [];
        $totalVectors = 0;
        $collectionCount = 0;

        try {
            $health = $qdrant->health();
            if ($health['ok']) {
                $collectionRows = $collections->statusRows();
                $collectionCount = count(array_filter($collectionRows, fn ($r) => $r['exists']));
                $totalVectors = array_sum(array_column($collectionRows, 'points'));
            }
        } catch (\Throwable $e) {
            $health = ['ok' => false, 'status' => 0, 'body' => $e->getMessage()];
        }

        $lastLog = AiProcessingLog::query()->orderByDesc('id')->first();
        $recentErrors = AiProcessingLog::query()
            ->where('status', 'failed')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $documentTypes = AiDocumentType::optionsForSelect();
        $projects = Project::query()
            ->where('status', 'aktivan')
            ->orderBy('name')
            ->get(['id', 'name']);

        $recentManualDocs = AiDocument::query()
            ->where('source', 'manual')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $allowedDomains = AiAllowedDomain::query()->orderBy('domain')->get();
        $webSources = AiWebSource::query()->orderByDesc('id')->limit(50)->get();

        return view('ai.dashboard', [
            'health' => $health,
            'collectionRows' => $collectionRows,
            'collectionCount' => $collectionCount,
            'totalVectors' => $totalVectors,
            'lastLog' => $lastLog,
            'recentErrors' => $recentErrors,
            'storagePath' => 'docker/qdrant/storage',
            'settings' => [
                'provider' => AiSetting::getValue('ai.provider', config('ai.provider')),
                'prefix' => AiSetting::getValue('ai.qdrant.prefix', config('ai.qdrant.collection_prefix')),
                'dimensions' => AiSetting::getValue('ai.embedding.dimensions', config('ai.embedding.dimensions')),
                'init_at' => AiSetting::getValue('ai.init_at'),
            ],
            'qdrantUrl' => $qdrant->baseUrl(),
            'documentTypes' => $documentTypes,
            'projects' => $projects,
            'recentManualDocs' => $recentManualDocs,
            'aiDocumentTypesReady' => Schema::hasTable('ai_document_types'),
            'allowedDomains' => $allowedDomains,
            'webSources' => $webSources,
            'webSourcesReady' => Schema::hasTable('ai_web_sources'),
        ]);
    }
}

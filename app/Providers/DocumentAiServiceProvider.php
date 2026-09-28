<?php

namespace App\Providers;

use App\Services\DocumentAi\DoclingDocumentAiProvider;
use App\Services\DocumentAi\DocumentAiRouter;
use App\Services\DocumentAi\MistralOcrDocumentAiProvider;
use App\Services\DocumentAi\NativeOcrDocumentAiProvider;
use App\Services\DocumentAi\PpStructureDocumentAiProvider;
use Illuminate\Support\ServiceProvider;

class DocumentAiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DocumentAiRouter::class, function ($app) {
            return new DocumentAiRouter([
                $app->make(DoclingDocumentAiProvider::class),
                $app->make(PpStructureDocumentAiProvider::class),
                $app->make(MistralOcrDocumentAiProvider::class),
                $app->make(NativeOcrDocumentAiProvider::class),
            ]);
        });
    }
}

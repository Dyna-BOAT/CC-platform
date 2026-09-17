<?php

namespace App\Http\Middleware;

use App\Services\PlatformTranslationService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class SetPlatformLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $translations = app(PlatformTranslationService::class);
            $source = $translations->sourceCatalog();
            Lang::addLines($source, 'sr');
            config(['app.fallback_locale' => 'sr']);

            $active = $translations->activeLanguage();
            if ($active) {
                App::setLocale($active->code);
                if ($active->code !== 'sr') {
                    Lang::addLines($translations->linesFor($active), $active->code);
                }
                View::share('activePlatformLanguage', $active);
            } else {
                App::setLocale('sr');
            }
        } catch (\Throwable $e) {
            App::setLocale('sr');
            Log::warning('Platform locale could not be loaded', ['error' => $e->getMessage()]);
        }

        return $next($request);
    }
}

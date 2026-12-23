<?php

namespace App\Providers;

use App\Models\Project;
use App\Models\CommunicationPlan;
use App\Models\DinamikaIzvodjenja;
use App\Models\DinamikaStavkaChange;
use App\Models\PlanUgovaranja;
use App\Models\ProjectCommAttachment;
use App\Models\ProjectLicnaKarta;
use App\Models\ProjectMesecnoPracenje;
use App\Models\ProjectWeeklyReport;
use App\Models\PonudaDokument;
use App\Models\UgovorInvestitor;
use App\Models\UgovorPodizvodjac;
use App\Observers\PonudaDokumentObserver;
use App\Observers\ProjectObserver;
use App\Observers\ProjectAssistantCacheObserver;
use App\Services\CompanyBrandService;
use App\Services\Predmer\Contracts\PredmerAiEnrichmentAgent;
use App\Services\Predmer\NullPredmerAiEnrichmentAgent;
use App\Services\Predmer\OllamaPredmerAiEnrichmentAgent;
use App\Services\AI\Embeddings\EmbeddingProviderInterface;
use App\Services\AI\Embeddings\FakeEmbeddingProvider;
use App\Services\AI\Embeddings\OllamaEmbeddingProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Storage;
use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;
use Google\Client as GoogleClient;
use Google\Service\Drive as GoogleServiceDrive;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\Repository as CacheRepositoryContract;
use Illuminate\Queue\Console\WorkCommand;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;

/**
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection|\Illuminate\Notifications\DatabaseNotification[] $notifications
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection|\Illuminate\Notifications\DatabaseNotification[] $unreadNotifications
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PredmerAiEnrichmentAgent::class, function ($app) {
            $agent = (string) config('predmer.ai.agent', 'ollama');
            if (! config('predmer.ai.enabled', true) || $agent === 'none') {
                return $app->make(NullPredmerAiEnrichmentAgent::class);
            }
            if ($agent === 'ollama') {
                return $app->make(OllamaPredmerAiEnrichmentAgent::class);
            }

            return $app->make(NullPredmerAiEnrichmentAgent::class);
        });

        $this->app->bind(EmbeddingProviderInterface::class, function ($app) {
            if ($app->environment('testing') || config('ai.provider') === 'fake') {
                return $app->make(FakeEmbeddingProvider::class);
            }

            return $app->make(OllamaEmbeddingProvider::class);
        });

        $this->app->singleton(CompanyBrandService::class);

        // Uvek file sesije (ne database) — i posle php artisan config:cache.
        config(['session.driver' => 'file']);

        $cacheStore = getenv('CACHE_STORE') ?: env('CACHE_STORE', 'file');
        config(['cache.default' => $cacheStore ?: 'file']);

        // queue:work inače izlazi sa code 0 kad vidi illuminate:queue:restart.
        // Docker petlja + deljeni cache → restart-loop. Array cache samo za WorkCommand
        // (AI job i dalje koristi Cache facade / podrazumevani store).
        $this->app->when(WorkCommand::class)
            ->needs(CacheRepositoryContract::class)
            ->give(fn () => new CacheRepository(new ArrayStore));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $appUrl = (string) config('app.url');
        if (str_starts_with($appUrl, 'https://')) {
            URL::forceScheme('https');
        }

        Paginator::useBootstrapFive();

        Project::observe(ProjectObserver::class);
        PonudaDokument::observe(PonudaDokumentObserver::class);

        Event::listen(WorkerStopping::class, function (WorkerStopping $event): void {
            if (! app()->runningInConsole()) {
                return;
            }
            $argv = $_SERVER['argv'] ?? [];
            if (! in_array('queue:work', $argv, true)) {
                return;
            }
            fwrite(STDERR, '[queue] WorkerStopping status='.$event->status.PHP_EOL);
        });

        if (class_exists(ProjectAssistantCacheObserver::class)) {
            foreach ([
                PlanUgovaranja::class,
                DinamikaIzvodjenja::class,
                DinamikaStavkaChange::class,
                CommunicationPlan::class,
                ProjectMesecnoPracenje::class,
                ProjectLicnaKarta::class,
                UgovorInvestitor::class,
                UgovorPodizvodjac::class,
                ProjectWeeklyReport::class,
                ProjectCommAttachment::class,
            ] as $modelClass) {
                if (class_exists($modelClass)) {
                    $modelClass::observe(ProjectAssistantCacheObserver::class);
                }
            }
        }

        Storage::extend('google', function ($app, $config) {
            $client = new GoogleClient();
            $client->setClientId($config['clientId']);
            $client->setClientSecret($config['clientSecret']);
            $client->refreshToken($config['refreshToken']);

            $service = new GoogleServiceDrive($client);
            $adapter = new GoogleDriveAdapter($service, $config['folderId'] ?? null);

            $filesystem = new Filesystem($adapter);

            return new FilesystemAdapter($filesystem, $adapter, $config);
        });

        View::composer('*', function ($view) {
            $name = (string) ($view->getName() ?? '');
            if (str_contains($name, 'exceptions-renderer') || str_contains($name, 'errors::')) {
                return;
            }

            try {
                $brand = app(CompanyBrandService::class);
                $view->with('companyBrandName', $brand->displayName());
                $view->with('companyBrandLogo', $brand->logoUrl());
            } catch (\Throwable) {
                // Layouts fall back to the Structura Concept logo.
            }

            try {
                if (Auth::check()) {
                    $user = Auth::user();

                    $notifications = cache()->remember(
                        'user_notifications_'.$user->id,
                        now()->addMinutes(360),
                        fn () => method_exists($user, 'unreadNotifications')
                            ? $user->unreadNotifications()->latest()->take(5)->get()
                            : collect()
                    );

                    $view->with('userNotifications', $notifications);
                }
            } catch (\Throwable) {
                $view->with('userNotifications', collect());
            }
        });

        // Blade directive to format numbers as 1.234.567,89
        Blade::directive('money', function ($expression) {
            return "<?php echo is_null($expression) ? '' : number_format($expression, 2, ',', '.'); ?>";
        });
    }
}

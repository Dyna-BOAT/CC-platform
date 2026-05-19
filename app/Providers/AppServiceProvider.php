<?php

namespace App\Providers;

use App\Models\Project;
use App\Observers\ProjectObserver;
use App\Services\Predmer\Contracts\PredmerAiEnrichmentAgent;
use App\Services\Predmer\NullPredmerAiEnrichmentAgent;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Storage;
use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;
use Google\Client as GoogleClient;
use Google\Service\Drive as GoogleServiceDrive;
use Illuminate\Support\Facades\Auth;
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
        $this->app->bind(PredmerAiEnrichmentAgent::class, NullPredmerAiEnrichmentAgent::class);

        // Posle config:cache env() u providerima ne čita .env — koristimo getenv (Docker / server env).
        // Sprečava traženje tabele sessions kad je SESSION_DRIVER=file u .env ali keš još kaže database.
        $sessionDriver = getenv('SESSION_DRIVER') ?: env('SESSION_DRIVER', 'file');
        $cacheStore = getenv('CACHE_STORE') ?: env('CACHE_STORE', 'file');

        config([
            'session.driver' => $sessionDriver ?: 'file',
            'cache.default' => $cacheStore ?: 'file',
        ]);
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

        Project::observe(ProjectObserver::class);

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
            if (Auth::check()) {
                $user = Auth::user();

                // Koristi cache da ne pravi upit svaki put
                $notifications = cache()->remember(
                    'user_notifications_' . $user->id,
                    now()->addMinutes(360), // cache 2 minuta
                    fn() => method_exists($user, 'unreadNotifications')
                        ? $user->unreadNotifications()->latest()->take(5)->get()
                        : collect()

                );

                $view->with('userNotifications', $notifications);
            }
        });

        // Blade directive to format numbers as 1.234.567,89
        Blade::directive('money', function ($expression) {
            return "<?php echo is_null($expression) ? '' : number_format($expression, 2, ',', '.'); ?>";
        });
    }
}

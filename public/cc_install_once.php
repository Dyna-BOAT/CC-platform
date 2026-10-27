<?php

/**
 * One-shot Loopia bootstrap: migrate, seed roles, create two superadmins.
 *
 * Usage (browser, once):
 *   https://collisionclean.tacticupster.com/cc_install_once.php?token=YOUR_TOKEN
 *
 * Optional POST fields: email1, name1, pass1, email2, name2, pass2
 * Defaults: Marijana + Predrag placeholders — override via form.
 *
 * DELETE this file immediately after a successful run.
 */

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Role;

$lockFile = dirname(__DIR__) . '/storage/app/cc_install.lock';
$autoload = dirname(__DIR__) . '/vendor/autoload.php';
$envFile = dirname(__DIR__) . '/.env';

header('Content-Type: text/html; charset=utf-8');

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fail(string $msg, int $code = 400): never
{
    http_response_code($code);
    echo '<pre>' . h($msg) . '</pre>';
    exit;
}

if (! is_file($autoload)) {
    fail('vendor/ missing — upload composer vendor or run composer install on the server.', 500);
}

if (! is_file($envFile)) {
    fail('.env missing in app root.', 500);
}

if (is_file($lockFile)) {
    fail('Already installed (storage/app/cc_install.lock). Delete that lock only if you intentionally re-run.', 403);
}

require $autoload;

$app = require dirname(__DIR__) . '/bootstrap/app.php';
/** @var Kernel $kernel */
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$tokenExpected = (string) env('CC_INSTALL_TOKEN', '');
$tokenGiven = (string) ($_GET['token'] ?? $_POST['token'] ?? '');

if ($tokenExpected === '' || $tokenExpected === 'change-me-to-a-long-random-string') {
    fail('Set a real CC_INSTALL_TOKEN in .env before running this installer.', 500);
}

if (! hash_equals($tokenExpected, $tokenGiven)) {
    fail('Invalid token.', 403);
}

$defaults = [
    'name1' => 'Marijana',
    'email1' => '',
    'pass1' => '',
    'name2' => 'Predrag',
    'email2' => '',
    'pass2' => '',
];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo '<!DOCTYPE html><html lang="sr"><head><meta charset="utf-8"><title>CC install</title>';
    echo '<style>body{font-family:system-ui;max-width:32rem;margin:2rem auto;padding:0 1rem}label{display:block;margin-top:.75rem}input{width:100%;padding:.4rem}button{margin-top:1.25rem;padding:.5rem 1rem}</style>';
    echo '</head><body><h1>Collision Clean — one-shot install</h1>';
    echo '<p>Migracije + RoleSeeder + 2× superadmin. Obriši ovaj fajl posle uspeha.</p>';
    echo '<form method="post">';
    echo '<input type="hidden" name="token" value="' . h($tokenGiven) . '">';
    foreach (['1' => 'Marijana', '2' => 'Predrag'] as $n => $label) {
        echo '<h3>' . h($label) . '</h3>';
        echo '<label>Ime <input name="name' . $n . '" value="' . h($defaults['name' . $n]) . '" required></label>';
        echo '<label>Email <input type="email" name="email' . $n . '" required></label>';
        echo '<label>Lozinka <input type="password" name="pass' . $n . '" minlength="10" required></label>';
    }
    echo '<button type="submit">Pokreni install</button></form></body></html>';
    exit;
}

$name1 = trim((string) ($_POST['name1'] ?? $defaults['name1']));
$email1 = strtolower(trim((string) ($_POST['email1'] ?? '')));
$pass1 = (string) ($_POST['pass1'] ?? '');
$name2 = trim((string) ($_POST['name2'] ?? $defaults['name2']));
$email2 = strtolower(trim((string) ($_POST['email2'] ?? '')));
$pass2 = (string) ($_POST['pass2'] ?? '');

if ($email1 === '' || $email2 === '' || $pass1 === '' || $pass2 === '') {
    fail('Both emails and passwords are required.');
}
if ($email1 === $email2) {
    fail('Emails must be different.');
}
if (strlen($pass1) < 10 || strlen($pass2) < 10) {
    fail('Passwords must be at least 10 characters.');
}

$log = [];

try {
    if (! env('APP_KEY')) {
        Artisan::call('key:generate', ['--force' => true]);
        $log[] = 'APP_KEY generated.';
    }

    Artisan::call('migrate', ['--force' => true]);
    $log[] = 'migrate: ' . trim(Artisan::output());

    (new RoleSeeder())->run();
    $log[] = 'RoleSeeder done.';

    if (! Role::where('name', 'superadmin')->exists()) {
        fail('Role superadmin missing after RoleSeeder.');
    }

    foreach (
        [
            ['name' => $name1, 'email' => $email1, 'password' => $pass1],
            ['name' => $name2, 'email' => $email2, 'password' => $pass2],
        ] as $row
    ) {
        $user = User::query()->firstOrNew(['email' => $row['email']]);
        $user->name = $row['name'];
        // User::$casts['password'] = 'hashed' — pass plain text
        $user->password = $row['password'];
        if ($user->isFillable('is_active')) {
            $user->is_active = true;
        }
        $user->save();
        if (! $user->hasRole('superadmin')) {
            $user->assignRole('superadmin');
        }
        $log[] = 'superadmin: ' . $row['email'];
    }

    try {
        Artisan::call('storage:link');
        $log[] = 'storage:link: ' . trim(Artisan::output());
    } catch (Throwable $e) {
        $log[] = 'storage:link skipped: ' . $e->getMessage();
    }

    Artisan::call('config:clear');
    Artisan::call('route:clear');
    Artisan::call('view:clear');
    $log[] = 'caches cleared.';

    if (! is_dir(dirname($lockFile))) {
        mkdir(dirname($lockFile), 0755, true);
    }
    file_put_contents($lockFile, date('c') . "\n");

    $self = __FILE__;
    $deleted = @unlink($self);
    $log[] = $deleted
        ? 'cc_install_once.php deleted.'
        : 'WARNING: delete public/cc_install_once.php manually NOW.';
} catch (Throwable $e) {
    fail('Install failed: ' . $e->getMessage() . "\n\n" . $e->getTraceAsString(), 500);
}

echo '<!DOCTYPE html><html lang="sr"><head><meta charset="utf-8"><title>CC install OK</title></head><body>';
echo '<h1>Install OK</h1><pre>' . h(implode("\n", $log)) . '</pre>';
echo '<p><a href="/login">Otvori login</a></p>';
echo '<p>Ukloni <code>CC_INSTALL_TOKEN</code> iz <code>.env</code>.</p>';
echo '</body></html>';

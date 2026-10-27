<?php

/**
 * Extract deploy/collision-clean-loopia.zip (or collision-clean-loopia.zip in app root)
 * into the Laravel root (parent of public/). Delete after use.
 *
 * https://collisionclean.tacticupster.com/cc_unzip_once.php?token=TOKEN
 */

declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');

$root = dirname(__DIR__);
$envFile = $root . '/.env';
$token = (string) ($_GET['token'] ?? '');

function env_token(string $envFile): string
{
    if (! is_file($envFile)) {
        return '';
    }
    foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
        if (str_starts_with($line, 'CC_INSTALL_TOKEN=')) {
            return trim(substr($line, strlen('CC_INSTALL_TOKEN=')), " \t\"'");
        }
    }

    return '';
}

$expected = env_token($envFile);
if ($expected === '' || ! hash_equals($expected, $token)) {
    http_response_code(403);
    echo "Invalid token or missing .env CC_INSTALL_TOKEN\n";
    exit;
}

$candidates = [
    $root . '/deploy/collision-clean-loopia.zip',
    $root . '/collision-clean-loopia.zip',
];
$zipPath = null;
foreach ($candidates as $c) {
    if (is_file($c)) {
        $zipPath = $c;
        break;
    }
}
if ($zipPath === null) {
    http_response_code(404);
    echo "Zip not found. Upload collision-clean-loopia.zip to app root or deploy/.\n";
    exit;
}

$zip = new ZipArchive();
if ($zip->open($zipPath) !== true) {
    http_response_code(500);
    echo "Cannot open zip\n";
    exit;
}

if (! $zip->extractTo($root)) {
    $zip->close();
    http_response_code(500);
    echo "extractTo failed\n";
    exit;
}
$zip->close();

@unlink($zipPath);
@unlink(__FILE__);

echo "OK extracted to {$root}\n";
echo "Next: ensure root .htaccess from deploy/loopia-root.htaccess, then open cc_install_once.php\n";

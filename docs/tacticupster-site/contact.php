<?php
/**
 * Contact form endpoint for TacticUpster company site.
 * 1) Ingest into platform Saradnja (primary)
 * 2) Also email admin@ via mail() as backup
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method']);
    exit;
}

$raw = file_get_contents('php://input');
$data = [];
$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
if (is_string($raw) && $raw !== '' && strpos($contentType, 'application/json') !== false) {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $data = $decoded;
    }
}
if ($data === []) {
    $data = $_POST;
}

$honeypot = trim((string) ($data['_gotcha'] ?? $data['website'] ?? ''));
if ($honeypot !== '') {
    echo json_encode(['ok' => true]);
    exit;
}

$name = trim((string) ($data['name'] ?? ''));
$company = trim((string) ($data['company'] ?? ''));
$email = trim((string) ($data['email'] ?? ''));
$phone = trim((string) ($data['phone'] ?? ''));
$message = trim((string) ($data['message'] ?? ''));

if ($name === '' || $company === '' || $email === '' || $message === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'invalid']);
    exit;
}

if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'email']);
    exit;
}

if (strlen($message) > 5000 || strlen($name) > 200) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'length']);
    exit;
}

$payload = [
    'name' => $name,
    'company' => $company,
    'email' => $email,
    'phone' => $phone,
    'message' => $message,
];

// Must match SITE_INQUIRY_SECRET in tactician .env
$siteInquirySecret = 'cf660d07d1b8eeec37e52f05abca70f879b02af774832c23';
$ingestUrl = 'https://tacticupster.com/platform/api/site-inquiry';

$ingested = false;
if (function_exists('curl_init')) {
    $ch = curl_init($ingestUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Site-Inquiry-Secret: '.$siteInquirySecret,
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code >= 200 && $code < 300) {
        $json = json_decode((string) $resp, true);
        $ingested = is_array($json) && ! empty($json['ok']);
    }
}

$to = 'admin@tacticupster.com';
$subject = 'TacticUpster — upit sa sajta';
$body = "Ime: {$name}\nFirma: {$company}\nEmail: {$email}\nTelefon: {$phone}\n\n{$message}\n";

$from = 'noreply@tacticupster.com';
$headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: TacticUpster <'.$from.'>',
    'Reply-To: '.$email,
    'X-Mailer: TacticUpster-contact',
];

$mailed = @mail($to, '=?UTF-8?B?'.base64_encode($subject).'?=', $body, implode("\r\n", $headers));

if (! $ingested && ! $mailed) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'delivery']);
    exit;
}

echo json_encode(['ok' => true, 'ingested' => $ingested, 'mailed' => (bool) $mailed]);

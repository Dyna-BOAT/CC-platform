<?php

namespace App\Services;

use Illuminate\Support\Facades\Mail;
use Google\Client as GoogleClient;
use Google\Service\Gmail;
use Google\Service\Gmail\Message;
use Illuminate\Support\Facades\Auth;

class MailService
{

    // public function sendUpit($user, $to, $subject, $body, $attachments = [])
    // {
    //     // 1️⃣ Konfiguriši Google Client sa kredencijalima iz baze
    //     $client = new GoogleClient();
    //     $client->setClientId($user->google_client_id);
    //     $client->setClientSecret($user->google_client_secret);
    //     $client->setAccessType('offline');
    //     $client->refreshToken($user->google_refresh_token);
    //     $client->setRedirectUri(config('services.google.redirect'));

    //     $gmail = new Gmail($client);

    //     // 2️⃣ Pripremi mejl
    //     $rawMessage = "From: {$user->email}\r\n";
    //     $rawMessage .= "To: {$to}\r\n";
    //     $rawMessage .= "Subject: {$subject}\r\n";
    //     $rawMessage .= "MIME-Version: 1.0\r\n";

    //     if (!empty($attachments)) {
    //         // ako ima attachment-a, kreiraj multipart mejl
    //         $boundary = uniqid(rand(), true);
    //         $rawMessage .= "Content-Type: multipart/mixed; boundary=\"$boundary\"\r\n\r\n";
    //         $rawMessage .= "--$boundary\r\n";
    //         $rawMessage .= "Content-Type: text/plain; charset=UTF-8\r\n\r\n";
    //         $rawMessage .= $body . "\r\n\r\n";

    //         foreach ($attachments as $filePath) {
    //             $fileData = file_get_contents($filePath);
    //             $fileName = basename($filePath);
    //             $rawMessage .= "--$boundary\r\n";
    //             $rawMessage .= "Content-Type: application/octet-stream; name=\"$fileName\"\r\n";
    //             $rawMessage .= "Content-Disposition: attachment; filename=\"$fileName\"\r\n";
    //             $rawMessage .= "Content-Transfer-Encoding: base64\r\n\r\n";
    //             $rawMessage .= chunk_split(base64_encode($fileData)) . "\r\n\r\n";
    //         }

    //         $rawMessage .= "--$boundary--";
    //     } else {
    //         // običan tekst mejl
    //         $rawMessage .= "Content-Type: text/plain; charset=UTF-8\r\n\r\n";
    //         $rawMessage .= $body;
    //     }

    //     // 3️⃣ Enkodu mejl u base64
    //     $message = new Message();
    //     $message->setRaw(strtr(base64_encode($rawMessage), ['+' => '-', '/' => '_']));

    //     // 4️⃣ Pošalji mejl (Gmail automatski dodaje signature korisnika)
    //     return $gmail->users_messages->send('me', $message);
    // }
    public function sendUpit($user, $to, $subject, $body, array $attachments = [], array $cc = [], bool $bodyIsHtml = false)
    {
        // dd($user, $to, $subject, $body, $attachments);
        //  dd($attachments);
        // Ako korisnik ima Google refresh token, koristi Gmail API
        if ($user->google_refresh_token) {
            try {
                $client = new GoogleClient();
                $client->setClientId(config('services.google.client_id'));
                $client->setClientSecret(config('services.google.client_secret'));
                $client->setAccessType('offline');
                $client->setRedirectUri(config('services.google.redirect'));
                $client->refreshToken($user->google_refresh_token);

                $gmail = new Gmail($client);
                
                // Note: email_signature not email_siganature
                $signature = $user->email_signature ?? '';

                // Pozdrav, licni potpis korisnika i firmin "company footer"
                // (logo, mesecni paragraf, donja slika) gradi server automatski u
                // createRawMessage() iz aktivnog sablona. CKEditor body sadrzi samo
                // poruku korisnika, bez signature-a.

                // 3️⃣ Kreiraj raw mejl
                $rawMessage = $this->createRawMessage(
                    $to,
                    $subject,
                    (string) $body,
                    $attachments,
                    $cc,
                    $bodyIsHtml,
                    $user
                );
                $message = new Message();
                $message->setRaw($rawMessage);
                
                // 4️⃣ Pošalji mejl
                $result = $gmail->users_messages->send('me', $message);
                
                \Log::info('Email sent successfully', [
                    'to' => $to,
                    'subject' => $subject,
                    'message_id' => $result->getId()
                ]);
                
                return $result;
            } catch (\Exception $e) {
                \Log::error('Failed to send email via Gmail API', [
                    'error' => $e->getMessage(),
                    'to' => $to,
                    'subject' => $subject
                ]);
                throw $e;
            }
        } else {
            \Log::warning('User does not have google_refresh_token', [
                'user_id' => $user->id,
                'user_email' => $user->email
            ]);
            throw new \Exception('Korisnik nema povezan Gmail nalog. Molimo povežite Gmail nalog u profilu.');
        }
    }

    private function normalizeNewlines(string $s): string
    {
        // Normalize any mix of \r\n / \r / \n to \n internally
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        // Trim trailing spaces per-line (keeps user formatting readable)
        $s = preg_replace("/[ \t]+\n/", "\n", $s) ?? $s;
        return $s;
    }

    private function appendSignature(string $body, string $signature): string
    {
        $body = $this->normalizeNewlines($body);
        $signature = trim($this->normalizeNewlines($signature));

        if ($signature === '') {
            return $body;
        }

        // Keep a clear separation and a standard signature delimiter
        return rtrim($body) . "\n\n--\n" . $signature;
    }

    private function textToHtml(string $text): string
    {
        $text = $this->normalizeNewlines($text);
        $escaped = e($text);

        // Linkify URLs (basic)
        $escaped = preg_replace_callback(
            '~(https?://[^\s<]+)~i',
            function ($m) {
                $url = $m[1];
                $safe = e($url);
                return '<a href="' . $safe . '" target="_blank" rel="noopener noreferrer">' . $safe . '</a>';
            },
            $escaped
        ) ?? $escaped;

        // Preserve newlines
        $body = nl2br($escaped, false);

        return $this->wrapHtml($body);
    }

    /**
     * Omotaj vec gotov HTML body u inline font stack pogodan za srpsku latinicu.
     */
    private function wrapHtml(string $html): string
    {
        $inner = '<div lang="sr" style="font-family:' . EmailSignatureRenderer::fontFamilyCss()
            . ';font-size:14px;line-height:1.5;color:#212529;">'
            . $html
            . '</div>';

        return '<!DOCTYPE html><html lang="sr"><head>'
            . '<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">'
            . '</head><body style="margin:0;padding:0;">'
            . $inner
            . '</body></html>';
    }

    /**
     * RFC 2047 enkodiranje za zaglavlja (From ime, Subject, imena priloga).
     */
    private function encodeMimeHeaderValue(string $value): string
    {
        $value = trim($value);
        if ($value === '' || preg_match('/^[\x00-\x7F]*$/', $value)) {
            return $value;
        }

        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    /**
     * Iz HTML body-ja izvuci citljivu plain-text varijantu (za multipart/alternative).
     */
    private function htmlToPlain(string $html): string
    {
        // Sacuvaj URL-ove iz <a href> linkova: "tekst (url)"
        $tmp = preg_replace_callback(
            '~<a[^>]+href=["\']([^"\']+)["\'][^>]*>(.*?)</a>~is',
            function ($m) {
                $href = trim($m[1]);
                $text = trim(strip_tags($m[2]));
                if ($text === '' || $text === $href) {
                    return $href;
                }
                return $text . ' (' . $href . ')';
            },
            $html
        ) ?? $html;
        // Prevedi <br> i </p> u nove redove pre stripovanja tagova
        $tmp = preg_replace('~<br\s*/?\s*>~i', "\n", $tmp) ?? $tmp;
        $tmp = preg_replace('~</p\s*>~i', "\n\n", $tmp) ?? $tmp;
        $tmp = preg_replace('~</div\s*>~i', "\n", $tmp) ?? $tmp;
        $plain = strip_tags($tmp);
        $plain = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return $this->normalizeNewlines($plain);
    }

    private function createRawMessage($to, $subject, $body, array $attachments = [], array $cc = [], bool $bodyIsHtml = false, $sender = null)
    {
        // dd($attachments);
        $user = $sender ?: Auth::user();
        $fromName = $user->name ?? 'Structura Concept';
        $boundaryMixed = uniqid('mix_', true);
        $boundaryAlt = uniqid('alt_', true);

        $encodedSubject = $this->encodeMimeHeaderValue($subject);
        $encodedFromName = $this->encodeMimeHeaderValue($fromName);

        // Prepare bodies
        if ($bodyIsHtml) {
            $bodyHtml = $this->wrapHtml((string) $body);
            $bodyText = $this->htmlToPlain((string) $body);
        } else {
            $bodyText = $this->normalizeNewlines((string) $body);
            $bodyHtml = $this->textToHtml($bodyText);
        }

        // Pozdrav + potpis (logo, nalog, firma, HR, naslov, tekst, learn more, donja slika)
        try {
            $renderer = new \App\Services\EmailSignatureRenderer();
            $greetingHtml = $renderer->renderGreetingHtml($user);
            $greetingPlain = $renderer->renderGreetingPlain($user);
            $signatureHtml = $renderer->renderHtml($user);
            $signaturePlain = $renderer->renderPlain($user);
            $appendHtml = $greetingHtml . $signatureHtml;
            if ($appendHtml !== '') {
                if (str_ends_with($bodyHtml, '</body></html>')) {
                    $bodyHtml = str_replace('</body></html>', $appendHtml . '</body></html>', $bodyHtml);
                } elseif (str_ends_with($bodyHtml, '</div>')) {
                    $bodyHtml = substr($bodyHtml, 0, -strlen('</div>')) . $appendHtml . '</div>';
                } else {
                    $bodyHtml .= $appendHtml;
                }
            }
            if ($greetingPlain !== '') {
                $bodyText .= "\n\n" . $greetingPlain;
            }
            if ($signaturePlain !== '') {
                $bodyText .= $signaturePlain;
            }
        } catch (\Throwable $e) {
            \Log::warning('MailService: signature block render failed', [
                'error' => $e->getMessage(),
            ]);
        }

        $bodyTextCrlf = str_replace("\n", "\r\n", $bodyText);

        $raw = "From: {$encodedFromName} <{$user->email}>\r\n";
        $raw .= "To: $to\r\n";
        if (!empty($cc)) {
            $raw .= "Cc: " . implode(', ', $cc) . "\r\n";
        }
        $raw .= "Subject: $encodedSubject\r\n";
        $raw .= "MIME-Version: 1.0\r\n";
        $raw .= "Content-Type: multipart/mixed; boundary=\"$boundaryMixed\"\r\n\r\n";

        // multipart/alternative part (plain + html)
        $raw .= "--$boundaryMixed\r\n";
        $raw .= "Content-Type: multipart/alternative; boundary=\"$boundaryAlt\"\r\n\r\n";

        // Plain text
        $raw .= "--$boundaryAlt\r\n";
        $raw .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $raw .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
        $raw .= quoted_printable_encode($bodyTextCrlf) . "\r\n\r\n";

        // HTML
        $raw .= "--$boundaryAlt\r\n";
        $raw .= "Content-Type: text/html; charset=UTF-8\r\n";
        $raw .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
        $raw .= quoted_printable_encode($bodyHtml) . "\r\n\r\n";

        $raw .= "--$boundaryAlt--\r\n\r\n";

        foreach ($attachments as $file) {
            $content = base64_encode(file_get_contents($file->getRealPath()));
            $name = $file->getClientOriginalName();
            $mime = $file->getMimeType();
            $encodedName = $this->encodeMimeHeaderValue($name);

            $raw .= "--$boundaryMixed\r\n";
            $raw .= "Content-Type: $mime; name=\"{$encodedName}\"\r\n";
            $raw .= "Content-Disposition: attachment; filename=\"{$encodedName}\"\r\n";
            $raw .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $raw .= chunk_split($content) . "\r\n";
        }

        $raw .= "--$boundaryMixed--";
        $msg = base64_encode($raw);
        $msg = str_replace(['+', '/'], ['-', '_'], $msg); // URL safe
        $msg = rtrim($msg, '=');
        return $msg;
    }
}

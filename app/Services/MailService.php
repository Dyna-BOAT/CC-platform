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
    public function sendUpit($user, $to, $subject, $body, array $attachments = [], array $cc = [])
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

                $bodyWithSignature = $body;
                if (!empty($signature)) {
                    $bodyWithSignature .= "\n\n--\n" . $signature;
                }

                // 3️⃣ Kreiraj raw mejl
                $rawMessage = $this->createRawMessage(
                    $to,
                    $subject,
                    $bodyWithSignature,
                    $attachments,
                    $cc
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

    private function createRawMessage($to, $subject, $body, array $attachments = [], array $cc = [])
    {
        // dd($attachments);
        $user = Auth::user();
        $fromName = $user->name ?? 'Structura Concept';
        $boundary = uniqid(rand(), true);

        // Encode subject for UTF-8 characters (RFC 2047)
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

        $raw = "From: $fromName <{$user->email}>\r\n";
        $raw .= "To: $to\r\n";
        if (!empty($cc)) {
            $raw .= "Cc: " . implode(', ', $cc) . "\r\n";
        }
        $raw .= "Subject: $encodedSubject\r\n";
        $raw .= "MIME-Version: 1.0\r\n";
        $raw .= "Content-Type: multipart/mixed; boundary=\"$boundary\"\r\n\r\n";

        $raw .= "--$boundary\r\n";
        $raw .= "Content-Type: text/html; charset=UTF-8\r\n";
        $raw .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
        $raw .= quoted_printable_encode($body) . "\r\n\r\n";
        foreach ($attachments as $file) {
            $content = base64_encode(file_get_contents($file->getRealPath()));
            $name = $file->getClientOriginalName();
            $mime = $file->getMimeType();

            $raw .= "--$boundary\r\n";
            $raw .= "Content-Type: $mime; name=\"$name\"\r\n";
            $raw .= "Content-Disposition: attachment; filename=\"$name\"\r\n";
            $raw .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $raw .= chunk_split($content) . "\r\n";
        }

        $raw .= "--$boundary--";
        $msg = base64_encode($raw);
        $msg = str_replace(['+', '/'], ['-', '_'], $msg); // URL safe
        $msg = rtrim($msg, '=');
        return $msg;
    }
}

<?php

namespace App\Services\Ponude;

use App\Models\ListaPonuda;
use App\Models\User;
use Carbon\Carbon;
use Google\Client as GoogleClient;
use Google\Service\Gmail;
use Google\Service\Gmail\MessagePart;

class GmailUpitReplyService
{
    /**
     * @return list<array{
     *     id:string,
     *     thread_id:?string,
     *     from:string,
     *     subject:string,
     *     date:string,
     *     body:string,
     *     attachments:list<array{name:string,mime:string,size:int}>,
     *     suggest_offer_update:bool,
     *     suggestion_reason:?string,
     *     gmail_url:string
     * }>
     */
    public function replies(User $user, ListaPonuda $upit): array
    {
        if (! filled($user->google_refresh_token)) {
            throw new \RuntimeException('Gmail nalog nije povezan.');
        }

        $subject = trim((string) $upit->email_subject);
        if ($subject === '') {
            throw new \RuntimeException('Upit nema sačuvan predmet emaila, pa odgovor nije moguće pronaći.');
        }

        $client = new GoogleClient();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setRedirectUri(config('services.google.redirect'));
        $client->setAccessType('offline');
        $client->refreshToken($user->google_refresh_token);

        $token = $client->getAccessToken();
        if (is_array($token) && ! empty($token['access_token'])) {
            $user->forceFill([
                'google_access_token' => $token['access_token'],
                'google_token_expires_at' => isset($token['expires_in'])
                    ? now()->addSeconds((int) $token['expires_in'])
                    : $user->google_token_expires_at,
            ])->save();
        }

        $gmail = new Gmail($client);
        $after = ($upit->email_sent_at ?? $upit->created_at ?? now())
            ->copy()
            ->subDay()
            ->format('Y/m/d');
        $querySubject = str_replace(['"', "\r", "\n"], ['', ' ', ' '], $subject);

        try {
            $result = $gmail->users_messages->listUsersMessages('me', [
                'q' => sprintf('in:inbox after:%s subject:"%s"', $after, $querySubject),
                'maxResults' => 30,
            ]);
        } catch (\Throwable $e) {
            throw $this->readableException($e);
        }

        $replies = [];
        foreach ($result->getMessages() ?? [] as $messageRef) {
            try {
                $message = $gmail->users_messages->get('me', $messageRef->getId(), [
                    'format' => 'full',
                ]);
            } catch (\Throwable $e) {
                continue;
            }

            $payload = $message->getPayload();
            $headers = $this->headers($payload);
            $body = $this->plainBody($payload);
            if ($body === '') {
                $body = trim((string) $message->getSnippet());
            }
            $attachments = $this->attachments($payload);
            $replySubject = $headers['subject'] ?? $subject;
            $looksLikeOffer = $this->looksLikeOffer($replySubject, $body);
            $suggestUpdate = $attachments !== [] || $looksLikeOffer;
            $suggestionReason = null;
            if ($attachments !== []) {
                $suggestionReason = count($attachments) === 1
                    ? 'Odgovor sadrži prilog.'
                    : 'Odgovor sadrži '.count($attachments).' priloga.';
            } elseif ($looksLikeOffer) {
                $suggestionReason = 'Tekst ili predmet odgovora ukazuje da je stigla ponuda.';
            }

            $internalDate = (int) $message->getInternalDate();
            $date = $internalDate > 0
                ? Carbon::createFromTimestampMs($internalDate)->setTimezone(config('app.timezone'))->format('d.m.Y H:i')
                : ($headers['date'] ?? '');

            $replies[] = [
                'id' => (string) $message->getId(),
                'thread_id' => $message->getThreadId() ?: null,
                'from' => $headers['from'] ?? 'Nepoznat pošiljalac',
                'subject' => $replySubject,
                'date' => $date,
                'body' => mb_substr($body, 0, 20000),
                'attachments' => $attachments,
                'suggest_offer_update' => $suggestUpdate,
                'suggestion_reason' => $suggestionReason,
                'gmail_url' => 'https://mail.google.com/mail/u/0/#inbox/'.($message->getThreadId() ?: $message->getId()),
            ];
        }

        return $replies;
    }

    /**
     * @return array<string, string>
     */
    private function headers(?MessagePart $payload): array
    {
        $out = [];
        foreach ($payload?->getHeaders() ?? [] as $header) {
            $name = mb_strtolower((string) $header->getName());
            if (in_array($name, ['from', 'subject', 'date'], true)) {
                $out[$name] = (string) $header->getValue();
            }
        }

        return $out;
    }

    /**
     * @return list<array{name:string,mime:string,size:int}>
     */
    private function attachments(?MessagePart $part): array
    {
        if (! $part) {
            return [];
        }

        $out = [];
        $filename = trim((string) $part->getFilename());
        $attachmentId = trim((string) ($part->getBody()?->getAttachmentId() ?? ''));
        $embeddedData = trim((string) ($part->getBody()?->getData() ?? ''));
        $isInline = false;
        foreach ($part->getHeaders() ?? [] as $header) {
            if (
                mb_strtolower((string) $header->getName()) === 'content-disposition'
                && str_starts_with(mb_strtolower(trim((string) $header->getValue())), 'inline')
            ) {
                $isInline = true;
                break;
            }
        }
        if ($filename !== '' && ! $isInline && ($attachmentId !== '' || $embeddedData !== '')) {
            $out[] = [
                'name' => $filename,
                'mime' => (string) ($part->getMimeType() ?: 'application/octet-stream'),
                'size' => (int) ($part->getBody()?->getSize() ?? 0),
            ];
        }

        foreach ($part->getParts() ?? [] as $child) {
            $out = array_merge($out, $this->attachments($child));
        }

        return $out;
    }

    private function looksLikeOffer(string $subject, string $body): bool
    {
        $normalizedSubject = trim((string) preg_replace('/^(re|fw|fwd)\s*:\s*/i', '', $subject));
        if (preg_match('/^ponuda\b/iu', $normalizedSubject) === 1) {
            return true;
        }

        return preg_match(
            '/\b(šaljem|dostavljam|u\s+prilogu\s+(je|se\s+nalazi))\b.{0,80}\bponud[au]\b/iu',
            mb_substr($body, 0, 3000)
        ) === 1;
    }

    private function plainBody(?MessagePart $part): string
    {
        if (! $part) {
            return '';
        }

        if ($part->getMimeType() === 'text/plain') {
            return trim($this->decodeBody((string) ($part->getBody()?->getData() ?? '')));
        }

        foreach ($part->getParts() ?? [] as $child) {
            $body = $this->plainBody($child);
            if ($body !== '') {
                return $body;
            }
        }

        if ($part->getMimeType() === 'text/html') {
            $html = $this->decodeBody((string) ($part->getBody()?->getData() ?? ''));
            $html = preg_replace('~<\s*br\s*/?\s*>~i', "\n", $html) ?? $html;
            $html = preg_replace('~</\s*(p|div|li)\s*>~i', "\n", $html) ?? $html;

            return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return '';
    }

    private function decodeBody(string $data): string
    {
        if ($data === '') {
            return '';
        }

        $normalized = strtr($data, '-_', '+/');
        $normalized .= str_repeat('=', (4 - strlen($normalized) % 4) % 4);
        $decoded = base64_decode($normalized, true);

        return $decoded === false ? '' : $decoded;
    }

    private function readableException(\Throwable $e): \RuntimeException
    {
        $message = mb_strtolower($e->getMessage());
        if (str_contains($message, 'insufficient') || str_contains($message, 'permission')) {
            return new \RuntimeException(
                'Gmail nalog nema dozvolu za čitanje odgovora. Ponovo povežite Gmail u profilu i odobrite pristup.'
            );
        }

        return new \RuntimeException('Gmail odgovori trenutno nisu dostupni: '.$e->getMessage(), 0, $e);
    }
}

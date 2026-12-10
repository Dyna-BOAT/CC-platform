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
     *     attachments:list<array{id:string,name:string,mime:string,size:int}>,
     *     suggest_offer_update:bool,
     *     suggestion_reason:?string,
     *     gmail_url:string
     * }>
     */
    public function replies(User $user, ListaPonuda $upit, bool $includeSent = false): array
    {
        $sentAt = $upit->email_sent_at ?? $upit->created_at ?? now();
        $senderEmails = $this->senderEmailsForUpit($upit);

        return $this->messagesForSubject($user, (string) $upit->email_subject, $sentAt, $includeSent, $senderEmails);
    }

    /**
     * @param  list<string>|null  $senderEmails  Ako je prosleđeno, zadržavaju se samo poruke tih pošiljalaca.
     */
    public function messagesForSubject(
        User $user,
        string $subject,
        \DateTimeInterface $sentAt,
        bool $includeSent = false,
        ?array $senderEmails = null
    ): array
    {
        if (! filled($user->google_refresh_token)) {
            throw new \RuntimeException('Gmail nalog nije povezan.');
        }

        $subject = trim($subject);
        if ($subject === '') {
            throw new \RuntimeException('Poruka nema sačuvan predmet emaila, pa odgovor nije moguće pronaći.');
        }

        $gmail = $this->gmail($user);
        $after = Carbon::parse($sentAt)->copy()->subDay()->format('Y/m/d');
        $querySubject = str_replace(['"', "\r", "\n"], ['', ' ', ' '], $subject);

        try {
            $excluded = $includeSent
                ? '-in:drafts -in:trash -in:spam'
                : '-in:sent -in:drafts -in:trash -in:spam';
            $result = $gmail->users_messages->listUsersMessages('me', [
                'q' => sprintf(
                    'after:%s subject:"%s" %s',
                    $after,
                    $querySubject,
                    $excluded
                ),
                'maxResults' => 100,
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

            $labelIds = $message->getLabelIds() ?? [];
            if ($this->hasExcludedLabel($labelIds, $includeSent)) {
                continue;
            }
            $isOutgoing = in_array('SENT', $labelIds, true);

            $payload = $message->getPayload();
            $headers = $this->headers($payload);
            if (AppSentMailCatalog::normalize($subject) !== AppSentMailCatalog::normalize((string) ($headers['subject'] ?? ''))) {
                continue;
            }
            if ($senderEmails !== null && $senderEmails !== [] && ! $this->headerContainsSender($headers['from'] ?? '', $senderEmails)) {
                continue;
            }
            $body = $this->plainBody($payload);
            if ($body === '') {
                $body = trim((string) $message->getSnippet());
            }
            $body = $this->stripQuotedHistory($body);
            $attachments = $this->attachments($payload);
            $replySubject = $headers['subject'] ?? $subject;
            $looksLikeOffer = $this->looksLikeOffer($replySubject, $body);
            $suggestUpdate = ! $isOutgoing && ($attachments !== [] || $looksLikeOffer);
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
                'timestamp' => $internalDate,
                'body' => mb_substr($body, 0, 20000),
                'attachments' => $attachments,
                'suggest_offer_update' => $suggestUpdate,
                'suggestion_reason' => $suggestionReason,
                'is_outgoing' => $isOutgoing,
                'gmail_url' => 'https://mail.google.com/mail/u/0/#inbox/'.($message->getThreadId() ?: $message->getId()),
            ];
        }

        return $this->organizeConversations($replies);
    }

    /**
     * Uz novi upit snapshot sadrži samo primaoce jedne firme. Kod starog
     * zbirnog zapisa filtriramo samo ako možemo pouzdano da nađemo red tog
     * partnera; u suprotnom ostavljamo staro ponašanje po predmetu.
     *
     * @return list<string>|null
     */
    private function senderEmailsForUpit(ListaPonuda $upit): ?array
    {
        $rows = is_array($upit->email_recipients) ? $upit->email_recipients : [];
        if ($rows === []) {
            return null;
        }

        $partnerId = (int) ($upit->poslovni_partner_id ?? 0);
        $matchingRows = array_values(array_filter(
            $rows,
            fn ($row) => is_array($row) && $partnerId > 0 && (int) ($row['id'] ?? 0) === $partnerId
        ));
        if (count($matchingRows) !== 1) {
            if (count($rows) !== 1 || ! is_array($rows[0])) {
                return null;
            }
            $matchingRows = [$rows[0]];
        }

        $emails = (array) ($matchingRows[0]['selected_emails'] ?? $matchingRows[0]['emails'] ?? []);
        $emails = array_values(array_unique(array_filter(array_map(
            static fn ($email) => mb_strtolower(trim((string) $email)),
            $emails
        ), static fn (string $email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)));

        return $emails !== [] ? $emails : null;
    }

    /**
     * Gmail From zaglavlje može biti samo email ili „Naziv <email>“.
     *
     * @param  list<string>  $senderEmails
     */
    private function headerContainsSender(string $from, array $senderEmails): bool
    {
        preg_match('/<([^>]+)>/', $from, $match);
        $email = mb_strtolower(trim((string) ($match[1] ?? $from)));

        return in_array($email, $senderEmails, true);
    }

    /**
     * Poslednji primljeni odgovor u niti, ili po predmetu ako nit nije sačuvana.
     *
     * @return array{from:string,date:string,body:string,gmail_url:string}|null
     */
    public function latestIncoming(User $user, ?string $threadId, ?string $subject, ?\DateTimeInterface $sentAt): ?array
    {
        if (! filled($user->google_refresh_token)) {
            return null;
        }

        $threadId = trim((string) $threadId);
        if ($threadId !== '') {
            return $this->latestInThread($user, $threadId);
        }

        $subject = trim((string) $subject);
        if ($subject === '' || ! $sentAt) {
            return null;
        }

        $messages = $this->messagesForSubject($user, $subject, $sentAt, false);

        return $messages === [] ? null : $messages[array_key_last($messages)];
    }

    /**
     * @return array{from:string,date:string,body:string,gmail_url:string}|null
     */
    private function latestInThread(User $user, string $threadId): ?array
    {
        $gmail = $this->gmail($user);
        $thread = $gmail->users_threads->get('me', $threadId, ['format' => 'full']);
        $latest = null;
        $latestAt = 0;

        foreach ($thread->getMessages() ?? [] as $message) {
            $labels = $message->getLabelIds() ?? [];
            if ($this->hasExcludedLabel($labels)) {
                continue;
            }

            $at = (int) $message->getInternalDate();
            if ($latest && $at < $latestAt) {
                continue;
            }

            $payload = $message->getPayload();
            $headers = $this->headers($payload);
            $body = $this->plainBody($payload);
            if ($body === '') {
                $body = trim((string) $message->getSnippet());
            }

            $latestAt = $at;
            $latest = [
                'from' => $headers['from'] ?? 'Nepoznat pošiljalac',
                'date' => $at > 0
                    ? Carbon::createFromTimestampMs($at)->setTimezone(config('app.timezone'))->format('d.m.Y H:i')
                    : ($headers['date'] ?? ''),
                'body' => mb_substr($this->stripQuotedHistory($body), 0, 500),
                'gmail_url' => 'https://mail.google.com/mail/u/0/#inbox/'.$threadId,
            ];
        }

        return $latest;
    }

    /**
     * Odgovori iz inboxa za poslednji dan, samo na predmetima poslatih upita i komunikacije.
     *
     * @param  list<string>  $subjects
     * @return list<array{id:string,thread_id:?string,from:string,subject:string,original_subject:string,date:string,gmail_url:string}>
     */
    public function recentInboxReplies(User $user, array $subjects, int $max = 25): array
    {
        if (! filled($user->google_refresh_token)) {
            return [];
        }

        $subjects = array_values(array_unique(array_filter(array_map(
            fn ($subject) => trim((string) $subject),
            $subjects
        ), fn (string $subject) => AppSentMailCatalog::canMatch($subject))));
        if ($subjects === []) {
            return [];
        }

        $gmail = $this->gmail($user);
        $replies = [];
        $seen = [];
        foreach ($this->subjectQueryBatches($subjects) as $query) {
            if (count($replies) >= $max) {
                break;
            }
            try {
                $result = $gmail->users_messages->listUsersMessages('me', [
                    'q' => $query,
                    'maxResults' => min(50, max(1, $max)),
                ]);
            } catch (\Throwable $e) {
                throw $this->readableException($e);
            }

            foreach ($result->getMessages() ?? [] as $messageRef) {
                if (count($replies) >= $max) {
                    break;
                }
                $id = (string) $messageRef->getId();
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                try {
                    $message = $gmail->users_messages->get('me', $id, [
                        'format' => 'metadata',
                        'metadataHeaders' => ['From', 'Subject', 'Date', 'In-Reply-To', 'References'],
                    ]);
                } catch (\Throwable $e) {
                    continue;
                }

                $labelIds = $message->getLabelIds() ?? [];
                if (in_array('SENT', $labelIds, true) || $this->hasExcludedLabel($labelIds)) {
                    continue;
                }

                $headers = $this->headers($message->getPayload());
                $subject = trim((string) ($headers['subject'] ?? ''));
                if (! AppSentMailCatalog::canMatch($subject)) {
                    continue;
                }
                $inReplyTo = trim((string) ($headers['in-reply-to'] ?? ''));
                $references = trim((string) ($headers['references'] ?? ''));
                if ($inReplyTo === '' && $references === '' && ! $this->subjectLooksLikeReply($subject)) {
                    continue;
                }

                $internalDate = (int) $message->getInternalDate();
                $date = $internalDate > 0
                    ? Carbon::createFromTimestampMs($internalDate)->setTimezone(config('app.timezone'))->format('d.m.Y H:i')
                    : ($headers['date'] ?? '');

                $replies[] = [
                    'id' => $id,
                    'thread_id' => $message->getThreadId() ?: null,
                    'from' => $headers['from'] ?? 'Nepoznat pošiljalac',
                    'subject' => $subject,
                    'original_subject' => $this->originalSubject($subject),
                    'date' => $date,
                    'gmail_url' => 'https://mail.google.com/mail/u/0/#inbox/'.($message->getThreadId() ?: $id),
                ];
            }
        }

        return $replies;
    }

    /**
     * @param  list<string>  $subjects
     * @return list<string>
     */
    private function subjectQueryBatches(array $subjects): array
    {
        $batches = [];
        $current = [];
        $length = 0;
        foreach ($subjects as $subject) {
            $quoted = '"'.str_replace(['"', "\r", "\n"], ['', ' ', ' '], $subject).'"';
            $piece = 'subject:'.$quoted;
            $add = strlen($piece) + 4;
            if ($current !== [] && $length + $add > 1400) {
                $batches[] = 'in:inbox -in:sent -in:drafts -in:trash -in:spam newer_than:1d ('.implode(' OR ', $current).')';
                $current = [];
                $length = 0;
            }
            $current[] = $piece;
            $length += $add;
        }
        if ($current !== []) {
            $batches[] = 'in:inbox -in:sent -in:drafts -in:trash -in:spam newer_than:1d ('.implode(' OR ', $current).')';
        }

        return $batches;
    }

    private function subjectLooksLikeReply(string $subject): bool
    {
        return (bool) preg_match('/^(re|odg|odgovor|aw|sv)\s*:/iu', trim($subject));
    }

    private function originalSubject(string $subject): string
    {
        $subject = trim($subject);
        while (preg_match('/^(re|odg|odgovor|aw|sv|fw|fwd)\s*:\s*/iu', $subject)) {
            $subject = trim((string) preg_replace('/^(re|odg|odgovor|aw|sv|fw|fwd)\s*:\s*/iu', '', $subject, 1));
        }

        return $subject !== '' ? $subject : '(bez predmeta)';
    }

    /**
     * @return array{name:string,mime:string,size:int,data:string}
     */
    public function attachment(
        User $user,
        ListaPonuda $upit,
        string $messageId,
        string $attachmentKey,
        ?string $fallbackName = null,
        ?string $fallbackMime = null
    ): array {
        return $this->attachmentForSubject(
            $user,
            (string) $upit->email_subject,
            $messageId,
            $attachmentKey,
            $fallbackName,
            $fallbackMime
        );
    }

    /**
     * @return array{name:string,mime:string,size:int,data:string}
     */
    public function attachmentForSubject(
        User $user,
        string $expectedSubject,
        string $messageId,
        string $attachmentKey,
        ?string $fallbackName = null,
        ?string $fallbackMime = null
    ): array
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $messageId)) {
            throw new \InvalidArgumentException('Neispravan Gmail ID poruke.');
        }

        try {
            $gmail = $this->gmail($user);
            $message = $gmail->users_messages->get('me', $messageId, ['format' => 'full']);
            if ($this->hasExcludedLabel($message->getLabelIds())) {
                throw new \RuntimeException('Izabrana poruka nije primljeni Gmail odgovor.');
            }

            $headers = $this->headers($message->getPayload());
            if (! $this->sameSubject((string) ($headers['subject'] ?? ''), $expectedSubject)) {
                throw new \RuntimeException('Izabrani prilog ne pripada odgovoru na ovu poruku.');
            }

            $attachmentKey = rawurldecode(trim($attachmentKey));
            $part = $this->findAttachmentPart($message->getPayload(), $attachmentKey);
            $directAttachmentId = str_starts_with($attachmentKey, 'a:')
                ? substr($attachmentKey, 2)
                : '';
            if (! $part && $directAttachmentId === '') {
                throw new \RuntimeException('Gmail prilog nije pronađen.');
            }

            $data = '';
            $attachmentId = $part
                ? trim((string) ($part->getBody()?->getAttachmentId() ?? ''))
                : $directAttachmentId;
            if ($attachmentId !== '') {
                $resource = $gmail->users_messages_attachments->get('me', $messageId, $attachmentId);
                $data = $this->decodeBody((string) $resource->getData());
            } else {
                $data = $this->decodeBody((string) ($part->getBody()?->getData() ?? ''));
            }
            if ($data === '') {
                throw new \RuntimeException('Gmail prilog je prazan ili nije moguće pročitati ga.');
            }

            return [
                'name' => trim((string) ($part?->getFilename() ?: $fallbackName)) ?: 'prilog',
                'mime' => (string) ($part?->getMimeType() ?: $fallbackMime ?: 'application/octet-stream'),
                'size' => strlen($data),
                'data' => $data,
            ];
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw $this->readableException($e);
        }
    }

    /**
     * @return array<string, string>
     */
    private function headers(?MessagePart $payload): array
    {
        $out = [];
        foreach ($payload?->getHeaders() ?? [] as $header) {
            $name = mb_strtolower((string) $header->getName());
            if (in_array($name, ['from', 'subject', 'date', 'in-reply-to', 'references'], true)) {
                $out[$name] = (string) $header->getValue();
            }
        }

        return $out;
    }

    /**
     * @return list<array{id:string,name:string,mime:string,size:int}>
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
                'id' => $attachmentId !== ''
                    ? 'a:'.$attachmentId
                    : 'p:'.trim((string) $part->getPartId()),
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

    private function findAttachmentPart(?MessagePart $part, string $key): ?MessagePart
    {
        if (! $part) {
            return null;
        }

        $attachmentId = trim((string) ($part->getBody()?->getAttachmentId() ?? ''));
        $partId = trim((string) $part->getPartId());
        if (
            ($attachmentId !== '' && hash_equals('a:'.$attachmentId, $key))
            || ($partId !== '' && hash_equals('p:'.$partId, $key))
        ) {
            return $part;
        }

        foreach ($part->getParts() ?? [] as $child) {
            $found = $this->findAttachmentPart($child, $key);
            if ($found) {
                return $found;
            }
        }

        return null;
    }

    private function sameSubject(string $replySubject, string $originalSubject): bool
    {
        $normalize = static function (string $value): string {
            do {
                $previous = $value;
                $value = trim((string) preg_replace('/^(re|fw|fwd)\s*:\s*/i', '', $value));
            } while ($value !== $previous);

            return mb_strtolower(preg_replace('/\s+/u', ' ', $value) ?? $value);
        };

        return $normalize($replySubject) === $normalize($originalSubject);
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

    private function hasExcludedLabel(?array $labelIds, bool $includeSent = false): bool
    {
        $excluded = $includeSent
            ? ['DRAFT', 'TRASH', 'SPAM']
            : ['SENT', 'DRAFT', 'TRASH', 'SPAM'];

        return array_intersect($excluded, $labelIds ?? []) !== [];
    }

    /**
     * U odgovoru zadržava samo novi tekst, bez ponovljene istorije Gmail/Outlook prepiske.
     */
    private function stripQuotedHistory(string $body): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", trim($body));
        if ($body === '') {
            return '';
        }

        $lines = explode("\n", $body);
        $cutAt = count($lines);
        foreach ($lines as $index => $line) {
            $trimmed = trim($line);
            if (
                str_starts_with($trimmed, '>')
                || preg_match('/^On\s.+\bwrote:\s*$/iu', $trimmed) === 1
                || preg_match('/^Dana\s.+\bnapisao(?:la)?(?:\s+je)?:?\s*$/iu', $trimmed) === 1
                || preg_match('/^-{2,}\s*(Original Message|Forwarded message|Prosleđena poruka|Proslijeđena poruka)\s*-{2,}$/iu', $trimmed) === 1
                || preg_match('/^(From|Od):\s+.+/iu', $trimmed) === 1
                    && isset($lines[$index + 1])
                    && preg_match('/^(Sent|Date|Poslato|Datum):/iu', trim($lines[$index + 1])) === 1
            ) {
                $cutAt = $index;
                break;
            }
        }

        $newText = trim(implode("\n", array_slice($lines, 0, $cutAt)));

        return $newText !== '' ? $newText : $body;
    }

    /**
     * @param  list<array<string, mixed>>  $replies
     * @return list<array<string, mixed>>
     */
    private function organizeConversations(array $replies): array
    {
        $threads = [];
        foreach ($replies as $reply) {
            $key = (string) ($reply['thread_id'] ?: $reply['id']);
            $threads[$key][] = $reply;
        }

        foreach ($threads as &$threadReplies) {
            usort($threadReplies, fn (array $a, array $b) => ($a['timestamp'] ?? 0) <=> ($b['timestamp'] ?? 0));
        }
        unset($threadReplies);

        uasort($threads, function (array $a, array $b): int {
            return ($a[0]['timestamp'] ?? 0) <=> ($b[0]['timestamp'] ?? 0);
        });

        $organized = [];
        $conversationNumber = 0;
        foreach ($threads as $threadReplies) {
            $conversationNumber++;
            $replyCount = count($threadReplies);
            foreach ($threadReplies as $index => $reply) {
                $reply['conversation_number'] = $conversationNumber;
                $reply['reply_number'] = $index + 1;
                $reply['reply_count'] = $replyCount;
                $organized[] = $reply;
            }
        }

        return $organized;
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

    private function gmail(User $user): Gmail
    {
        if (! filled($user->google_refresh_token)) {
            throw new \RuntimeException('Gmail nalog nije povezan.');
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

        return new Gmail($client);
    }
}

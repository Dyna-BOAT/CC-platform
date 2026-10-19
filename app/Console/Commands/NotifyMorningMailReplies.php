<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\MorningMailReplyNotification;
use App\Services\Ponude\AppSentMailCatalog;
use App\Services\Ponude\GmailUpitReplyService;
use App\Support\NotificationSubscriptions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class NotifyMorningMailReplies extends Command
{
    protected $signature = 'notify:morning-mail-replies';

    protected $description = 'Jutarnje obaveštenje ako je stigao odgovor na upit ili mejl iz komunikacije poslat iz aplikacije';

    public function handle(GmailUpitReplyService $replies, AppSentMailCatalog $sentMail): int
    {
        $users = User::query()
            ->whereNotNull('google_refresh_token')
            ->where('google_refresh_token', '!=', '')
            ->get();

        $users = NotificationSubscriptions::filterUsers($users, MorningMailReplyNotification::class);
        $sent = 0;

        foreach ($users as $user) {
            try {
                $found = $replies->recentInboxReplies($user, $sentMail->subjects());
            } catch (\Throwable $e) {
                Log::warning('Morning mail replies skipped user', [
                    'user_id' => $user->id,
                    'message' => $e->getMessage(),
                ]);
                continue;
            }

            if ($found === []) {
                continue;
            }

            $already = $user->notifications()
                ->where('created_at', '>=', now()->subDays(3))
                ->get()
                ->map(function ($notification) {
                    $data = $notification->data;
                    if (is_string($data)) {
                        $data = json_decode($data, true);
                    }

                    return is_array($data) ? ($data['gmail_message_id'] ?? null) : null;
                })
                ->filter()
                ->flip();

            foreach ($found as $reply) {
                if (isset($already[$reply['id']])) {
                    continue;
                }
                $hit = $sentMail->match((string) ($reply['original_subject'] ?? ''));
                if ($hit === null) {
                    continue;
                }
                $user->notify(new MorningMailReplyNotification(
                    gmailMessageId: $reply['id'],
                    from: $reply['from'],
                    subject: $reply['subject'],
                    originalSubject: $reply['original_subject'],
                    date: $reply['date'],
                    gmailUrl: $reply['gmail_url'],
                    kind: $hit['kind'],
                    about: $hit['about'],
                ));
                $already[$reply['id']] = true;
                $sent++;
            }
        }

        $this->info('Poslato obaveštenja: '.$sent);
        Log::info('Morning mail replies done', ['sent' => $sent, 'users' => $users->count()]);

        return self::SUCCESS;
    }
}

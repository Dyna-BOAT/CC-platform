<?php

namespace App\Http\Controllers\Notification;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function index()
    {
        $notifications = Auth::user()->notifications()->paginate(10);
        return view('notification.panel', compact('notifications'));
    }

    /**
     * Obaveštenja koja su stigla i drugim korisnicima.
     * Isto slanje (isti sadržaj u istom minutu) prikazuje se jednom, uključujući slučaj kad je admin takođe primalac.
     */
    public function others(Request $request)
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'superadmin']), 403);

        $userId = (int) $request->user()->id;
        $perPage = 15;
        $page = max(1, (int) $request->query('page', 1));

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET SESSION group_concat_max_len = 100000');
        }

        $total = DB::query()->fromSub($this->othersGrouped($userId), 'admin_notifications')->count();
        $rows = $this->othersGrouped($userId)
            ->orderByDesc('sent_at')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        $recipientIds = $rows
            ->flatMap(fn ($row) => $this->recipientIds($row->recipient_ids))
            ->unique()
            ->values();
        $names = User::query()
            ->whereIn('id', $recipientIds)
            ->pluck('name', 'id');

        $items = $rows->map(function ($row) use ($names) {
            $data = json_decode((string) $row->data, true);
            if (! is_array($data)) {
                $data = [];
            }
            $ids = $this->recipientIds($row->recipient_ids);
            $recipients = array_map(function (int $id) use ($names) {
                $name = trim((string) ($names[$id] ?? ''));

                return $name !== '' ? $name : ('Korisnik #'.$id);
            }, $ids);

            return (object) [
                'title' => $data['title'] ?? (! empty($data['list']) ? 'Podsetnik '.$data['list'] : 'Obaveštenje'),
                'message' => $data['message'] ?? ($data['opis'] ?? ''),
                'url' => $data['url'] ?? ($data['href'] ?? null),
                'level' => $data['level']
                    ?? (($data['type'] ?? '') === 'dinamika_realizacija_kasnjenje' ? 'danger' : ((($data['type'] ?? '') === 'dinamika_pomerene_stavke') ? 'info' : null)),
                'izmene' => is_array($data['izmene'] ?? null) ? $data['izmene'] : [],
                'recipients' => $recipients,
                'recipient_count' => (int) $row->recipient_count,
                'unread_count' => (int) $row->unread_count,
                'sent_at' => Carbon::parse($row->sent_at),
            ];
        });

        $notifications = new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('notification.others', compact('notifications'));
    }

    public function show($id)
    {
        $notification = Auth::user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        // Ako postoji project_id u data, možemo da preusmerimo na projekat:
        if (isset($notification->data['project_id'])) {
            return redirect()->route('projects.show', $notification->data['project_id']);
        }

        return redirect()->back();
    }

    public function markAllRead()
    {
        Auth::user()->unreadNotifications->markAsRead();
        return redirect()->back()->with('success', 'Sve notifikacije su označene kao pročitane.');
    }
    public function markAsRead($id)
    {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        if(request()->ajax()){
            return response()->json(['success' => true]);
        }

        return back();
    }
    public function markAsUnread($id)
    {
        $notification = Auth::user()->notifications()->findOrFail($id);

        if ($notification->read_at) {
            $notification->update(['read_at' => null]);
        }

        return back();
        // return redirect()->back()->with('success', 'Obaveštenje je označeno kao nepročitano.');
    }

    private function othersGrouped(int $userId)
    {
        $bucket = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m-%d %H:%M', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m-%d %H:%i')";

        return DB::table('notifications')
            ->selectRaw(
                "MIN(id) as sample_id, type, data, {$bucket} as sent_minute, MIN(created_at) as sent_at, "
                .'GROUP_CONCAT(DISTINCT notifiable_id) as recipient_ids, '
                .'COUNT(*) as recipient_count, '
                .'SUM(CASE WHEN read_at IS NULL THEN 1 ELSE 0 END) as unread_count'
            )
            ->where('notifiable_type', User::class)
            ->groupByRaw("type, data, {$bucket}")
            ->havingRaw('SUM(CASE WHEN notifiable_id <> ? THEN 1 ELSE 0 END) > 0', [$userId]);
    }

    /**
     * @return list<int>
     */
    private function recipientIds(mixed $csv): array
    {
        $ids = [];
        foreach (explode(',', (string) $csv) as $part) {
            $id = (int) trim($part);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }
}

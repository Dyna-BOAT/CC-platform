<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationSubscription;
use App\Models\User;
use Illuminate\Http\Request;

class NotificationSubscriptionController extends Controller
{
    public function index(Request $request)
    {
        $users = User::query()
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $notificationTypes = collect(glob(app_path('Notifications') . '/*.php'))
            ->map(fn ($path) => basename($path, '.php'))
            ->map(fn ($class) => 'App\\Notifications\\' . $class)
            ->sort()
            ->values();

        $selectedType = (string) $request->get('type', ($notificationTypes[0] ?? ''));

        $subscriptions = NotificationSubscription::query()
            ->where('notification_type', $selectedType)
            ->pluck('enabled', 'user_id');

        return view('admin.notifications.subscriptions', compact(
            'users',
            'notificationTypes',
            'selectedType',
            'subscriptions'
        ));
    }

    public function update(Request $request)
    {
        $request->validate([
            'notification_type' => 'required|string',
            'users' => 'array',
            'users.*' => 'integer|exists:users,id',
        ]);

        $type = (string) $request->input('notification_type');
        $enabledUserIds = collect($request->input('users', []))
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();

        // Replace all subscriptions for this type.
        NotificationSubscription::query()
            ->where('notification_type', $type)
            ->delete();

        $rows = array_map(fn ($userId) => [
            'user_id' => $userId,
            'notification_type' => $type,
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $enabledUserIds);

        if (!empty($rows)) {
            NotificationSubscription::query()->insert($rows);
        }

        return redirect()
            ->route('admin.notifications.subscriptions', ['type' => $type])
            ->with('success', 'Pretplate su sačuvane.');
    }
}


<?php

namespace App\Http\Controllers\Notification;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index()
    {
        $notifications = Auth::user()->notifications()->paginate(10);
        return view('notification.panel', compact('notifications'));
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
}

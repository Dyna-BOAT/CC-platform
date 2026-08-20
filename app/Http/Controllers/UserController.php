<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function search(Request $request)
    {
        $term = trim((string) $request->get('q', ''));
        if ($term === '') {
            return response()->json([]);
        }

        $like = '%'.$term.'%';
        $emailPrefix = $term.'%';

        $users = User::query()
            ->where(function ($q) use ($like) {
                $q->where('email', 'like', $like)
                    ->orWhere('name', 'like', $like);
            })
            ->orderByRaw('CASE WHEN email LIKE ? THEN 0 ELSE 1 END', [$emailPrefix])
            ->orderBy('email')
            ->limit(15)
            ->get(['id', 'name', 'email']);

        return response()->json($users);
    }
}

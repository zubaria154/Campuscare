<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

class NotificationController
{
    public function index(Request $request)
    {
        $request->validate(['page' => 'sometimes|integer|min:1|max:1000000']);
        $user = $request->user();
        $items = $user->notifications()->orderByDesc('id')->simplePaginate(20);

        return response()->json([
            'data' => $items->getCollection()->map(fn ($item) => $item->only([
                'id', 'type', 'data', 'created_at', 'read_at',
            ])),
            'unread_count' => $user->unreadNotifications()->count(),
            'has_more' => $items->hasMorePages(),
        ]);
    }

    public function read(Request $request, string $id)
    {
        $request->user()->notifications()->findOrFail($id)->markAsRead();

        return response()->noContent();
    }

    public function authorizeChannel(Request $request)
    {
        $request->validate([
            'socket_id' => ['required', 'string', 'max:64', 'regex:/\A[0-9]+\.[0-9]+\z/'],
            'channel_name' => 'required|string|max:100',
        ]);
        abort_unless($request->input('channel_name') === 'private-users.'.$request->user()->id, 403);
        abort_unless(config('broadcasting.default') === 'pusher', 503);

        Broadcast::channel("users.{id}", fn ($user, $id) => (string) $user->id === (string) $id,
            ["guards" => ["sanctum"]]);
        return Broadcast::auth($request);
    }
}

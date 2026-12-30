<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Services\ReportUpdates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redis;

class InboxController
{
    public function ticket(Request $request)
    {
        $key = bin2hex(random_bytes(32));
        Redis::connection()->client()->executeRaw(['SET', 'campus:ticket:'.$key, (string) $request->user()->id, 'EX', '30']);
        return response()->json(['ticket' => $key, 'user_id' => $request->user()->id])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request)
    {
        $request->validate(['page' => 'sometimes|integer|min:1|max:1000000']);
        $user = $request->user();
        $page = $user->notifications()->orderByDesc('id')->paginate(15, ['id', 'data', 'read_at', 'created_at']);
        $issues = Issue::whereIn('id', $page->getCollection()->pluck('data.issue_id'))->get()->keyBy('id');
        $page->through(function ($item) use ($user, $issues) {
            $issue = $issues->get($item->data['issue_id']);
            $visible = $issue && $user->can('view', $issue);
            return [
                'id' => $item->id, 'read_at' => $item->read_at, 'created_at' => $item->created_at,
                'issue_id' => $visible ? $issue->id : null,
                'event' => $visible ? $item->data['event'] : 'unavailable',
                'title' => $visible ? $issue->title : 'Report unavailable',
            ];
        });
        return ['unread' => $user->unreadNotifications()->count(), 'items' => $page];
    }

    public function read(Request $request, string $id)
    {
        $user = $request->user();
        if ($id === 'all') {
            $user->unreadNotifications()->update(['read_at' => now()]);
        } else {
            $user->notifications()->findOrFail($id)->markAsRead();
        }
        ReportUpdates::signal([$user->id]);
        return response()->noContent();
    }

    public function follow(Request $request, Issue $issue)
    {
        Gate::authorize('view', $issue);
        $request->validate(['following' => 'required|boolean']);
        $user = $request->user()->id;
        if ($request->boolean('following')) {
            $issue->followers()->syncWithoutDetaching([$user]);
        } else {
            $issue->followers()->detach($user);
        }
        return ['following' => $request->boolean('following')];
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cloche de l'en-tête (maquette : renderNotifPop) : notifications du compte connecté.
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $base = UserNotification::query()->withoutGlobalScopes()->where('user_id', $user->id);

        return response()->json([
            'data' => (clone $base)->orderByDesc('created_at')->orderByDesc('id')->limit(30)->get()->map(fn (UserNotification $n) => [
                'id' => $n->id,
                'kind' => $n->kind,
                'icon' => $n->icon,
                'text' => $n->text,
                'link' => $n->link,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
            ]),
            'unread' => (clone $base)->whereNull('read_at')->count(),
        ]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        UserNotification::query()->withoutGlobalScopes()->where('user_id', $request->user()->id)->whereKey($id)->firstOrFail()
            ->forceFill(['read_at' => now()])->save();

        return response()->json(['message' => 'Notification lue.']);
    }

    public function readAll(Request $request): JsonResponse
    {
        $count = UserNotification::query()->withoutGlobalScopes()->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['message' => $count.' notification(s) marquée(s) comme lue(s).']);
    }
}

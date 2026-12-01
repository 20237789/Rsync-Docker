<?php

namespace App\Http\Controllers;

use App\Support\Notices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The bell in the top bar: the person's own notices only (Laravel's notifications table).
 * The list is loaded when the bell is opened (pages only count the unread ones), 10 at a time.
 */
class NoticeController extends Controller
{
    /** GET /notices?skip=N — newest first; JSON. */
    public function index(Request $request): JsonResponse
    {
        $skip = $request->query('skip');
        $skip = is_scalar($skip) && ctype_digit((string) $skip) ? min((int) $skip, 1000) : 0;
        $user = $request->user();

        $rows = $user->notifications()->latest()->orderByDesc('id')->skip($skip)->limit(Notices::PAGE + 1)->get();

        return response()->json([
            'status' => 'success',
            'unread' => $user->unreadNotifications()->count(),
            'items' => $rows->take(Notices::PAGE)->map(fn ($n) => Notices::present($n))->values(),
            'more' => $rows->count() > Notices::PAGE,
        ]);
    }

    /** GET /notices/{id} — mark that notice read and go to what it is about. */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notice = $request->user()->notifications()->whereKey($id)->first() ?? abort(404);
        $notice->markAsRead();

        // Contract notices (ContractNotice) store no url, only the tenancy_id: they lead to that contract.
        $data = (array) $notice->data;
        $fallback = empty($data['url']) && isset($data['tenancy_id']) && is_numeric($data['tenancy_id']) && (int) $data['tenancy_id'] > 0
            ? route('contracts.show', (int) $data['tenancy_id'])
            : route($request->user()->homeRoute());

        return redirect()->to(Notices::safeUrl($data['url'] ?? null, $fallback));
    }

    /** POST /notices/read — "Mark all as read". */
    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson()
            ? response()->json(['status' => 'success', 'unread' => 0])
            : back()->with('msg', 'All notices were marked as read.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Enums\AuthorizationPermission;
use App\Http\Requests\TrustRequest;
use App\Policies\TrustPolicy;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MarketplaceNotificationController
{
    public function index(TrustRequest $request)
    {
        return $this->owned($request)->join('marketplace_notification_events as events', 'events.id', '=', 'marketplace_notifications.event_id')
            ->select(['marketplace_notifications.id', 'marketplace_notifications.created_at', 'read_at', 'events.type', 'events.transition'])
            ->orderByDesc('marketplace_notifications.id')->simplePaginate((int) $request->validated('per_page', 20),
                page: (int) $request->validated('page', 1))->withQueryString();
    }

    public function unread(Request $request): array
    {
        return ['data' => ['unread_count' => $this->owned($request)->whereNull('read_at')->count()]];
    }

    public function read(Request $request, int $notification)
    {
        $query = $this->owned($request)->where('id', $notification);
        abort_unless($query->exists(), 404);
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function readAll(Request $request)
    {
        $this->owned($request)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function audit(TrustRequest $request, TrustPolicy $policy)
    {
        abort_unless($policy->platform($request->user(), AuthorizationPermission::ViewTrustAudit), 403);

        return DB::table('trust_audit_entries')->latest('id')->simplePaginate((int) $request->validated('per_page', 20),
            page: (int) $request->validated('page', 1))->withQueryString();
    }

    private function owned(Request $request): Builder
    {
        return DB::table('marketplace_notifications')->where('marketplace_notifications.user_id', $request->user()->id);
    }
}

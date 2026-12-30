<?php

namespace App\Http\Controllers;

use App\Enums\AuthorizationPermission;
use App\Http\Requests\TrustRequest;
use App\Models\ContactRequest;
use App\Models\Listing;
use App\Models\User;
use App\Policies\ContactRequestPolicy;
use App\Policies\TrustPolicy;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MarketplaceNotificationController
{
    public function index(TrustRequest $request)
    {
        $page = $this->owned($request)->join('marketplace_notification_events as events', 'events.id', '=', 'marketplace_notifications.event_id')
            ->leftJoin('contact_requests as personal_contact', function ($join): void {
                $join->on('personal_contact.id', '=', 'events.subject_id')
                    ->on('personal_contact.recipient_user_id', '=', 'marketplace_notifications.user_id')
                    ->whereNull('personal_contact.organization_id')
                    ->where('events.type', '=', 'contact')->where('events.transition', '=', 'created');
            })
            ->leftJoin('contact_requests as contacts', function ($join): void {
                $join->on('contacts.id', '=', 'events.subject_id')->where('events.type', '=', 'contact');
            })
            ->select(['marketplace_notifications.id', 'marketplace_notifications.created_at', 'read_at', 'events.type', 'events.transition',
                'events.subject_id as contact_request_id', 'contacts.listing_id', 'personal_contact.id as personal_contact_request_id'])
            ->orderByDesc('marketplace_notifications.id')->simplePaginate((int) $request->validated('per_page', 20),
                page: (int) $request->validated('page', 1))->withQueryString();

        return $this->decorate($page, $request->user());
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

    private function decorate(object $page, User $user): object
    {
        $items = collect($page->items());
        $ids = $items->where('type', 'contact')->pluck('contact_request_id')->filter()->map(fn ($id) => (int) $id)->values();
        if ($ids->isEmpty()) {
            return $page->through(fn ($item) => $this->notificationPayload($item));
        }

        $seekerIds = ContactRequest::query()->whereIn('id', $ids)->where('seeker_id', $user->id)->pluck('id');
        $advertiserIds = app(ContactRequestPolicy::class)->advertiserRequests($user)->whereIn('id', $ids)->pluck('id');
        $listingTitles = Listing::publiclyVisible()->whereIn('id', $items->pluck('listing_id')->filter())
            ->pluck('title', 'id');

        return $page->through(function ($item) use ($seekerIds, $advertiserIds, $listingTitles) {
            if ($item->type !== 'contact') {
                return $this->notificationPayload($item);
            }
            $transition = (string) $item->transition;
            $seekerEvent = in_array($transition, ['sent', 'approved', 'rejected', 'revoked', 'contacted', 'closed'], true);
            $authorized = ($seekerEvent && $seekerIds->contains((int) $item->contact_request_id))
                || (! $seekerEvent && $advertiserIds->contains((int) $item->contact_request_id));
            if (! $authorized) {
                return $this->notificationPayload($item);
            }

            return $this->notificationPayload($item, [
                'contact_request_id' => (int) $item->contact_request_id,
                'listing_id' => (int) $item->listing_id,
                'listing_title' => $listingTitles->get($item->listing_id),
                'authorized_destination' => $seekerEvent ? 'seeker_contact_request' : 'advertiser_contact_request',
            ]);
        });
    }

    private function notificationPayload(object $item, array $extra = []): array
    {
        $payload = [
            'id' => (int) $item->id,
            'created_at' => $item->created_at,
            'read_at' => $item->read_at,
            'type' => $item->type,
            'transition' => $item->transition,
            'personal_contact_request_id' => $item->personal_contact_request_id ? (int) $item->personal_contact_request_id : null,
        ];
        foreach ($extra as $key => $value) {
            if ($value !== null) {
                $payload[$key] = $value;
            }
        }

        return $payload;
    }
}

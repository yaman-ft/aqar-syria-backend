<?php

namespace App\Http\Controllers;

use App\Actions\ManageContactRequest;
use App\Enums\ContactRequestStatus;
use App\Http\Requests\ContactRequestInput;
use App\Http\Resources\AdvertiserContactRequestResource;
use App\Policies\ContactRequestPolicy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdvertiserContactRequestController
{
    public function index(ContactRequestInput $request, ContactRequestPolicy $policy)
    {
        $query = $policy->advertiserRequests($request->user());
        foreach ($request->safe()->only(['status', 'listing_id', 'organization_id']) as $field => $value) {
            $query->where($field, $value);
        }
        $page = $query->latest('id')->simplePaginate((int) $request->validated('per_page', 20), page: (int) $request->validated('page', 1));

        return AdvertiserContactRequestResource::collection($page->withQueryString());
    }

    public function show(ContactRequestInput $request, int $contactRequest, ContactRequestPolicy $policy): AdvertiserContactRequestResource
    {
        $contact = $policy->advertiserRequests($request->user())->with([
            'notes' => fn ($query) => $query->orderBy('id'),
            'statusChanges' => fn ($query) => $query->orderBy('id'),
        ])->findOrFail($contactRequest);

        return new AdvertiserContactRequestResource($contact);
    }

    public function decision(Request $request, int $contactRequest, ManageContactRequest $action): AdvertiserContactRequestResource
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'revoked'])],
            'consent' => ['exclude_unless:decision,approved', 'required', 'accepted'],
        ]);

        return new AdvertiserContactRequestResource($action->decide($request->user(), $contactRequest, $validated['decision']));
    }

    public function status(ContactRequestInput $request, int $contactRequest, ManageContactRequest $action): AdvertiserContactRequestResource
    {
        return new AdvertiserContactRequestResource($action->changeStatus(
            $request->user(), $contactRequest, ContactRequestStatus::from($request->validated('status')),
        ));
    }

    public function note(ContactRequestInput $request, int $contactRequest, ManageContactRequest $action)
    {
        return (new AdvertiserContactRequestResource($action->addNote(
            $request->user(), $contactRequest, $request->validated('body'),
        )))->response()->setStatusCode(201);
    }
}

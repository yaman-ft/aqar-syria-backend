<?php

namespace App\Http\Controllers;

use App\Actions\ManageContactRequest;
use App\Http\Requests\ContactRequestInput;
use App\Http\Resources\SentContactRequestResource;
use App\Models\ContactRequest;

class SentContactRequestController
{
    public function index(ContactRequestInput $request)
    {
        $contacts = ContactRequest::query()->where('seeker_id', $request->user()->id)->with('publicListing')->latest('id')
            ->simplePaginate((int) $request->validated('per_page', 20), page: (int) $request->validated('page', 1));

        return SentContactRequestResource::collection($contacts->withQueryString());
    }

    public function show(ContactRequestInput $request, int $contactRequest): SentContactRequestResource
    {
        $contact = ContactRequest::query()->where('seeker_id', $request->user()->id)
            ->with(['publicListing', 'statusChanges' => fn ($query) => $query->orderBy('id')])->findOrFail($contactRequest);

        return new SentContactRequestResource($contact);
    }

    public function store(ContactRequestInput $request, ManageContactRequest $action)
    {
        $contact = $action->create($request->user(), (int) $request->validated('listing_id'), $request->validated('message'));

        return (new SentContactRequestResource($contact))->response()->setStatusCode(201);
    }
}

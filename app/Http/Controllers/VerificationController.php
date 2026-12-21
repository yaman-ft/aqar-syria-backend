<?php

namespace App\Http\Controllers;

use App\Actions\ManageVerification;
use App\Enums\AuthorizationPermission;
use App\Http\Requests\TrustRequest;
use App\Http\Resources\VerificationResource;
use App\Models\VerificationRequest;
use App\Policies\TrustPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

class VerificationController
{
    public function index(TrustRequest $request)
    {
        $query = VerificationRequest::query()->when($request->validated('status'), fn ($query, $status) => $query->where('status', $status))->latest('id');
        if ($request->routeIs('verification.admin.*')) {
            abort_unless(app(TrustPolicy::class)->platform($request->user(), AuthorizationPermission::ReviewVerifications), 403);
        } else {
            // The sender keeps a receipt. Document access still checks current subject authority.
            $query->where('submitter_id', $request->user()->id);
        }

        return VerificationResource::collection($query->simplePaginate((int) $request->validated('per_page', 20),
            page: (int) $request->validated('page', 1))->withQueryString());
    }

    public function submit(TrustRequest $request, ManageVerification $action)
    {
        [$kind,$id] = match (true) {
            $request->route('organization') !== null => ['organization', $request->route('organization')],
            $request->route('property') !== null => ['property', $request->route('property')],
            default => ['user', $request->user()->id],
        };

        return (new VerificationResource($action->submit($request->user(), $kind, $id, $request->validated('documents'))))
            ->response()->setStatusCode(201);
    }

    public function show(Request $request, int $verification, ManageVerification $action): VerificationResource
    {
        if ($request->routeIs('verification.admin.*')) {
            abort_unless(app(TrustPolicy::class)->platform($request->user(), AuthorizationPermission::ReviewVerifications), 403);
        }
        $record = VerificationRequest::query()->with('documents')->findOrFail($verification);
        $action->authorizeRead($request->user(), $record);

        return new VerificationResource($record);
    }

    public function download(Request $request, int $verification, int $document, ManageVerification $action)
    {
        $record = VerificationRequest::query()->findOrFail($verification);
        $action->authorizeRead($request->user(), $record);
        $file = $record->documents()->findOrFail($document);
        $disk = Storage::disk('verification-documents');
        abort_unless($disk->exists($file->path), 404);
        $extension = match ($file->mime) {
            'application/pdf' => 'pdf','image/jpeg' => 'jpg','image/png' => 'png',default => throw new HttpException(404)
        };

        return $disk->download($file->path, 'verification-document.'.$extension, [
            'Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }

    public function review(TrustRequest $request, int $verification, string $decision, ManageVerification $action): VerificationResource
    {
        return new VerificationResource($action->review($request->user(),$verification,$decision,$request->validated('reason')));
    }
}

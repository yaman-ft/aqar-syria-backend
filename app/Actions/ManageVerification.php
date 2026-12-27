<?php

namespace App\Actions;

use App\Enums\AuthorizationPermission;
use App\Enums\OrganizationVerificationStatus;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Policies\TrustPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ManageVerification
{
    public function __construct(private TrustPolicy $policy) {}

    public function submit(User $actor, string $kind, string|int $subjectId, array $files): VerificationRequest
    {
        $paths = [];
        try {
            return DB::transaction(function () use ($actor, $kind, $subjectId, $files, &$paths): VerificationRequest {
                $subject = $this->subject($kind, $subjectId, true);
                $user = User::query()->lockForUpdate()->findOrFail($actor->id);
                $this->authorizeSubject($user, $subject);
                $column = $kind.'_id';
                abort_if(VerificationRequest::query()->where($column, $subjectId)->whereIn('status', ['pending_review', 'verified'])->exists(), 409);
                $request = VerificationRequest::query()->forceCreate([$column => $subjectId, 'submitter_id' => $user->id, 'status' => 'pending_review']);
                foreach ($files as $file) {
                    $name = (string) Str::uuid();
                    $paths[] = 'requests/'.$name;
                    if (! Storage::disk('verification-documents')->putFileAs('requests', $file, $name, ['visibility' => 'private'])) {
                        throw new RuntimeException('Verification document storage failed.');
                    }
                    $request->documents()->create(['path' => 'requests/'.$name, 'mime' => $file->getMimeType(), 'size' => $file->getSize()]);
                }
                $this->updateOrganization($subject, 'pending_review');

                return $request->load('documents');
            });
        } catch (Throwable $failure) {
            foreach ($paths as $path) {
                try {
                    if (! Storage::disk('verification-documents')->delete($path)) {
                        logger()->warning('Verification file cleanup needs reconciliation.');
                    }
                } catch (Throwable) {
                    logger()->warning('Verification file cleanup needs reconciliation.');
                }
            }
            throw $failure;
        }
    }

    public function review(User $actor, int $id, string $decision, ?string $reason): VerificationRequest
    {
        abort_unless($this->policy->platform($actor, AuthorizationPermission::ReviewVerifications), 403);
        $reason = $reason === null ? null : trim($reason);
        Validator::make(['reason' => $reason], [
            'reason' => $decision === 'approve'
                ? ['nullable', 'string', 'max:1000', 'not_regex:/\x00/']
                : ['required', 'string', 'min:3', 'max:1000', 'not_regex:/\x00/'],
        ])->validate();

        return DB::transaction(function () use ($actor, $id, $decision, $reason): VerificationRequest {
            $candidate = VerificationRequest::query()->findOrFail($id);
            [$kind,$subjectId] = $this->subjectKey($candidate);
            $subject = $this->subject($kind, $subjectId, true);
            $reviewer = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($this->policy->platform($reviewer, AuthorizationPermission::ReviewVerifications), 403);
            $request = VerificationRequest::query()->lockForUpdate()->findOrFail($id);
            abort_if((int) $request->submitter_id === $reviewer->id
                || ($subject instanceof Organization && ((int) $subject->created_by === $reviewer->id || $this->policy->organization($reviewer, $subject)))
                || ($subject instanceof Property && ((int) $subject->owner_user_id === $reviewer->id || (int) $subject->created_by === $reviewer->id
                    || Gate::forUser($reviewer)->allows('delete', $subject))), 403);
            $from = $request->status;
            $target = match ($decision) {
                'approve' => 'verified','reject' => 'rejected','revoke' => 'revoked'
            };
            abort_unless($from === ($target === 'revoked' ? 'verified' : 'pending_review'), 409);
            if ($target === 'verified') {
                $submitter = User::findOrFail($request->submitter_id);
                $this->authorizeSubject($submitter, $subject);
            }
            $request->forceFill(['status' => $target, 'reviewer_id' => $reviewer->id, 'reviewed_at' => now(), 'reason' => $reason])->save();
            $this->updateOrganization($subject, $target === 'revoked' ? 'unverified' : $target);
            TrustAudit::record($reviewer->id, 'verification', $id, $from, $target);
            RecordMarketplaceNotification::record('verification', $id, $target);

            return $request->load('documents');
        }, attempts: 3);
    }

    public function authorizeRead(User $user, VerificationRequest $record): void
    {
        if ($this->policy->platform($user, AuthorizationPermission::ReviewVerifications)) {
            return;
        }
        abort_unless((int) $record->submitter_id === $user->id, 404);
        [$kind,$id] = $this->subjectKey($record);
        $this->authorizeSubject($user, $this->subject($kind, $id, false));
    }

    public function subjectKey(VerificationRequest $record): array
    {
        foreach (['user', 'organization', 'property'] as $kind) {
            if ($record->getAttribute($kind.'_id') !== null) {
                return [$kind, $record->getAttribute($kind.'_id')];
            }
        }

        throw new RuntimeException('Verification subject is missing.');
    }

    private function subject(string $kind, string|int $id, bool $lock): User|Organization|Property
    {
        return match ($kind) {
            'user' => User::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id),
            'organization' => Organization::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id),
            'property' => $lock ? Property::query()->findOrFail($id)->lockForMutation() : Property::query()->findOrFail($id),
        };
    }

    private function authorizeSubject(User $user, User|Organization|Property $subject): void
    {
        abort_unless($user->isActive() && $user->hasVerifiedEmail(), 404);
        $allowed = match (true) {
            $subject instanceof User => $subject->id === $user->id,
            $subject instanceof Organization => $this->policy->organization($user, $subject),
            default => Gate::forUser($user)->allows('delete', $subject),
        };
        abort_unless($allowed, 404);
    }

    private function updateOrganization(User|Organization|Property $subject, string $status): void
    {
        if ($subject instanceof Organization) {
            $subject->forceFill(['verification_status' => OrganizationVerificationStatus::from($status)->value])->save();
        }
    }
}

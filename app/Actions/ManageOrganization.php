<?php

namespace App\Actions;

use App\Authorization\AccountCompatibility;
use App\Authorization\RoleAuthorization;
use App\Enums\AccountCategory;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Enums\InvitationStatus;
use App\Enums\MembershipStatus;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\OrganizationVerificationStatus;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ManageOrganization
{
    public function apply(User $applicant, array $profile): Organization
    {
        abort_unless(AccountCompatibility::canApplyForOrganization($applicant), 403, 'Only company accounts can apply for an organization.');

        $slug = Str::limit(Str::slug($profile['name_en']), 100, '') ?: 'organization';
        $organization = new Organization([
            ...Arr::only($profile, [...Organization::EDITABLE_PROFILE_FIELDS, 'registration_number', 'license_number']),
            'organization_type' => OrganizationType::from($profile['organization_type'])->value,
            'created_by' => $applicant->id,
            'slug' => $slug.'-'.Str::lower((string) Str::ulid()),
            'status' => OrganizationStatus::Pending->value,
        ]);
        $organization->forceFill([
            'application_submitted_at' => now(),
            'verification_status' => OrganizationVerificationStatus::Unverified->value,
        ])->save();

        return $organization;
    }

    public function review(User $reviewer, Organization $application, bool $approve, ?string $reason): Organization
    {
        Gate::forUser($reviewer)->authorize('access-platform-admin');

        return DB::transaction(function () use ($reviewer, $application, $approve, $reason): Organization {
            $organization = Organization::whereNotNull('application_submitted_at')
                ->lockForUpdate()->findOrFail($application->id);

            Gate::forUser($reviewer->fresh() ?? abort(403))->authorize('access-platform-admin');
            abort_unless($organization->status === OrganizationStatus::Pending->value, 409, 'This application has already been reviewed.');
            abort_if((int) $organization->created_by === $reviewer->id, 403, 'An independent reviewer is required.');

            if ($approve) {
                $applicant = $organization->creator()->lockForUpdate()->first();
                abort_unless($applicant?->isActive() && $applicant->hasVerifiedEmail(), 409, 'The applicant must have an active verified account.');
                abort_if($applicant->hasRole(AuthorizationRole::WebsiteAdmin), 409, 'An administrative identity cannot join an organization.');

                $membership = $organization->memberships()->create([
                    'user_id' => $applicant->id,
                    'membership_status' => MembershipStatus::Active->value,
                    'joined_at' => now(),
                ]);
                $membership->assignRole(AuthorizationRole::CompanyAdmin);

                if ($organization->organization_type === OrganizationType::Developer->value) {
                    $applicant->forceFill(['account_category' => AccountCategory::Developer])->save();
                    $membership->assignRole(AuthorizationRole::Developer);
                }
            }

            $organization->forceFill([
                'status' => $approve ? OrganizationStatus::Active->value : OrganizationStatus::Rejected->value,
                'reviewed_at' => now(),
                'reviewed_by' => $reviewer->id,
                'rejection_reason' => $approve ? null : $reason,
            ])->save();

            RecordMarketplaceNotification::record('organization_application', $organization->id, $approve ? 'approved' : 'rejected');

            return $organization;
        });
    }

    public function updateProfile(User $actor, Organization $organization, array $profile): Organization
    {
        return DB::transaction(function () use ($actor, $organization, $profile): Organization {
            $locked = Organization::lockForUpdate()->findOrFail($organization->id);
            Gate::forUser($actor)->authorize('update', $locked);
            $locked->update(Arr::only($profile, Organization::EDITABLE_PROFILE_FIELDS));

            return $locked;
        });
    }

    public function updateMembership(User $actor, Organization $organization, OrganizationMember $member, array $changes): OrganizationMember
    {
        return DB::transaction(function () use ($actor, $organization, $member, $changes): OrganizationMember {
            // Serialize role and status changes within this organization, including last-admin checks.
            $locked = Organization::lockForUpdate()->findOrFail($organization->id);
            $target = $locked->memberships()->findOrFail($member->id);
            Gate::forUser($actor)->authorize('manageMember', [$locked, $target]);

            $status = $changes['membership_status'] ?? $target->membership_status;
            $role = isset($changes['role']) ? AuthorizationRole::from($changes['role']) : null;
            abort_if($role !== null && ! in_array($role, AuthorizationRole::managedMembershipRoles(), true), 403);

            if (($changes['membership_status'] ?? null) === MembershipStatus::Active->value || $role === AuthorizationRole::CompanyAdmin) {
                $targetUser = $target->user;
                abort_unless($targetUser?->isActive() && $targetUser->hasVerifiedEmail(), 409, 'The member must have an active verified account.');
            }

            $removesAdminAccess = $status !== MembershipStatus::Active->value || $role === AuthorizationRole::CompanyEmployee;

            if ($removesAdminAccess && $target->membership_status === MembershipStatus::Active->value
                && RoleAuthorization::allows($target, AuthorizationPermission::ManageOrganizationMembers, AuthorizationRole::CompanyAdmin)) {
                $otherAdmins = $locked->memberships()->getQuery()
                    ->whereKeyNot($target->id)
                    ->where('membership_status', MembershipStatus::Active->value)
                    ->whereHas('user', fn (Builder $user) => $user->where('status', User::ACTIVE)->whereNotNull('email_verified_at'));

                abort_unless(RoleAuthorization::whereAllows($otherAdmins, AuthorizationPermission::ManageOrganizationMembers,
                    AuthorizationRole::CompanyAdmin)->exists(), 409, 'The organization must retain an active administrator.');
            }

            $target->update(Arr::only($changes, ['membership_status', 'job_title']));

            if ($role !== null) {
                $previous = $role === AuthorizationRole::CompanyAdmin
                    ? AuthorizationRole::CompanyEmployee : AuthorizationRole::CompanyAdmin;
                $target->removeRole($previous);
                $target->assignRole($role);
            }

            if ($removesAdminAccess) {
                $locked->invitations()->where('invited_by_membership_id', $target->id)
                    ->where('status', InvitationStatus::Pending->value)
                    ->update(['status' => InvitationStatus::Revoked->value]);
            }

            return $target->load('user', 'roles');
        });
    }
}

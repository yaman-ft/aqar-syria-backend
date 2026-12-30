<?php

namespace App\Http\Controllers;

use App\Authorization\AccountCompatibility;
use App\Http\Resources\OrganizationMemberResource;
use App\Http\Resources\PublicOrganizationResource;
use App\Models\Organization;
use App\Models\OrganizationMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OrganizationContextController extends Controller
{
    private const SESSION_KEY = 'active_organization';

    public function show(Request $request): JsonResponse
    {
        abort_unless(AccountCompatibility::canUseOrganization($request->user()), 403);
        $selection = $request->session()->get(self::SESSION_KEY);
        if (($selection['user_id'] ?? null) !== $request->user()->getKey()) {
            $request->session()->forget(self::SESSION_KEY);

            return response()->json(['data' => null]);
        }

        $organization = Organization::visibleTo($request->user())->find($selection['organization_id']);
        $membership = $organization ? $this->membership($request, $organization) : null;

        if (! $organization || ! $membership) {
            $request->session()->forget(self::SESSION_KEY);

            return response()->json(['data' => null]);
        }

        return $this->context($organization, $membership);
    }

    public function select(Request $request, Organization $organization): JsonResponse
    {
        abort_unless(AccountCompatibility::canUseOrganization($request->user()), 403);
        $visible = Organization::visibleTo($request->user())->findOrFail($organization->id);
        $membership = $this->membership($request, $visible);
        abort_if($membership === null, 404);
        $request->session()->put(self::SESSION_KEY, [
            'organization_id' => $visible->id,
            'user_id' => $request->user()->getKey(),
        ]);

        return $this->context($visible, $membership);
    }

    public function destroy(Request $request): Response
    {
        $request->session()->forget(self::SESSION_KEY);

        return response()->noContent();
    }

    private function membership(Request $request, Organization $organization): ?OrganizationMember
    {
        return $organization->memberships()->whereBelongsTo($request->user())
            ->where('membership_status', OrganizationMember::ACTIVE)->with('roles')->first();
    }

    private function context(Organization $organization, OrganizationMember $membership): JsonResponse
    {
        return response()->json(['data' => [
            'organization' => new PublicOrganizationResource($organization),
            'membership' => new OrganizationMemberResource($membership),
        ]]);
    }
}

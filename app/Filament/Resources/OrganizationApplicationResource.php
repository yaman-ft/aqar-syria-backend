<?php

namespace App\Filament\Resources;

use App\Actions\ManageOrganization;
use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListOrganizationApplication;
use App\Models\Organization;
use App\Models\User;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrganizationApplicationResource extends AdminResource
{
    protected static ?string $model = Organization::class;

    protected static Permission $permission = Permission::AccessPlatformAdmin;

    protected static array $columns = ['id', 'name_ar', 'organization_type', 'status', 'created_by', 'application_submitted_at'];

    protected static array $details = ['reviewed_at', 'reviewed_by', 'rejection_reason', 'verification_status'];

    protected static array $searchable = [];

    protected static string|\UnitEnum|null $navigationGroup = 'Moderation';

    protected static ?string $slug = 'organization-applications';

    public static function getPages(): array
    {
        return ['index' => ListOrganizationApplication::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNotNull('application_submitted_at');
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->filters([SelectFilter::make('status')->options(array_combine(['pending', 'active', 'rejected'], ['pending', 'active', 'rejected']))]);
    }

    protected static function decisions(): array
    {
        return [
            static::decision('approve', fn (Organization $record) => $record->status === 'pending',
                fn (User $actor, Organization $record) => app(ManageOrganization::class)->review($actor, $record, true, null), reason: false),
            static::decision('reject', fn (Organization $record) => $record->status === 'pending',
                fn (User $actor, Organization $record, string $reason) => app(ManageOrganization::class)->review($actor, $record, false, $reason), 2000),
        ];
    }
}

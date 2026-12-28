<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListOrganization;
use App\Filament\Pages\ViewOrganization;
use App\Models\Organization;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Table;

class OrganizationResource extends AdminResource
{
    protected static ?string $model = Organization::class;

    protected static Permission $permission = Permission::AccessPlatformAdmin;

    protected static array $columns = ['id', 'name_ar', 'name_en', 'organization_type', 'status', 'verification_status'];

    protected static array $details = ['application_submitted_at', 'reviewed_at', 'reviewed_by', 'rejection_reason'];

    protected static array $searchable = ['name_ar', 'name_en', 'slug'];

    protected static string|\UnitEnum|null $navigationGroup = 'Organizations';

    protected static function relatedDetails(): array
    {
        return [
            TextEntry::make('memberships')->label(__('Memberships'))
                ->state(fn (Organization $record) => $record->memberships()->latest('id')->limit(30)->get(['user_id', 'membership_status'])
                    ->map(fn ($member) => '#'.$member->user_id.' · '.static::enumLabel($member->membership_status))->all())->listWithLineBreaks(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListOrganization::route('/'), 'view' => ViewOrganization::route('/{record}')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->filters([static::enumFilter('status', ['active', 'pending', 'rejected', 'suspended']),
            static::enumFilter('organization_type', ['agency', 'developer'])]);
    }
}

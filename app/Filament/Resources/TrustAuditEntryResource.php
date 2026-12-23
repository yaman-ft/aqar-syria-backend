<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListTrustAuditEntry;
use App\Models\TrustAuditEntry;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

class TrustAuditEntryResource extends AdminResource
{
    protected static ?string $model = TrustAuditEntry::class;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static Permission $permission = Permission::ViewTrustAudit;

    protected static array $columns = ['id', 'actor_id', 'subject_type', 'subject_id', 'from_status', 'to_status', 'created_at'];

    public static function getPages(): array
    {
        return ['index' => ListTrustAuditEntry::route('/')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->filters([
            SelectFilter::make('subject_type')->options(['verification' => 'Verification', 'report' => 'Report']),
            SelectFilter::make('to_status')->options(array_combine(
                ['verified', 'rejected', 'revoked', 'under_review', 'resolved', 'dismissed'],
                ['Verified', 'Rejected', 'Revoked', 'Under review', 'Resolved', 'Dismissed'],
            )),
            Filter::make('scope')->schema([
                TextInput::make('actor')->integer()->minValue(1),
                DatePicker::make('from'), DatePicker::make('through'),
            ])->query(function (Builder $query, array $data): Builder {
                $validator = Validator::make($data, [
                    'actor' => ['nullable', 'integer', 'between:1,999999999999999999'],
                    'from' => ['nullable', 'date_format:Y-m-d'],
                    'through' => ['nullable', 'date_format:Y-m-d'],
                ]);
                if ($validator->fails()) {
                    return $query->whereRaw('1 = 0');
                }
                $safe = $validator->validated();

                return $query->when($safe['actor'] ?? null, fn (Builder $query, $id) => $query->where('actor_id', $id))
                    ->when($safe['from'] ?? null, fn (Builder $query, $from) => $query->whereDate('created_at', '>=', $from))
                    ->when($safe['through'] ?? null, fn (Builder $query, $through) => $query->whereDate('created_at', '<=', $through));
            }),
        ]);
    }
}

<?php

namespace App\Filament\Resources;

use App\Models\Amenity;
use App\Models\Country;
use App\Models\PropertyType;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

abstract class CatalogResource extends AdminResource
{
    public static function table(Table $table): Table
    {
        $table = parent::table($table);
        if (in_array(static::getModel(), [Country::class, PropertyType::class, Amenity::class], true)) {
            $table->headerActions([
                Action::make('addEntry')->label(__('Add entry'))->authorize(fn () => static::permitted())
                    ->schema(static::fields(true))->action(fn (array $data) => static::saveEntry(null, $data)),
            ]);
        }

        return $table;
    }

    protected static function decisions(): array
    {
        return [
            Action::make('editLabels')->label(__('Edit labels'))->authorize(fn () => static::permitted())
                ->fillForm(fn (Model $record) => $record->only(['name_ar', 'name_en']))
                ->schema(static::fields(false))
                ->action(fn (Model $record, array $data) => static::saveEntry($record, $data)),
        ];
    }

    private static function fields(bool $new): array
    {
        return [
            ...($new ? [TextInput::make('code')->required()->maxLength(64)] : []),
            TextInput::make('name_ar')->label(__('Arabic label'))->required()->maxLength(255),
            TextInput::make('name_en')->label(__('English label'))->required()->maxLength(255),
            ...($new && static::getModel() === Amenity::class ? [TextInput::make('category')->required()->maxLength(64)] : []),
        ];
    }

    private static function saveEntry(?Model $record, array $data): void
    {
        DB::transaction(function () use ($record, $data): void {
            abort_unless(static::permitted(), 403);
            $model = static::getModel();
            $rules = [
                'name_ar' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
                'name_en' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            ];
            if ($record === null) {
                abort_unless(in_array($model, [Country::class, PropertyType::class, Amenity::class], true), 403);
                $rules['code'] = ['required', $model === Country::class ? 'regex:/^[A-Z]{2}$/D' : 'regex:/^[a-z0-9][a-z0-9_-]{0,63}$/D',
                    Rule::unique((new $model)->getTable(), 'code')];
                if ($model === Amenity::class) {
                    $rules['category'] = ['required', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/D'];
                }
            }

            $safe = Validator::make($data, $rules)->validate();
            $entry = $record === null ? new $model : static::getEloquentQuery()->lockForUpdate()->findOrFail($record->getKey());
            $entry->forceFill(Arr::only($safe, array_keys($rules)))->save();
            DB::table('catalog_admin_history')->insert([
                'actor_id' => auth('web')->id(), 'catalog' => $entry->getTable(), 'record_key' => $entry->getKey(),
                'action' => $record === null ? 'created' : 'labels_updated', 'created_at' => now(),
            ]);
        }, attempts: 3);

        $record?->refresh();
        Notification::make()->title(__('admin.records.catalog_saved'))->success()->send();
    }
}

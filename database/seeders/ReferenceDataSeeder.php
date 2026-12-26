<?php

namespace Database\Seeders;

use App\Enums\AttributeDataType as DataType;
use App\Enums\LocationType;
use App\Models\Amenity;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Location;
use App\Models\PropertyAttribute;
use App\Models\PropertyType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedLocations();
            $this->seedCurrencies();
            $this->seedPropertyTypes($this->seedAttributes());
            $this->seedAmenities();
        });
    }

    private function seedLocations(): void
    {
        $country = Country::firstOrCreate(['code' => 'SY'], $this->labels('سوريا', 'Syria', 10));

        $root = $this->location($country, null, LocationType::Country, 'sy', 'سوريا', 'Syria', 10);
        $governorate = $this->location($country, $root, LocationType::Governorate, 'sy-damascus-governorate', 'محافظة دمشق', 'Damascus Governorate', 10);
        $governorates = [
            'rif-dimashq' => ['ريف دمشق', 'Rif Dimashq'],
            'aleppo' => ['حلب', 'Aleppo'],
            'homs' => ['حمص', 'Homs'],
            'hama' => ['حماة', 'Hama'],
            'latakia' => ['اللاذقية', 'Latakia'],
            'tartus' => ['طرطوس', 'Tartus'],
            'idlib' => ['إدلب', 'Idlib'],
            'daraa' => ['درعا', 'Daraa'],
            'suwayda' => ['السويداء', 'As-Suwayda'],
            'quneitra' => ['القنيطرة', 'Quneitra'],
            'raqqa' => ['الرقة', 'Raqqa'],
            'hasakah' => ['الحسكة', 'Al-Hasakah'],
            'deir-ez-zor' => ['دير الزور', 'Deir ez-Zor'],
        ];
        $order = 20;
        foreach ($governorates as $slug => [$arabic, $english]) {
            $matchingGovernorate = Location::where('country_id', $country->id)
                ->where('location_type', LocationType::Governorate)
                ->where(fn ($query) => $query
                    ->whereIn('name_ar', [$arabic, 'محافظة '.$arabic])
                    ->orWhereIn('name_en', [$english, $english.' Governorate']))
                ->exists();
            if (! $matchingGovernorate) {
                $this->location($country, $root, LocationType::Governorate, 'sy-'.$slug.'-governorate',
                    $arabic, $english, $order);
            }
            $order += 10;
        }
        $city = $this->location($country, $governorate, LocationType::City, 'sy-damascus-city', 'دمشق', 'Damascus', 10);
        $this->location($country, $city, LocationType::District, 'sy-damascus-mezzeh', 'المزة', 'Mezzeh', 10, [
            'governorate' => 'Damascus',
            'city' => 'Damascus',
            'district' => 'Mezzeh',
        ]);
    }

    private function location(
        Country $country, ?Location $parent, LocationType $type, string $code,
        string $arabic, string $english, int $order, array $legacy = [],
    ): Location {
        $existing = Location::where('code', $code)->first();

        if ($existing) {
            return $existing;
        }

        $values = [
            ...$this->labels($arabic, $english, $order),
            'code' => $code,
            'country_id' => $country->id,
            'parent_id' => $parent?->id,
            'parent_location_type' => $parent?->location_type->value,
            'location_type' => $type,
            'requires_client_confirmation' => true,
        ];

        if ($legacy !== []) {
            $unclassified = Location::where($legacy)->whereNull('location_type')->lockForUpdate()->first();

            if ($unclassified) {
                $unclassified->update($values);

                return $unclassified;
            }
        }

        return Location::firstOrCreate(['code' => $code], [...$values, ...$legacy]);
    }

    private function seedCurrencies(): void
    {
        $rows = [
            'SYP' => ['ليرة سورية', 'Syrian pound', 'ل.س'],
            'USD' => ['دولار أمريكي', 'US dollar', '$'],
            'EUR' => ['يورو', 'Euro', '€'],
        ];

        $order = 0;
        foreach ($rows as $code => [$arabic, $english, $symbol]) {
            Currency::firstOrCreate(['code' => $code], [
                ...$this->labels($arabic, $english, $order += 10),
                'symbol' => $symbol,
            ]);
        }
    }

    /** @return array<string, PropertyAttribute> */
    private function seedAttributes(): array
    {
        $definitions = [
            'rooms' => ['الغرف', 'Rooms', DataType::Integer],
            'bedrooms' => ['غرف النوم', 'Bedrooms', DataType::Integer],
            'bathrooms' => ['الحمامات', 'Bathrooms', DataType::Integer],
            'kitchens' => ['المطابخ', 'Kitchens', DataType::Integer],
            'balconies' => ['الشرفات', 'Balconies', DataType::Integer],
            'living_rooms' => ['غرف المعيشة', 'Living rooms', DataType::Integer],
            'floor_number' => ['رقم الطابق', 'Floor number', DataType::Integer],
            'total_floors' => ['عدد الطوابق', 'Total floors', DataType::Integer],
            'ceiling_height' => ['ارتفاع السقف', 'Ceiling height', DataType::Decimal, 'm'],
            'construction_year' => ['سنة البناء', 'Construction year', DataType::Integer],
            'cladding' => ['الإكساء', 'Cladding', DataType::SingleSelect],
            'finishing' => ['التشطيب', 'Finishing', DataType::SingleSelect],
            'furniture_status' => ['حالة الأثاث', 'Furniture status', DataType::SingleSelect],
            'direction' => ['الاتجاه', 'Direction', DataType::MultiSelect],
            'view_type' => ['الإطلالة', 'View type', DataType::MultiSelect],
            'ownership_type' => ['نوع الملكية', 'Ownership type', DataType::SingleSelect],
            'building_condition' => ['حالة البناء', 'Building condition', DataType::SingleSelect],
            'heating' => ['التدفئة', 'Heating', DataType::MultiSelect],
            'cooling' => ['التبريد', 'Cooling', DataType::MultiSelect],
            'electricity' => ['الكهرباء', 'Electricity', DataType::Boolean],
            'water' => ['المياه', 'Water', DataType::Boolean],
            'frontage' => ['عرض الواجهة', 'Frontage', DataType::Decimal, 'm'],
            'street_width' => ['عرض الشارع', 'Street width', DataType::Decimal, 'm'],
            'zoning' => ['التنظيم', 'Zoning', DataType::SingleSelect],
            'building_ratio' => ['نسبة البناء', 'Building ratio', DataType::Decimal, '%'],
            'loading_access' => ['مدخل التحميل', 'Loading access', DataType::Boolean],
        ];

        $options = [
            'cladding' => ['none' => ['دون إكساء', 'No cladding'], 'partial' => ['جزئي', 'Partial'], 'complete' => ['كامل', 'Complete']],
            'finishing' => ['shell' => ['على الهيكل', 'Shell'], 'standard' => ['عادي', 'Standard'], 'premium' => ['فاخر', 'Premium']],
            'furniture_status' => ['unfurnished' => ['غير مفروش', 'Unfurnished'], 'partial' => ['مفروش جزئياً', 'Partly furnished'], 'furnished' => ['مفروش', 'Furnished']],
            'direction' => ['north' => ['شمال', 'North'], 'east' => ['شرق', 'East'], 'south' => ['جنوب', 'South'], 'west' => ['غرب', 'West']],
            'view_type' => ['street' => ['شارع', 'Street'], 'garden' => ['حديقة', 'Garden'], 'mountain' => ['جبل', 'Mountain'], 'sea' => ['بحر', 'Sea']],
            'ownership_type' => ['title_deed' => ['طابو', 'Title deed'], 'court_judgment' => ['حكم محكمة', 'Court judgment'], 'power_of_attorney' => ['وكالة', 'Power of attorney']],
            'building_condition' => ['new' => ['جديد', 'New'], 'good' => ['جيد', 'Good'], 'needs_renovation' => ['بحاجة إلى ترميم', 'Needs renovation']],
            'heating' => ['central' => ['مركزية', 'Central'], 'electric' => ['كهربائية', 'Electric'], 'gas' => ['غاز', 'Gas']],
            'cooling' => ['central' => ['مركزي', 'Central'], 'split' => ['مكيف منفصل', 'Split AC']],
            'zoning' => ['residential' => ['سكني', 'Residential'], 'commercial' => ['تجاري', 'Commercial'], 'industrial' => ['صناعي', 'Industrial'], 'agricultural' => ['زراعي', 'Agricultural']],
        ];

        $attributes = [];
        $order = 0;
        foreach ($definitions as $code => $definition) {
            [$arabic, $english, $dataType] = $definition;
            $attribute = PropertyAttribute::firstOrCreate(['code' => $code], [
                ...$this->labels($arabic, $english, $order += 10),
                'data_type' => $dataType,
                'unit' => $definition[3] ?? null,
            ]);

            $optionOrder = 0;
            foreach ($options[$code] ?? [] as $optionCode => [$optionArabic, $optionEnglish]) {
                $attribute->options()->firstOrCreate(['code' => $optionCode], [
                    ...$this->labels($optionArabic, $optionEnglish, $optionOrder += 10),
                    'requires_client_confirmation' => in_array($code, ['ownership_type', 'zoning'], true),
                ]);
            }

            $attributes[$code] = $attribute;
        }

        return $attributes;
    }

    /** @param array<string, PropertyAttribute> $attributes */
    private function seedPropertyTypes(array $attributes): void
    {
        $utilities = ['electricity', 'water', 'ownership_type'];
        $site = [...$utilities, 'frontage', 'street_width', 'zoning', 'building_ratio'];
        $structure = [...$utilities, 'bathrooms', 'ceiling_height', 'construction_year', 'cladding', 'finishing', 'building_condition', 'heating', 'cooling'];
        $residential = [...$structure, 'rooms', 'bedrooms', 'kitchens', 'balconies', 'living_rooms', 'furniture_status', 'direction', 'view_type'];
        $commercial = [...$structure, 'frontage', 'street_width', 'zoning'];
        $types = [
            'apartment' => ['شقة', 'Apartment', [...$residential, 'floor_number', 'total_floors'], ['rooms', 'bathrooms']],
            'house' => ['بيت', 'House', [...$residential, 'total_floors', 'frontage', 'street_width'], ['rooms', 'bathrooms']],
            'villa' => ['فيلا', 'Villa', [...$residential, 'total_floors', 'frontage', 'street_width'], ['bedrooms', 'bathrooms']],
            'duplex' => ['دوبلكس', 'Duplex', [...$residential, 'floor_number', 'total_floors'], ['bedrooms', 'bathrooms']],
            'studio' => ['استوديو', 'Studio', [...array_diff($residential, ['bedrooms']), 'floor_number', 'total_floors'], ['bathrooms']],
            'land' => ['أرض', 'Land', $site, ['zoning']],
            'farm' => ['مزرعة', 'Farm', [...$site, 'loading_access'], ['water']],
            'shop' => ['محل', 'Shop', [...$commercial, 'floor_number', 'loading_access'], ['frontage']],
            'office' => ['مكتب', 'Office', [...$commercial, 'rooms', 'floor_number', 'furniture_status', 'view_type'], ['rooms']],
            'warehouse' => ['مستودع', 'Warehouse', [...$commercial, 'loading_access'], ['ceiling_height', 'loading_access']],
            'building' => ['بناء', 'Building', array_unique([...$structure, ...$site, 'total_floors']), ['total_floors']],
            'factory' => ['مصنع', 'Factory', [...$commercial, 'total_floors', 'loading_access'], ['ceiling_height', 'loading_access']],
        ];

        $limits = [
            'rooms' => [1, 200], 'bedrooms' => [0, 100], 'bathrooms' => [0, 100], 'kitchens' => [0, 100],
            'balconies' => [0, 100], 'living_rooms' => [0, 100], 'floor_number' => [-10, 200], 'total_floors' => [1, 200],
            'ceiling_height' => [1, 100], 'construction_year' => [1000, 9999], 'frontage' => [0.1, 10000],
            'street_width' => [0.1, 1000], 'building_ratio' => [0, 100],
        ];

        $order = 0;
        foreach ($types as $code => [$arabic, $english, $applicable, $required]) {
            $type = PropertyType::firstOrCreate(['code' => $code], $this->labels($arabic, $english, $order += 10));

            $assignments = [];
            $attributeOrder = 0;
            foreach ($applicable as $attributeCode) {
                [$min, $max] = $limits[$attributeCode] ?? [null, null];

                $assignments[] = [
                    'property_type_id' => $type->id,
                    'attribute_id' => $attributes[$attributeCode]->id,
                    'is_required' => in_array($attributeCode, $required, true),
                    'is_filterable' => ! in_array($attributeCode, ['kitchens', 'balconies', 'living_rooms', 'cladding'], true),
                    'min_value' => $min,
                    'max_value' => $max,
                    'sort_order' => $attributeOrder += 10,
                ];
            }

            DB::table('property_type_attributes')->insertOrIgnore($assignments);
        }
    }

    private function seedAmenities(): void
    {
        $rows = [
            'elevator' => ['مصعد', 'Elevator', 'building'],
            'parking' => ['موقف سيارات', 'Parking', 'outdoor'],
            'garden' => ['حديقة', 'Garden', 'outdoor'],
            'pool' => ['مسبح', 'Pool', 'outdoor'],
            'solar' => ['طاقة شمسية', 'Solar power', 'utilities'],
            'internet' => ['إنترنت', 'Internet', 'utilities'],
            'security' => ['أمن', 'Security', 'building'],
        ];

        $order = 0;
        foreach ($rows as $code => [$arabic, $english, $category]) {
            Amenity::firstOrCreate(['code' => $code], [
                ...$this->labels($arabic, $english, $order += 10),
                'category' => $category,
            ]);
        }
    }

    private function labels(string $arabic, string $english, int $order): array
    {
        return ['name_ar' => $arabic, 'name_en' => $english, 'sort_order' => $order];
    }
}

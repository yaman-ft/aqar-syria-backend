# Public listing location

Send an active reference `location_id`, explicit `location_visibility`, and, optionally, both `private_latitude` and `private_longitude` to the advertiser property API. Private coordinates are stored independently and checked against the selected governorate where the supported ADM1 boundary is available. The write payload forbids `public_address`, `public_latitude`, and `public_longitude`.

| Managed response `public_location_status` | Behavior |
| --- | --- |
| `private` | The property has private visibility. Both public coordinate fields are omitted. |
| `resolved` | Both public fields are present as two-decimal JSON strings. |
| `invalid_location_reference` | The reference is missing, unclassified, or has no country. |
| `unsupported_location` | The selected reference is outside the supported city/district types. |
| `unconfirmed_or_inactive_location` | The selected location needs confirmation or its reference hierarchy is inactive. |
| `missing_trusted_center` | The active confirmed area has no usable trusted center. |
| `private_coordinate_collision` | The chosen public center coincides with the exact private point. Both fields are omitted. |

The advertiser property and authorized listing detail return this diagnosis. A save can succeed with an unresolved approximate point. Treat the status as a visible correction message. The advertiser can select the correct supported area or keep the location private. Administrators can correct reference data with the reviewed import below. This workflow leaves otherwise eligible listings available in public detail and search while withholding the marker.

A confirmed active city or district with a curated center supplies the point. A confirmed active district without its own valid center can use the confirmed active parent city center. An existing district center takes precedence even when it falls outside the bounding box. Governorate centroids are outside this projection. The public listing detail and map expose `public_latitude` and `public_longitude` as decimal strings (for example `"33.51"` and `"36.29"`). Detail omits both fields when unavailable. The map includes only rows with an authorized point in the inclusive box, using south/north for latitude and west/east for longitude. It preserves canonical publication, expiry, availability, organization eligibility, search filters, and `meta.limit` and `meta.truncated`. Convert the strings to numbers before passing coordinates as `[latitude, longitude]` to Leaflet.

## Reference audit and correction

Run `php artisan geography:audit-public-locations` to get counts by reference code and reason, including affected properties, affected publicly eligible listings, and city/district coverage for each Syrian governorate. The report prints counts and catalog codes only.

The built-in [manifest](../resources/geography/public-centers.json) maps the existing Damascus city reference to [GeoNames ID 170654](https://www.geonames.org/170654). GeoNames is available under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). The import rounds coordinates to two decimals. The [geography source manifest](../resources/geography/source-manifest.json) pins the reviewed OpenSyria/OCHA release and the available ADM1 boundary. The reference import marks source-backed Syrian centroids as trusted catalog centers, while the existing manually seeded descendants remain subject to their existing confirmation state until reviewed.

Run `php artisan geography:import-reference` for a dry run, then repeat with `--apply` only after reviewing the counts and source checksums. The import is transactional and preserves legacy UUIDs and codes. It imports 14 governorates, 62 districts, 272 subdistricts and 7,605 released populated places; populated places are conservatively exposed as `locality` unless their source kind explicitly supports a finer level.

For additional areas, download the [GeoNames Syria extract](https://download.geonames.org/export/dump/SY.zip), retain its version and checksum, and record each source feature URL in a reviewed manifest. Match its feature type, Arabic and alternate names, and administrative hierarchy to the catalog reference. Include `code`, `parent_code`, `latitude`, `longitude`, and `source`. Verify each proposed center against the actual city or district. Governorate containment is an extra safeguard, and cannot establish neighborhood identity.

Run `php artisan geography:import-public-centers path/to/manifest.json` for a dry run. After geographic and catalog approval, run the same command with `--apply`. It validates the whole manifest before saving, flags invalid mappings or unsupported/outside governorates, and confirms only the explicitly imported reference rows. Repeating an unchanged import reports no changes. The Damascus manifest can resolve eligible city properties and confirmed district properties in that city. District confirmation follows catalog review. Audit again after import. There is no automatic production import or edit to property visibility, ownership, or private coordinates.

For example, after verifying the catalog has no equivalent locality and obtaining catalog approval, an operator can add a missing Latakia city reference through a reviewed idempotent seeder. Derive `country_id` and `parent_location_type` from the present governorate row. Use the approved Arabic and English catalog labels.

```php
use App\Enums\LocationType;
use App\Models\Location;

$parent = Location::publicReference()->where('code', 'sy-latakia-governorate')->sole();
Location::firstOrCreate(['code' => 'sy-latakia-city'], [
    'country_id' => $parent->country_id,
    'parent_id' => $parent->id,
    'parent_location_type' => $parent->location_type->value,
    'location_type' => LocationType::City->value,
    'name_ar' => 'اللاذقية',
    'name_en' => 'Latakia',
    'is_active' => true,
    'requires_client_confirmation' => true,
]);
```

A matching reviewed manifest row for this specific city is shown below. Confirm the real property belongs in that city before the advertiser selects the new reference. [GeoNames ID 173576](https://www.geonames.org/173576/latakia.html)

```json
[
  {
    "code": "sy-latakia-city",
    "parent_code": "sy-latakia-governorate",
    "latitude": 35.53125,
    "longitude": 35.79088,
    "source": "https://www.geonames.org/173576/latakia.html"
  }
]
```

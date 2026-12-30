# Syrian governorate boundaries

This copy of Syria ADM1, dataset `SYR-ADM1-8384693`, is distributed by geoBoundaries gbOpen under CC BY 3.0 IGO. The credited source is the United Nations Cartographic Section and UN OCHA (2017).

[Original pinned GeoJSON](https://www.geoboundaries.org/data/snapshots/1c423398df24ddf6e730b116567d2181c9782778d0459c3f3b76ca2f9f12b6bc/gbOpen/SYR/ADM1/geoBoundaries-SYR-ADM1.geojson) · [License](https://creativecommons.org/licenses/by/3.0/igo/) · [Dataset metadata](https://www.geoboundaries.org/api/current/gbOpen/SYR/ADM1/)

The application uses this geometry to validate a private coordinate against its location's governorate. District and city boundaries are outside this dataset's coverage. The geometry is independent of the approved approximate-center catalog used by public listings.

## Reference import

The pinned source manifest is [`source-manifest.json`](source-manifest.json). It records the OpenSyria v0.1.5 Syrian release, expected record counts and SHA-256 values, the GeoNames country catalog, and the available ADM1 boundary source.

Validate the import first:

```sh
php artisan geography:import-reference
```

The command is dry-run by default. After reviewing the output and recording the GeoNames retrieval checksum, apply the transaction:

```sh
php artisan geography:import-reference --apply
```

Use `--countries-source` and `--syria-source` to supply reviewed local artifacts. The Syrian import preserves existing Damascus and governorate UUIDs/codes where they already exist, creates the OCHA-aligned governorate → district → subdistrict hierarchy, and imports the released populated-place records as `locality` unless the source explicitly supplies a supported finer kind (`city`, `town`, `village`, or `neighborhood`). It does not invent a finer classification.


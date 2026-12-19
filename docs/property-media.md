# Property media

## Inventory and schema

The existing media table has UUID media, property and project keys. Its required url and type columns support historical images, videos and 360 tours. The application stores these historical references unchanged. They may point to external or separately exposed resources. The new API operates on managed property images only. It never imports or fetches historical URLs. The required legacy url on managed rows contains an internal UUID URN.

Phase 07 adds storage metadata and removal markers to media. uploaded_by references the numeric users.id. A partial unique index allows one active managed cover per property. The listing_media table records per-listing snapshot metadata. Composite foreign keys tie its listing and image to the same property. The expiry and renewal actions retain the property, image rows and file objects. Removing an image withdraws it from every snapshot immediately and retains a database tombstone.

## Storage and upload processing

Use PHP GD with JPEG, PNG and WebP support, EXIF for JPEG orientation, and Fileinfo for MIME inspection. JPEG, PNG and WebP are accepted. Animated upload behavior is limited to the supported static GD decode. Selected dimensions are bounded before decoding and checked against the decoded image. Defaults are 15 active images per property, 5120 KiB per uploaded file, 6000 pixels per side, and 16 million source pixels. The two upload limits are configurable with PROPERTY_MEDIA_MAX_IMAGES and PROPERTY_MEDIA_MAX_KILOBYTES. Legacy property images count toward the quota. Properties already at or above the limit retain their records and need a reviewed legacy migration to free capacity.

The app reads the original orientation and re-encodes the pixels into WebP, with a 1920-pixel maximum display edge at quality 85 and a 400-pixel maximum thumbnail edge at quality 80. The original bytes and embedded metadata are discarded. The exact coordinates, GPS metadata and original filename are absent from public media responses. Visible content such as a road sign or watermark belongs in moderation review.

The property-media disk defaults to storage/app/private/property-media. This root sits outside the public storage symlink and is served only by application controllers. Storage::disk reads and writes relative keys using Flysystem. Database metadata stores the disk and generated paths. Set web server and PHP upload limits, including upload_max_filesize, post_max_size, and max_file_uploads, to support the intended batch size. Allow sufficient PHP memory for a decoded image and two resized outputs. Clients can upload one image per request to reduce peak request size and processing duration.

## Authorization and moderation

Owners and organization managers use PropertyPolicy. Employees need active membership, an assignment on the property, the existing assigned-property permission and an explicit membership grant of organization.properties.manage-assigned-media. AuthorizationSeeder defines the permission with no default employee grant. Run the seeder after deployment. Apply membership permission grants or revocations under the organization lock.

Submission snapshots the image IDs, alt text, cover flag and order while holding the property and listing locks. The review endpoint previews those exact images. Approval publishes the snapshot, and renewal reuses it. Uploading or changing an image after submission affects future submissions. Deleting an image withdraws it even if it is in a submitted or approved snapshot. To publish new images, use an eligible new listing draft under the existing material-change workflow.

Both public variants require the selected listing to pass Listing::publiclyVisible() and the image to belong to that listing's snapshot. If another listing is eligible and authorizes the same image, its own URL still works. Responses use Cache-Control private, no-store and return a fixed image MIME with nosniff. Configure CDN and reverse proxies to honor this policy. A downloaded image or an in-progress transfer cannot be recalled.

## API usage

| Method | Path under /api/v1 |
| --- | --- |
| GET and POST | /advertiser/properties/{property}/media |
| PATCH and DELETE | /advertiser/properties/{property}/media/{media} |
| PUT | /advertiser/properties/{property}/media/{media}/cover |
| PUT | /advertiser/properties/{property}/media/reorder |
| GET | /advertiser/properties/{property}/media/{media}/{variant} |
| GET | /admin/listings/{listing}/media |
| GET | /admin/listings/{listing}/media/{media}/{variant} |
| GET | /listings/{slug}/media/{media}/{variant} |

Obtain a Sanctum session and CSRF cookie for writes. Send Accept: application/json. For multipart upload send image=@photo.jpg or repeated images[] entries. The optional alt_text is applied to each image in the request. Use JSON with alt_text for PATCH. Use JSON with media_ids containing the complete ordered set of current image UUIDs for reorder. Link fields are relative API URLs. The variant is display or thumbnail. See [OpenAPI](openapi-media.json).

## Failure recovery and operations

Authorize before accepting writes, then take organization and property locks in that order. Recheck authorization and count under the lock. A batch writes both variants per image and commits all rows together. Processing or persistence failure rolls back the rows. Compensating deletion removes generated files that have no committed row. If the result cannot be established because the database is unavailable, the scheduled sweep can recover files later. Keep the validation limits in place to bound lock duration and worker memory.

Deletion commits a removal marker first. A post-commit callback removes the two files. Failed deletions leave a tombstone without files_deleted_at and are retried by property-media:clean. The daily scheduler also uses --orphaned to sweep UUID-named generated files older than 24 hours with no matching database metadata. Only run it on the configured private media root. Monitor disk space, cleanup exceptions, and missing objects. Back up the database and storage together. If using more than one app instance, serve all nodes from the same private backing store.

An S3-compatible rollout can use a private Flysystem disk and the same delivery policy. Install the compatible S3 adapter only when needed. Copy and verify both variants before switching disk references, retain old storage during rollout, and grant the app only the bucket permissions required for the media prefix. Keep application streaming or re-evaluate the revocation window before introducing storage-signed URLs.

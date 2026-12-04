# Changelog

All notable changes to `emaia/laravel-mediaman` will be documented in this file. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [3.5.0] — 2026-12-04

Renames the responsive generation toggle to `responsive_images.queued`, so "queue" means a queue name across the config. See [UPGRADING.md](https://github.com/emaia/laravel-mediaman/blob/main/UPGRADING.md#from-v34-to-v35) for the deprecated `MEDIAMAN_RESPONSIVE_QUEUE` variable.

### Added

- `responsive_images.queued` (`MEDIAMAN_RESPONSIVE_QUEUED`) chooses between queued and inline responsive generation.
- `mediaman:doctor` flags the deprecated responsive queue key.

### Deprecated

- `responsive_images.queue` (`MEDIAMAN_RESPONSIVE_QUEUE`) in favor of `responsive_images.queued` (`MEDIAMAN_RESPONSIVE_QUEUED`). It keeps selecting the mode whenever the new key is absent and will be removed in v4.

**Full Changelog**: https://github.com/emaia/laravel-mediaman/compare/v3.4.0...v3.5.0

## [3.4.0] — 2026-12-04

Lets conversion and responsive image jobs run on a dedicated queue, and renames the connection key to match Laravel's vocabulary. See [UPGRADING.md](https://github.com/emaia/laravel-mediaman/blob/main/UPGRADING.md#from-v33-to-v34) for the deprecated `MEDIAMAN_QUEUE` variable.

### Added

- `mediaman.queue_name` (`MEDIAMAN_QUEUE_NAME`) sets the queue that conversion and responsive image jobs are pushed onto, separately from the connection. It defaults to `null`, which keeps the connection's default queue and leaves application `Queue::route()` rules in effect.
- `mediaman.queue_connection` (`MEDIAMAN_QUEUE_CONNECTION`) selects the queue connection for those jobs.
- `mediaman:doctor` reports the configured queue name and flags the deprecated connection key.

### Deprecated

- `mediaman.queue` (`MEDIAMAN_QUEUE`) in favor of `mediaman.queue_connection` (`MEDIAMAN_QUEUE_CONNECTION`). It keeps selecting the connection whenever the new key is empty and will be removed in v4.

### Fixed

- The configuration docs no longer present the connection key as a queue name.

**Full Changelog**: https://github.com/emaia/laravel-mediaman/compare/v3.3.0...v3.4.0

## [3.3.0] — 2026-12-02

Lets `mediaman:clean` and `mediaman:rotate-paths` maintain custom resolver layouts safely, with opt-in resolver capabilities and an in-progress upload guard. See [UPGRADING.md](https://github.com/emaia/laravel-mediaman/blob/main/UPGRADING.md#from-v32-to-v33) for the observable command changes.

### Added

- `RotatesDirectories` resolver capability: `directoryForKey()` resolves a media directory under any `APP_KEY`. `DefaultMediaResolver` implements it and builds `directory()` on top of it.
- `RecognizesMediaDirectories` resolver capability: `mediaDirectoryOf()` lets `mediaman:clean` leave non-media files under a claimed root alone.
- `mediaman:clean --min-age` (default `60` minutes) keeps recently modified orphans, protecting uploads whose database row has not committed yet.

### Changed

- `mediaman:rotate-paths` resolves source and target directories through the bound resolver, so prefixed and nested layouts rotate. It refuses resolvers without `RotatesDirectories`, media whose `directoryForKey()` disagrees with `directory()`, unsafe or overlapping paths, and customized conversion or responsive paths; key-independent layouts are reported as unchanged once their variant paths pass the same check.
- `mediaman:clean` and `mediaman:rotate-paths` read media through the configured model without global scopes, so soft-deleted media keep their files protected and are rotated along with the rest.
- `DefaultMediaResolver::isManagedDirectory()` recognizes UUID and ULID keyed directories.

### Fixed

- `mediaman:clean` reports files it fails to delete and exits with `1` instead of counting them as deleted.
- `mediaman:rotate-paths` no longer reports success after skipping media stored outside the default top-level layout.

**Full Changelog**: https://github.com/emaia/laravel-mediaman/compare/v3.2.1...v3.3.0

## [3.2.1] — 2026-12-02

Stops `mediaman:clean` from deleting valid media nested under a shared root by custom resolvers.

### Fixed

- `mediaman:clean` no longer flags valid media nested under a shared root claimed by `isManagedDirectory()` (such as `tenants/{tenant}/{id}-{hash}`) as orphans. Files are now matched against whole media directories on path-segment boundaries, so `--force` deletes only directories no media owns.
- The tenant resolver examples resolve the directory from persisted media data instead of the request-bound `tenant()` helper, which is unavailable to artisan commands and queued jobs.

**Full Changelog**: https://github.com/emaia/laravel-mediaman/compare/v3.2.0...v3.2.1

## [3.2.0] — 2026-08-19

Adds immutable-safe conversion generation paths with signed manifests, lifecycle coordination, and retention-aware pruning.

### Added

- Conversions can opt into immutable-safe per-conversion ULID paths with `MEDIAMAN_CONVERSION_VERSIONING=generation`, persisted active metadata, independent retention, and in-progress timeout settings.
- Added `mediaman:prune-conversion-generations`, a dry-run-first command for inactive conversion generations.

### Changed

- Conversion completion now follows successful manifest publication, queued `--force` requests preserve force semantics, and versioned skips emit no completion event.
- `mediaman:clear-conversions` now scans all selected media records, including records whose MIME type changed after conversions were created. Legacy skips retain their existing completion-event behavior; versioned skips do not emit completion events.

### Fixed

- Conversion reads remain pinned to persisted active paths and disks after registration/configuration changes; generation, clear, pruning, copy, delete, and path rotation now coordinate around versioned conversion state.
- Conversion writes treat filesystem `false` results as failures, merge manifests through a fresh locked row, and preserve the previous active generation until replacement publication succeeds.
- Invalid conversion manifest signatures now emit warnings and are reported by doctor/stats instead of degrading silently. `ParsesMediaIds` remains as a deprecated compatibility alias while package commands use opaque media keys.

**Full Changelog**: https://github.com/emaia/laravel-mediaman/compare/v3.1.0...v3.2.0

## [3.1.0] — 2026-08-19

Adds immutable-safe responsive generation paths with atomic publication, lifecycle coordination, and retention-aware pruning.

### Added

- Responsive images can opt into immutable-safe generation paths with `MEDIAMAN_RESPONSIVE_VERSIONING=generation`. Every complete generation is written beneath one ULID directory and published through a single locked media save; legacy stable paths remain the default.
- Added `mediaman:prune-responsive-generations`, a dry-run-first command that removes inactive and abandoned ULID generations after retention while protecting active manifests and in-progress work.
- `mediaman:doctor` and `mediaman:stats --responsive` now report generation strategy, retention, timeout, and legacy/versioned manifest coverage.
- Responsive generation returns a structured `ResponsiveGenerationResult` describing no-op, complete, or partial publication outcomes. Hard failures continue to throw so queued retries remain unchanged.

### Changed

- `ResponsiveImagesGenerated` is emitted only after a queued job publishes a manifest; no-op jobs for non-raster or missing source media no longer emit it. The event now exposes the structured result as `$event->result`.
- Responsive and conversion jobs consistently use the connection configured by `mediaman.queue`, regardless of whether dispatch originates from a command, upload, model helper, or channel attachment.
- `mediaman:clear-responsive` scans every selected media record rather than only raster images, allowing stale responsive metadata and retry tombstones to be cleared after a record's MIME type changes.
- `deleteQuietly()` and `forceDeleteQuietly()` now suppress model/package events but still remove physical media files. Hard-delete cleanup and `MediaDeleted` are deferred until an enclosing application transaction commits; rollback preserves both the row and its files.

### Fixed

- Responsive manifest publication now merges into a fresh locked media row instead of allowing stale queued models to overwrite unrelated custom properties.
- Responsive writes now treat a filesystem `false` result as failure and retain the previous active manifest when a versioned replacement cannot be published.
- `Media::copy()` rebuilds responsive paths and URLs for the target media, copies only manifest-published variants, validates storage results, and rolls the target back when attachment or file copying fails.
- Clearing responsive images now unpublishes metadata and increments a generation epoch before storage cleanup, preventing already-running generations from republishing after clear.
- Clear now keeps a retryable tombstone until storage cleanup succeeds; generation refuses publication while clear is active, and pruning claims a generation in the database before deleting it.
- Generate, clear, prune, stats, doctor, and path-rotation flows resolve the configured media model; generation backfills stream records in bounded pages and honor `mediaman.queue`.
- Responsive generation disk history is retained so clear, delete, doctor, and pruning can still discover old generations after multiple disk changes.
- Clear tombstones are signed to their media record, while transactional hard-delete and path-rotation claims prevent stale workers from publishing or moving responsive files during destructive lifecycle operations.
- Clear tombstones accept Laravel's `APP_PREVIOUS_KEYS` key ring during `APP_KEY` rotation, and responsive metadata is validated before path derivation.
- Force-delete coordinates against fresh lifecycle state without firing model update observers; its row lock is released after the database delete and before storage cleanup begins.
- Responsive doctor/stats counts remain database-driven, pruning isolates malformed markers per generation, and dry-run lifecycle commands no longer acquire write claims.

**Full Changelog**: https://github.com/emaia/laravel-mediaman/compare/v3.0.2...v3.1.0

## [3.0.2] — 2026-07-30

Restores a working public-disk default for fresh Laravel installations and keeps queued conversion URLs aligned with their canonical output extension.

### Fixed

- New uploads now default to Laravel's `public` disk, making the documented `storage:link` installation flow produce working `getUrl()` values on standard Laravel 12/13 applications. Explicit disk configuration and the opt-in `null` fallback to `filesystems.default` remain supported.
- Automatic conversions now derive their predicted extension from the source MIME when registry, conversion-name, and existing-file detection do not resolve it. URLs generated before queued conversions exist now match the canonical file eventually written, including `.jfif` uploads encoded as JPEG `.jpg` files.

**Full Changelog**: https://github.com/emaia/laravel-mediaman/compare/v3.0.1...v3.0.2

## [3.0.1] — 2026-06-26

Maintenance patch: documentation sweep and a friendlier dependency story for `MediaUploader::fromUrl()`.

### Changed

- `ext-curl` moved from `require` to `suggest` in `composer.json`. Calling `MediaUploader::fromUrl()` on a system without ext-curl now throws a clear `RuntimeException` listing alternative upload sources, instead of a fatal undefined-constant error. Other sources (`fromRequest`, `fromDisk`, `fromBase64`, `fromStream`, `fromString`) install and run without ext-curl.
- README Core concepts pluralized (`Channels`, `Conversions`); docs table entry renamed from "Models & associations" to **Models & Channels**, with page H1 and cross-refs updated.
- `docs/installation.md` upgrade section collapsed to a pointer to `UPGRADING.md`; requirements table fixed (`1.x–2.x` → `2.x–3.x`); Next steps now includes Conversions and Responsive images.
- `docs/configuration.md` now documents `conversions.disk` and `responsive_images.disk`, and ends with a new **Configuration reference (all keys)** appendix covering every key in `config/mediaman.php`.

### Added

- `UPGRADING.md` gains a "v2.0 – v2.12 catch-up" section with the v2.7 and v2.8 schema additions; the v2.13 LQIP payload note moved into the existing "v2.13 – v2.17 catch-up".

## [3.0.0] — 2026-06-25

Consolidates the API surface accumulated since v2, lands the audit findings from a full security pass, and adds operational tooling so adopters can verify their stack before the first upload.

### MediaResolver consolidation

The v2 trio `PathGenerator` + `UrlGenerator` + `FileNamer` collapsed into a single `MediaResolver` interface. Most customizations touched all three together (changing the directory implies changing the URL), so the indirection added cost without giving you anything back.

```diff
- 'generators' => [
-     'path'       => CustomPathGenerator::class,
-     'url'        => CustomUrlGenerator::class,
-     'file_namer' => CustomFileNamer::class,
- ],
+ 'resolver' => CustomMediaResolver::class,
```

Method names dropped the `get` prefix to match Laravel idiom: `getDirectory` → `directory`, `getUrl` → `url`, etc. `DefaultMediaResolver` preserves v2 behavior bit-for-bit — extend it and override only the methods you actually need.

### Channel-level validation rules

`MediaChannel::acceptsFile()` registers per-channel validators that run at attach time, not upload time. Rules stack with implicit AND, can be named for error reporting, and have access to the owning model when they need it.

```php
$post->addMediaChannel('gallery')
    ->acceptsFile(fn (Media $m) => $m->isOfType(MediaType::IMAGE), 'must-be-image')
    ->acceptsFile(fn (Media $m, Post $p) => $p->getMedia('gallery')->count() < 5, 'max-5');
```

Failure throws `MediaNotAcceptedByChannel` with `$e->channel`, `$e->rule`, and `$e->mediaId` for programmatic handling.

### Per-variant disk for conversions and responsive images

Originals stay on durable cloud storage (S3/GCS); variants land on a hot local disk that the `<picture>` element hits every page view. Real savings for VPS-hosted apps with substantial traffic — S3 egress + GET-request fees disappear from the per-page-view path.

```php
Conversion::register('thumb',   fn ($img) => $img->cover(64, 64));                       // → media's disk
Conversion::register('archive', fn ($img) => $img->scaleDown(4096), disk: 's3-glacier'); // override

// Or globally:
'conversions'       => ['disk' => 'public'],
'responsive_images' => ['disk' => 'public'],
```

Resolution chain for conversions: per-registration override → `mediaman.conversions.disk` → media's own disk. `mediaman:clean` and `mediaman:doctor` probe every disk in use; `MediaResolver::isManagedDirectory()` lets custom resolvers participate in orphan cleanup with their own directory shape.

### HEIC as a responsive format + per-format encode isolation

`MediaFormat::HEIC` joins `responsiveFormats()` and `preferredOrder()`. Each variant encode runs in its own `try`/`catch`, so a driver without HEIC support skips that variant with a `Log::warning` instead of aborting the whole batch.

```php
'formats' => ['avif', 'heic', 'webp', 'jpg'],  // graceful degradation per format per driver
```

Zero-byte encodes (imagick without the libheif HEVC plugin) throw and are isolated by the same mechanism — no more `.heic` files of size 0 landing on disk.

### Per-format responsive quality

`responsive_images.quality` now accepts an array keyed by format. AVIF can run aggressively low (modern encoder, high efficiency); JPG/WebP want the comfortable 80–85 zone.

```php
'quality' => ['avif' => 50, 'webp' => 85, 'jpg' => 80],
```

Missing entries for a lossy format declared in `formats` throw `InvalidArgumentException` at generation time — typos can't silently fall back. Lossless formats (PNG/GIF) don't need an entry. Per-upload override via `withQuality(int|array)`.

### fromStream + fromString

Two new entry points for cases without a `UploadedFile`:

```php
$media = MediaUploader::fromString($pdfBytes, 'invoice.pdf')->upload();
$media = MediaUploader::fromStream($resource, 'video.mp4')->upload();
```

`fromStream` is caller-owns-the-stream — reads through to a temp file but doesn't `fclose()`. Suits PSR-7 detached streams, SFTP wrappers, and content piped from another process.

### URL versioning enum

`mediaman.url.version_query` (bool) replaced by `mediaman.url.versioning` (enum):

```php
'url' => [
    'versioning' => 'timestamp',  // appends ?v={updated_at} to all URLs
    'prefix'     => 'https://cdn.example.com',
],
```

Supports `false` (default) and `'timestamp'`. The legacy key is no longer read — rename is mandatory.

### ConversionFailed event + isolated conversion runs

`ImageManipulator::manipulate()` isolates each conversion in its own `try`/`catch`. Partial-batch failures emit `ConversionCompleted` (successful set) + one `ConversionFailed` per failure. All-failed defers `ConversionFailed` to the queue's `failed()` hook so listeners only act after Laravel exhausts retries — no racing the queue's own retry logic.

```php
Event::listen(function (ConversionFailed $event) {
    // Reached here = queue gave up. Act decisively.
    AuditLog::create([
        'media_id'   => $event->media->id,
        'conversion' => $event->conversion,
        'error'      => $event->exception->getMessage(),
    ]);
});
```

Helper: `$event->reschedule(60)` queues a one-shot retry of just the failed conversion.

### Atomic upload + MediaFileWriteFailed

`MediaUploader::upload()` runs the database row, the file write, and the collection attach in a single `DB::transaction`. If the disk write returns `false` or throws (S3 permission denied, full disk), the row rolls back and any partial file is removed — no orphan row, no orphan file.

```php
try {
    $media = MediaUploader::source($file)->upload();
} catch (MediaFileWriteFailed $e) {
    // $e->disk and $e->path are public readonly
    return back()->withError("Could not write to {$e->disk}.");
}
```

The `media_url` / `media_uri` accessors also route through `getUrl()` now, picking up `url.prefix` and `url.versioning` consistently with everything else.

### Security pass

A 15-commit pass landing the audit findings. Highlights — full list in [UPGRADING.md](UPGRADING.md):

- **SVG uploads disabled by default**. Opt in with `svg.enabled = true` + a sanitizer (`enshrined/svg-sanitize` recommended).
- **`min_file_size` = 1** by default rejects zero-byte uploads (ghost records pointing at empty files).
- **Extension blocklist expanded** from 12 to 24 entries — shell-script + Windows-executable defense-in-depth.
- **`fromUrl` trusts content, not headers** — extension and MIME are sniffed from the downloaded bytes, not the remote `Content-Type`. Closes a path where a malicious server lied about Content-Type to bypass the extension blocklist.
- **`UploadFailed` exception** surfaces PHP-level upload errors (`upload_max_filesize` exceeded, `partial`, `no_tmp_dir`) with the actual cause + the original `UPLOAD_ERR_*` code on `$e->phpUploadErrorCode`. Previously masked as `FileSizeExceeded::belowMinimum(0, 1)` — technically true (0 < 1) but completely wrong about the cause.
- **Pipeline-level safety**: `PerformConversions` and responsive image generation silently skip non-raster media (SVG, PSD, ICO) instead of dispatching guaranteed-to-fail jobs that retry until exhaustion. Includes `Media::scopeRaster()` for upfront filtering.
- **`fromDisk` streamed** via `readStream()` — a 2 GB video on S3 ingests in O(1) memory instead of needing > 2 GB of PHP RAM.
- **`MediaFormat::extensionFromMimeType()`** drops the silent `'jpg'` fallback for unknown MIMEs (returns `?string`). Exotic encoder outputs no longer write garbage bytes with a wrong-but-plausible extension.

### mediaman:doctor: format probe + FFI/SAPI hints

The `Image driver` section now probes every format in `responsive_images.formats` (10×10 encode), runs a real 1×1 PNG encode to catch the Vips-FFI-not-loaded false-positive, and shows the current SAPI + `ffi.enable` when Vips is the driver — with hints that name the actual SAPI and remind operators to verify it under whichever runtime production serves.

Catches the libheif HEVC plugin gap (the #1 onboarding pain after HEIC landed), Vips FFI misconfiguration (CLI works / browser fails), and codec gaps before they hit a real upload.

```bash
php artisan mediaman:doctor
# ...
#   Image driver ............................................
#   Effective ............ ✓ Intervention\Image\Drivers\Vips\Driver
#   Probe ........... ✓ driver encodes a 1×1 test image
#   Probe SAPI .................. · cli (ffi.enable=true)
#   Format probe (avif) ............... ✓ encodes ✓
#   Format probe (heic) ⚠ encoder returned zero bytes — install libheif HEVC encoder plugin
```

### Migrating from v2.18

20 BCs total. Most apps need 1–2 config lines plus an exception catch. See [UPGRADING.md](UPGRADING.md) for the section-by-section migration guide and rationale per change.

**Full Changelog**: https://github.com/emaia/laravel-mediaman/compare/v2.18.0...v3.0.0

## [2.18.0] — 2026-06-20

### Added

- `MediaPrunedFromCollection` event — dispatched by `MediaCollection::enforceMaxItems()` whenever the cap configured via `onlyKeepLatest()` / `singleFile()` causes older media to be detached. Carries `$event->collection` and `$event->detachedMediaIds` so listeners can record an audit entry, notify the owning user, or clean up downstream state. Auto-prune itself is unchanged — the Media records are still only detached, never deleted — the event just makes it observable. See [Collections → Auto-prune oldest](docs/collections.md#auto-prune-oldest).
- `HasMedia::forgetMediaCache(?string $channel = null): self` — public escape hatch to invalidate the in-memory media cache from outside the trait. The cache is cleared automatically by every mutation the trait owns (`attachMedia`, `syncMedia`, `detachMedia`, `setMediaOrder`, `clearMediaChannel`), but callers had no way to react when an external mutation — a queued job on the `sync` driver reusing the same model instance, a raw `DB::table()` insert, a sibling relation refresh — left the cache stale. Passing a channel clears that channel plus the all-channels snapshot (which would otherwise still include the channel's media); passing `null` clears every channel. Returns `$this` so it chains fluently. See [Models → Cache invalidation](docs/models.md#cache-invalidation).

## [2.17.2] — 2026-06-20

### Fixed

- `Casts\Json` no longer emits a PHP 8.3 `E_DEPRECATED` notice when `custom_properties` is `null`. The cast previously called `json_decode($value, true)` directly on the raw column value, and `json_decode(null, ...)` has been deprecated since PHP 8.1. Get and set now short-circuit on `null`, returning `null` in both directions so the column roundtrips cleanly. Apps reporting deprecations (Sentry, strict-mode logs, CI test suites) stop seeing noise on every fresh Media read.
- `Media::getCustomProperty($name, $default)` now accepts any default value type. The `$default` parameter was previously declared as `?string`, so any non-string default — including the array shapes the package itself persists under `image_meta` and `conversion_hashes` — raised a `TypeError` before reaching `Arr::get()`. The signature is now `getCustomProperty(string $name, mixed $default = null): mixed`, matching the actual storage contract.
- `HasMedia::syncMedia` no longer swallows domain and database exceptions. The `catch (Throwable)` block at the end of the method previously logged a warning and returned `null` for **every** failure, hiding `MediaNotAcceptedByCollection`, `QueryException` (deadlocks, constraint violations), and `InvalidArgumentException` behind a no-op result indistinguishable from "nothing to sync". Those three exception types now rethrow so callers can surface validation feedback, retry deadlocks, or fail fast on programmer error. Truly unexpected `Throwable`s keep the existing log-and-return-null behavior — the swallowing was the bug, not the logging. This unblocks the upcoming v3 `acceptsFile()` channel rules, whose `MediaNotAcceptedByChannel` would otherwise be silently absorbed here.
- `HasMedia::getMedia(null)` no longer poisons the `default` channel cache. The cache key was derived as `$channel ?? Media::DEFAULT_CHANNEL`, so `getMedia(null)` (which intentionally returns media across **all** channels) stored its unfiltered result under the `'default'` key. The next call to `getMedia('default')` then hit that cache and returned media from every channel instead of just the default one. The all-channels lookup is now keyed by an internal sentinel string that pivot data can never collide with, and `clearMediaCache($channel)` also invalidates that sentinel so detach/attach side effects do not leave a stale "all channels" snapshot behind.

## [2.17.1] — 2026-06-20

### Fixed

- File deletion is now **soft-delete aware**. The `Media` model's `deleted` observer fires on both soft and force deletes, so a custom `Media` subclass using Laravel's `SoftDeletes` previously had its on-disk directory wiped on a plain `$media->delete()` — leaving the soft-deleted record pointing at missing files and making `restore()` useless. The observer now skips file removal (and the `MediaDeleted` event) on a soft delete, and only deletes the directory on a force delete (`forceDelete()`) or on a model without soft deletes. The base `Media` model has no `SoftDeletes` trait, so its behavior is unchanged. See [Configuration → Custom models](docs/configuration.md#uuid-primary-keys).

## [2.17.0] — 2026-06-19

### Added

- `mediaman:generate-conversions` artisan command — generate (or regenerate) registered conversions for existing media. Required `--conversion=thumb,cover` lists one or more registered names (validated against the `ConversionRegistry`; unknown names short-circuit with a clear error). Optional `--media=1,3,5..10` filters by id (individual values and ranges), `--collection=avatars` filters by collection name. `--force` overwrites existing conversion files (default skips when the file is already on disk). `--queue` dispatches each item as a `PerformConversions` job instead of running synchronously. Confirmation prompt fires when the operation count (`media × conversions`) crosses 100. Output follows the doctor-style layout with summary counters (processed / skipped / failed). See [Commands → Generate conversions](docs/commands.md#generate-conversions).
- `mediaman:clear-conversions` artisan command — parity with `clear-responsive` for conversion files. Uses the same `--conversion` (required), `--media` (with range support), `--collection`, and `--force` flags. Deletes conversion directories from disk; no DB metadata to reset since conversions are filesystem-only. See [Commands → Clear conversions](docs/commands.md#clear-conversions).
- `mediaman:stats` artisan command — consolidated statistics command replacing the previous `mediaman:responsive-stats`. Without flags: media inventory (records, total size, image count), registered conversion names, and responsive coverage with config summary. `--responsive` shows the detailed responsive breakdown (total/with/without coverage, per-format configuration). `--conversions` shows each registered conversion with its detected output format. See [Commands → Stats](docs/commands.md#stats-consolidated).

### Fixed

- Performance regression in `MediaUploader::readImageMeta()` introduced in v2.13.0: every image upload unconditionally performed a full `ImageManager::decode()` + `resize(1,1)` to extract width, height, and dominant color. The `resize(1,1)` averages all pixels and is especially expensive for large images (banners, covers). Width and height are now extracted via PHP's native `getimagesize()` (header-only, sub-millisecond), and the expensive dominant-color decode runs only when `mediaman.placeholder.enabled` is `true`. Seeders and batch uploads return to v2.12.0 performance levels without losing any functionality.
- `UrlGuardTest` DNS-dependent tests now skip gracefully when `localhost.localdomain` does not resolve in the test environment (containers, CI).
- Pre-existing phpstan error in `Media::getTemporaryUrl()` resolved — removed redundant `method_exists()` guard in favor of direct `providesTemporaryUrls()` call.

### Changed

- `mediaman:generate-responsive` now uses the doctor-style output layout (section headers + `twoColumnDetail` rows). `--media` accepts ranges (`1..10`) and mixed lists (`1,3..5`), matching `generate-conversions`. `--queue` is now an explicit flag — passing it dispatches as queued jobs, omitting it processes inline. The previous fallthrough to `mediaman.responsive_images.queue` config is removed. Per-item log lines replaced by a summary (processed / failed). **BC note:** invocations that relied on the config default (typically `queue=true`) for queueing must now pass `--queue` explicitly; conversely, scripts that used `--queue=false` to force inline must drop the value (the flag is now boolean: present = queue, absent = inline). See [Commands → Generate responsive](docs/commands.md#generate-responsive).
- `mediaman:clear-responsive` now uses `--force` to skip the confirmation prompt instead of the previous `--confirm` flag (which sat inverted to Laravel's convention). Output migrated to doctor-style layout with summary counters. `--media` now accepts ranges (`1..10`) and mixed lists (`1,3..5`), matching `generate-conversions`/`generate-responsive`/`clear-conversions`. **BC note:** scripts passing `--confirm` must switch to `--force`.
- Console command class names dropped the redundant `Mediaman` prefix: `MediamanCleanCommand` → `CleanCommand`, `MediamanDoctorCommand` → `DoctorCommand`, `MediamanPublishCommand` → `PublishCommand`, `MediamanPublishConfigCommand` → `PublishConfigCommand`, `MediamanPublishMigrationCommand` → `PublishMigrationCommand`, `MediamanRotatePathsCommand` → `RotatePathsCommand`. The CLI signatures (`mediaman:clean`, `mediaman:doctor`, …) are unchanged. **BC note:** code that references these class names by FQCN (e.g. `app(MediamanCleanCommand::class)` or `extends MediamanCleanCommand`) must update.

### Removed

- The 5 predefined `responsive-*` conversions registered automatically by `ResponsiveConversions::register()` (`responsive`, `responsive-optimized`, `responsive-custom`, `responsive-webp`, `responsive-hq`), the `ResponsiveConversion` wrapper class, and the `mediaman.responsive_images.predefined_conversions` config block. These names were never documented anywhere in `docs/*` and were **non-functional** in practice: `ImageManipulator::manipulate()` does not branch on `ResponsiveConversion` instances, so calling any of them via `performConversions(...)` or `PerformConversions::dispatch(...)` silently produced no output and triggered no responsive variant generation. Use `MediaUploader::generateResponsive()->withBreakpoints()->withFormats()->withQuality()` at upload time or `$media->generateResponsiveImages($options)` on existing media — the documented, idiomatic, and actually-functional paths.
- `mediaman:responsive-stats` — replaced by the consolidated `mediaman:stats` command. Use `mediaman:stats --responsive` for the same detailed breakdown. **BC note:** scripts calling `responsive-stats` must switch to `stats --responsive`.

## [2.16.0] — 2026-06-18

### Added

- `mediaman:doctor` artisan command — read-only health check of the MediaMan pipeline (schema migrations, default disk write/read/delete probe, public symlink verification, effective image driver, queue connection + auto-generate consistency, registered conversions count, media inventory with total bytes and responsive coverage). Useful as a smoke test after deployment, after `APP_KEY` rotation, or while debugging "URL returns 404 but the record exists" issues. The symlink check matches `filesystems.links` entries against the disk's `root` and confirms each link path exists and points correctly — catches the classic post-install "I forgot to run `storage:link`" trap. Never mutates state. Exit code is `1` only on errors (schema missing, disk inaccessible, driver constructor fails, link path squatted by a real file); warnings (missing symlink, auto_generate without worker) keep exit code at `0`. See [Commands → Doctor (health check)](docs/commands.md#doctor-health-check).

## [2.15.0] — 2026-06-18

### Added

- Support for the `vips` driver from Intervention Image 4. Auto-detection now prefers `vips` → `imagick` → `gd` (previously `imagick` → `gd`); set `MEDIAMAN_DRIVER=vips` explicitly to force it. The driver lives in a separate Composer package — install `intervention/image-driver-vips` and make sure `ext-vips` is loaded. Listed under `suggest` in `composer.json` so consumers see it without it being a hard dependency. Auto-detect runs a runtime probe (`new VipsDriver`) in addition to the extension/package checks so a misconfigured libvips (driver throws `MissingDependencyException`) falls through to imagick/gd gracefully; an explicit `MEDIAMAN_DRIVER=vips` still bubbles the error.

## [2.14.0] — 2026-06-18

### Added

- **Two lightweight `PlaceholderGenerator` implementations** alongside the default `BlurredSvgPlaceholder`:
  - `DominantColorPlaceholder` — single area-weighted average color wrapped in a flat-fill SVG. ~150 bytes regardless of source size. Pure ASCII. Ideal for galleries, bandwidth-sensitive contexts, and CSS skeletons.
  - `GeometricBlurPlaceholder` — N×N color grid (default 4×4) sampled from the source, rendered as `<rect>`s under an `feGaussianBlur` filter. ~2 KB at grid=4 (regardless of source size); grid=8 (~6–8 KB) trades size for visual richness. Pure ASCII, CSP-friendly. Two new config knobs under their own sub-block: `mediaman.placeholder.geometric_blur.{grid_size, blur_std_deviation}`.
  - See [Responsive images → Choosing a placeholder generator](docs/responsive-images.md#choosing-a-placeholder-generator) for the trade-off table.

## [2.13.0] — 2026-06-18

### Added

- **Pluggable LQIP via `Emaia\MediaMan\Placeholders\PlaceholderGenerator`.** Swap via `mediaman.placeholder.generator` or rebind the interface (mirrors the v2.9 generators pattern). Default implementation `BlurredSvgPlaceholder` wraps a tiny blurred JPEG inside an SVG with the original `viewBox` and returns a percent-encoded `data:image/svg+xml,…` URI (~16% smaller than the equivalent base64 wrapper, readable in DevTools).
- Image meta (`width`, `height`, `dominant_color`) is now persisted in `custom_properties.image_meta` for every image upload in a single decode pass, independent of the placeholder feature. The struct was previously named `dimensions` and held only width/height.
- `Media::getPlaceholderColor(): ?string` — hex CSS color sampled at upload (average of the source). ~10 bytes, ideal as a `background-color` skeleton anywhere the LQIP data URI is too heavy: email, SSR, JSON APIs, container backgrounds. Composes naturally with `getPictureHtml()` for a three-stage progressive paint (color → SVG LQIP → responsive image).
- `Media::getUrlOrPlaceholder($conversion)` — single-URL helper for non-srcset contexts (email HTML, JSON payloads, OG/Twitter tags, CSS `background-image`). Returns the conversion URL when the file exists, the LQIP data URI as fallback, and finally the original URL.

### Changed

- `getPictureHtml()` always emits a `<picture>` wrapper, even when no responsive variants exist (`<picture><img></picture>`). Previously the method silently fell through to `getSimpleImgHtml()` and returned a bare `<img>` in that case — and also when only a single responsive format was configured (the default `formats=['webp']`), which left the rendered output without a `<picture>` despite the variants being there. Markup shape is now consistent across all states.
- `<source>` elements now cover **every** responsive format. Previously the last format was reserved for the inner `<img>` srcset, which mis-categorised single-format setups (e.g. WebP variants attached to a JPEG original) by mixing formats inside `<img srcset>`. The `<img>` always points at the original file now, with its native width as a single `srcset` candidate.
- `getSrcset()` filters out responsive entries with empty URL or zero width before assembling the string — degenerate data no longer surfaces as malformed `<source>` tags.
- **LQIP payload is an SVG wrapper instead of a raw JPEG.** The SVG `viewBox` pins the aspect ratio before any pixel data arrives, eliminating CLS, working inside `<picture>` (every `<source srcset>` now carries the placeholder), and removing the previous CSP friction from inline `style="background-image:…"` injection.
- `getPictureHtml()` and `getSimpleImgHtml()` always populate `width` and `height` on the `<img>` (from `custom_properties.image_meta`), not only with `sizes='auto'` — CLS is fixed even when LQIP is off. The `sizes='auto'` branch no longer overrides `width`/`height` with the smallest responsive variant.
- `decoding="async"` is now set by default on the rendered `<img>`. Override per call with `['decoding' => 'sync']`. `loading="lazy"` is **not** defaulted (it hurts LCP on above-the-fold images); opt in per call where appropriate.
- `getImageWidth()` / `getImageHeight()` read from `custom_properties.image_meta` first, then fall back to responsive variants, then lazy-decode.
- `Media::PROPERTY_DIMENSIONS` constant renamed to `Media::PROPERTY_IMAGE_META` (and the underlying key `dimensions` → `image_meta`) to make room for the additional fields. Pre-v2.13 records keep working — the lazy fallback re-populates the new key on first read.
- Placeholder config keys for the default generator moved to a `blurred_svg` sub-block: `mediaman.placeholder.{width, blur, quality}` → `mediaman.placeholder.blurred_svg.{width, blur, quality}`. Per-generator knobs are now scoped to their own namespace — swapping `generator` to a different implementation no longer silently reuses or ignores unrelated keys.
- `PlaceholderGenerator` service-container bind resolves the configured class lazily via a closure (instead of capturing the FQCN at register time). Apps and tests can swap the implementation via `Config::set('mediaman.placeholder.generator', …)` without having to call `app()->instance()` to force a rebind.

### Removed

- Inline `style="background-image:url('data:image/jpeg;…')"` injection in `getPictureHtml()` / `getSimpleImgHtml()`.

### Notes

- `getSimpleImgHtml()` is unchanged and remains the explicit escape hatch when callers need a bare `<img>` (email templates, etc.).

### Upgrading

Media uploaded with v2.11 / v2.12 still hold the old JPEG payload in `custom_properties.placeholder`. Re-upload affected media to refresh; non-refreshed records keep rendering the JPEG inline as a degraded fallback.

## [2.12.0] — 2026-06-17

### Added

- `mediaman:rotate-paths` artisan command — renames the on-disk media directories after an `APP_KEY` rotation. Iterates `Media` records, computes the path under the previous key vs the current key, and physically moves files when they differ. Dry-run by default; `--force` applies the moves; `--disk` and `--media` scope the operation; idempotent across re-runs. See [Security → APP_KEY rotation](docs/security.md#app_key-rotation) and [Commands → Rotate media paths after APP_KEY rotation](docs/commands.md#rotate-media-paths-after-app_key-rotation).

## [2.11.0] — 2026-06-17

### Changed

- `mediaman.driver` default is now `null` and **auto-detected** at boot — `imagick` when ext-imagick is loaded, `gd` otherwise. Previously hardcoded to `imagick`, which threw `InvalidArgumentException` at runtime on servers without ext-imagick. Existing installations that set `MEDIAMAN_DRIVER` explicitly are unaffected.
- `mediaman.disk` default is now `null` and **falls back to** `config('filesystems.default')`. Previously hardcoded to `'public'`. Existing installations that set the value explicitly are unaffected; in practice Laravel's default disk is also `'public'` in fresh apps, so behavior matches for the common case.

### Tooling

- CI now runs `phpstan` and `pint --test` jobs in parallel with the test matrix. Previously only pest ran on PRs.
- New `.github/workflows/release.yml` creates a GitHub Release automatically when a `v*` tag is pushed, extracting the matching section from `CHANGELOG.md`. The manual `gh release create --notes-file …` step is no longer needed.
- New `.github/PULL_REQUEST_TEMPLATE.md` prompts contributors to update the CHANGELOG and relevant docs.

### Added

- **LQIP placeholder is now a native (opt-in) feature.** Enable via `MEDIAMAN_PLACEHOLDER_ENABLED=true` to have image uploads generate a tiny blurred JPEG (~2 KB) stored as a base64 data URI in `custom_properties.placeholder`. New methods on `Media`:
  - `getPlaceholder(): ?string` — returns the data URI or null
  - `getUrlOrPlaceholder(string $conversion = ''): string` — returns conversion URL when the file exists, falls back to placeholder, then to the original URL. Useful right after upload when queued conversions have not run yet.
  - `getPictureHtml()` and `getSimpleImgHtml()` automatically inject the placeholder as a CSS background-image on the inner `<img>`. Opt out per call with `['placeholder' => false]`. Silent when no placeholder exists.
  - Configurable via `mediaman.placeholder` (enabled, width, blur, quality). Default off, matching the package convention of opt-in feature toggles (mirrors `responsive_images.auto_generate`). Only fires for `image/*` uploads; failures fall back to `null` without breaking the upload.
- `docs/recipes.md` — seven pluggable patterns for needs that MediaMan deliberately doesn't ship (image optimization, PDF/video thumbnails, SVG rasterization, ZIP downloads, multi-file uploads, string/stream uploads). Each recipe consumes the package's events + `custom_properties` + `PathGenerator` to slot cleanly into the existing pipeline.

## [2.10.0] — 2026-06-17

### Added

- `mediaman:publish` artisan command — publishes config and migration in one step. Individual `mediaman:publish-config` and `mediaman:publish-migration` remain for selective use.
- `MediaUploader::fromRequest($key = 'file', ?$request = null)` — convenience entry point for the most common case (pull a single file from the current HTTP request). The request is resolved from the container when not passed. Throws `InvalidArgumentException` when the field is missing or contains a multi-file array.

### Changed

- Split `README.md` into 12 topic-focused files under `docs/`. README is now a short index aligned with the package's core concepts.
- Reorganized `config/mediaman.php` into four labeled sections (essentials, validation/security defaults, per-feature configuration, customization) to mirror the doc layout. Existing published configs are not affected.
- Added per-file tables of contents to every `docs/*.md` page.

### Added (docs)

- `CHANGELOG.md` backfilled with entries for v2.2.0 → v2.9.0.
- `docs/api.md` — public API reference by class/trait.

## [2.9.0] — 2026-06-17

### Added

- **Pluggable `PathGenerator`, `UrlGenerator`, and `FileNamer`** interfaces under `Emaia\MediaMan\Generators` with bit-for-bit default implementations.
- `config('mediaman.generators.*')` to swap implementations; container singletons.
- `config('mediaman.url.prefix')` — CDN/origin prefix prepended to all generated URLs. Handles absolute storage URLs (S3-style) by stripping scheme+host before prefixing.
- `config('mediaman.url.version_query')` — append `?v={updated_at}` for cache busting.
- `FileNamer::getConversionFileName` and `getResponsiveFileName` wired into `Media`, `ImageManipulator`, and `ResponsiveImageGenerator` for full pluggability.

### Notes

- Temporary signed URLs are not prefixed or version-tagged (signatures cover expiration).

## [2.8.0] — 2026-06-17

### Added

- **Ordering** via `order_column` on `mediaman_mediables`.
  - `HasMedia::attachMedia($media, $channel, $conversions, ?int $order = null)` — optional position; auto-assigns `max(order_column)+1` when null.
  - `HasMedia::syncMedia(..., ?int $startOrder = null)` — replaces previous `bool $preserveOrder`.
  - `HasMedia::setMediaOrder(array $ids, $channel)` — batch reorder in a DB transaction. Throws `InvalidArgumentException` if any id isn't attached in the channel.
  - `media()` / `getMedia()` order by `order_column` with NULLS LAST semantics (cross-DB).
- **Channel fallbacks** via `MediaChannel::useFallbackUrl()` / `useFallbackPath()` with per-conversion overrides.
- **`Media::copy($target, $channel)`** — clones record + primary file + conversions + responsive variants; rolls back the DB record if any file copy fails. Cross-disk copies stream.
- **`Media::attachTo($target, $channel)`** — re-attach without touching disk (chainable).
- New exception `Emaia\MediaMan\Exceptions\InvalidCopyTarget`.

### Changed

- `HasMedia::addMediaChannel()` widened from `protected` to `public` for ad-hoc channel configuration.

### Breaking

- `HasMedia::syncMedia` 5th parameter changed type/name (`bool $preserveOrder` → `?int $startOrder`).
- `media()` / `getMedia()` now order results; code relying on insertion order may see different orderings.
- Existing installations must add `order_column` to `mediaman_mediables` via a custom migration before upgrading.

## [2.7.0] — 2026-06-17

### Added

- **Collection validation & auto-prune** via fluent setters on `MediaCollection`:
  - `singleFile()`, `onlyKeepLatest($n)`, `acceptsMimeTypes([...])`.
  - `validateMedia()` enforces MIME whitelist (supports wildcards like `image/*`); throws `MediaNotAcceptedByCollection`.
  - `enforceMaxItems()` auto-detaches oldest media when count exceeds `max_items` (Media records are never deleted).
- Validation and prune fire on **both** upload and direct attach paths.
- New columns on `mediaman_collections`: `max_items`, `allowed_mime_types`, `fallback_url`, `fallback_path`.

### Fixed

- `Media::collections()` had its `BelongsToMany` foreign/related pivot keys swapped — `$media->collections` now correctly returns the collections the media belongs to.

### Breaking

- Fresh installs get the new columns automatically via the updated `create_mediaman_tables` stub. Existing v2.6.0 installations must add columns via a custom migration before upgrading.

## [2.6.0] — 2026-06-16

### Added

- `Media::toResponse()` / `toInlineResponse()` (StreamedResponse for download / inline display).
- `Media::getStream()` returning a read stream resource (caller closes).
- `Media::getTemporaryUrl($expiration, $conversion)` with `providesTemporaryUrls()` capability detection; throws `TemporaryUrlNotSupported` on unsupported drivers.
- `Media::mailAttachment()` and `Media implements Attachable` — pass `$media` directly to `$mailable->attach()`.
- Complete `HasMedia::getLastMedia*` API mirroring `getFirstMedia*`.
- `temporary_url.default_lifetime_minutes` config (default 5).
- `TemporaryUrlNotSupported` exception.

### Changed

- README backfills a `Security` section covering extension blocking, SSRF guard, and `mediaman:clean`.

## [2.5.0] — 2026-06-16

### Added

- **Multi-source uploads** on `MediaUploader`:
  - `fromDisk(string $path, string $disk)` — preserves the source file on the original disk.
  - `fromBase64(string $data, string $filename, ?string $name)` — pre-decode size check (`base64.max_size_bytes`, default 50 MB).
  - `fromUrl(string $url)` — SSRF validation + `CURLOPT_RESOLVE` pinning to mitigate DNS rebinding.
- `Downloader` interface + `HttpDownloader` (Laravel HTTP client) — bindable in container for testing.
- Defense layers for `fromUrl`: HEAD `Content-Length` pre-check + in-stream size guard + post-download verification.
- `InvalidBase64Data` exception.

### Notes

- `fromUrl()` requires **ext-curl** (declared in `composer.json`).
- Uses the `url_sources` config block introduced in 2.3.0.

## [2.4.0] — 2026-06-16

### Added

- `mediaman:clean` artisan command — detect orphan files on disk and Media records with missing files.
  - Dry-run by default; `--force` deletes orphan files.
  - DB records are never auto-deleted (cascade safety).
  - `--disk` option scopes the scan.

## [2.3.0] — 2026-06-16

### Added

- **SSRF `UrlGuard`** under `Emaia\MediaMan\Support` — validates remote URLs before fetching.
  - Scheme allowlist (`http`, `https`).
  - IPv4 blocks: `0/8`, `10/8`, `127/8`, `169.254/16` (AWS/GCP metadata), `172.16/12`, `192.168/16`, `255.255.255.255`.
  - IPv6 blocks: `::`, `::1`, `fc00::/7`, `fe80::/10`, `::ffff:x.x.x.x`, `2002::/16`, `2001::/32`.
  - DNS resolution checks A and AAAA records.
- `url_sources` config block: `allow_private_hosts`, `timeout_seconds`, `max_size_bytes`, `verify_ssl`, `user_agent`.
- `UrlNotAllowed` exception.

### Notes

- Standalone utility in 2.3.0 — wired into uploads in 2.5.0.

## [2.2.0] — 2026-06-16

### Added

- **Block dangerous file extensions** on upload by default: `php`, `phtml`, `phar`, `shtml`, `htaccess`, `cgi`, `pl`, `asp`, `aspx`, `jsp`, `jspx`.
- `block_disallowed_extensions` and `disallowed_extensions` config options.
- `DisallowedExtension` exception.

### Notes

- The check runs against the **sanitized** filename so double-extension attacks like `legit.php.jpg` are defused before validation.

### Breaking

- Uploads with disallowed extensions now throw `DisallowedExtension`. Set `mediaman.block_disallowed_extensions = false` to restore previous behavior.

---

For releases v2.1.0 and earlier, see the [GitHub Releases page](https://github.com/emaia/laravel-mediaman/releases).

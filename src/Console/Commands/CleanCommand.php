<?php

namespace Emaia\MediaMan\Console\Commands;

use Emaia\MediaMan\ConversionRegistry;
use Emaia\MediaMan\Models\Media;
use Emaia\MediaMan\Resolvers\MediaResolver;
use Emaia\MediaMan\Resolvers\RecognizesMediaDirectories;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

class CleanCommand extends Command
{
    protected $signature = 'mediaman:clean
                            {--force : Actually delete orphaned files on disk (DB records are never auto-deleted)}
                            {--disk= : Specific disk to scan (when omitted, all used disks are scanned)}
                            {--min-age=60 : Keep orphaned files modified within this many minutes (protects uploads still in progress)}';

    protected $description = 'Detect orphaned files on disk and records with missing files.
Orphan detection works on whole media directories — stale conversion
or responsive files within a valid media directory are not flagged.';

    public function handle(): int
    {
        $minAge = $this->option('min-age');
        $minAge = is_int($minAge) ? (string) $minAge : $minAge;

        if (! is_string($minAge) || ! ctype_digit($minAge)) {
            $this->error('--min-age must be a non-negative whole number of minutes.');

            return self::FAILURE;
        }

        $minAge = (int) $minAge;
        $dryRun = ! $this->option('force');

        $disksToScan = $this->resolveDisksToScan();

        if (empty($disksToScan)) {
            $this->info('No disks to scan.');

            return self::SUCCESS;
        }

        $this->info($dryRun ? 'Dry run — no files will be deleted. Run with --force to apply.' : 'Force mode — orphaned files will be deleted.');
        $this->newLine();

        $resolver = app(MediaResolver::class);
        $recentSince = now()->subMinutes($minAge)->getTimestamp();

        // Build known directories from every Media record, regardless of disk.
        // A conversion-only disk carries files for media whose primary disk is
        // elsewhere — those directories are valid and must not be flagged.
        $knownDirs = [];
        $mediaByDisk = [];

        foreach ($this->mediaQuery()->lazy(500) as $media) {
            $knownDirs[trim($media->getDirectory(), '/')] = true;
            $mediaByDisk[$media->disk][] = [
                'key' => $media->getKey(),
                'name' => $media->name,
                'path' => $media->getPath(),
            ];
        }

        $totalOrphaned = 0;
        $totalReverse = 0;
        $totalDeleted = 0;
        $exitCode = self::SUCCESS;

        foreach ($disksToScan as $diskName) {
            $this->info("Disk: $diskName");

            try {
                $filesystem = Storage::disk($diskName);
            } catch (InvalidArgumentException $e) {
                $this->error("  Disk [$diskName] is not defined in the filesystems configuration.");
                $exitCode = self::FAILURE;

                continue;
            }

            $orphanedFiles = [];

            foreach ($filesystem->allFiles() as $file) {
                if ($this->isOrphan($file, $resolver, $knownDirs)) {
                    $orphanedFiles[] = $file;
                }
            }

            // Reverse orphans are only meaningful for media whose primary file
            // lives on this disk; conversion files on other disks are not checked.
            $mediaOnThisDisk = $mediaByDisk[$diskName] ?? [];
            $reverseOrphans = array_filter(
                $mediaOnThisDisk,
                fn (array $media) => ! $filesystem->exists($media['path']),
            );

            $this->info('  Media records whose primary disk is here: '.count($mediaOnThisDisk));

            $orphanedCount = count($orphanedFiles);
            $totalOrphaned += $orphanedCount;

            if ($orphanedCount === 0) {
                $this->info('  No orphaned files found.');
            } else {
                $this->warn("  Found $orphanedCount orphaned file(s):");

                $recentFiles = [];

                foreach ($orphanedFiles as $file) {
                    if ($minAge > 0 && $this->isRecent($filesystem, $file, $recentSince)) {
                        $recentFiles[$file] = true;
                        $this->line("    <fg=red>FILE</> $file <fg=gray>(modified in the last $minAge minute(s), kept)</>");
                    } else {
                        $this->line("    <fg=red>FILE</> $file");
                    }
                }

                $recentCount = count($recentFiles);

                if (! $dryRun) {
                    $deleted = 0;

                    foreach ($orphanedFiles as $file) {
                        if (isset($recentFiles[$file])) {
                            continue;
                        }

                        if ($this->deleteFile($filesystem, $file)) {
                            $deleted++;
                        } else {
                            $exitCode = self::FAILURE;
                        }
                    }

                    $totalDeleted += $deleted;
                    $this->info("  Deleted $deleted orphaned file(s).");

                    if ($recentCount > 0) {
                        $this->comment("  Kept $recentCount orphaned file(s) modified in the last $minAge minute(s); re-run later or lower --min-age.");
                    }
                } else {
                    $this->comment('  Run with --force to delete orphaned files.');

                    if ($recentCount > 0) {
                        $this->comment("  --force would keep $recentCount orphaned file(s) modified in the last $minAge minute(s).");
                    }
                }
            }

            $reverseCount = count($reverseOrphans);
            $totalReverse += $reverseCount;

            if ($reverseCount === 0) {
                $this->info('  No reverse orphans found.');
            } else {
                $this->warn("  Found $reverseCount record(s) with missing files:");

                foreach ($reverseOrphans as $media) {
                    $this->line("    <fg=yellow>ID {$media['key']}</> \"{$media['name']}\" → {$media['path']}");
                }

                $this->comment('  These records reference files that do not exist on disk.');
                $this->comment('  Review manually and delete the records if the files are truly lost.');
            }

            $this->newLine();
        }

        $this->info(sprintf(
            'Summary: %d orphaned file(s) across %d disk(s), %d reverse orphan(s).',
            $totalOrphaned,
            count($disksToScan),
            $totalReverse
        ));

        if (! $dryRun && $totalDeleted > 0) {
            $this->info("Deleted $totalDeleted file(s) total.");
        }

        return $exitCode;
    }

    /**
     * Query every media record without global scopes, so soft-deleted media and
     * records hidden by app scopes (tenancy, visibility) still protect their files.
     *
     * @return Builder<Media>
     */
    protected function mediaQuery(): Builder
    {
        $modelClass = config('mediaman.models.media', Media::class);

        return (new $modelClass)->newQueryWithoutScopes();
    }

    /**
     * Flag a file that sits under a root the resolver claims but inside no known
     * media directory. Foreign files (.gitignore, other apps) are never flagged.
     *
     * @param  array<string, true>  $knownDirs
     */
    protected function isOrphan(string $file, MediaResolver $resolver, array $knownDirs): bool
    {
        if (! $resolver->isManagedDirectory(explode('/', $file)[0])) {
            return false;
        }

        if ($resolver instanceof RecognizesMediaDirectories) {
            $directory = $resolver->mediaDirectoryOf($file);

            if ($directory === null || ! $this->contains(trim($directory, '/'), $file)) {
                return false;
            }
        }

        return ! $this->isWithinKnownDirectory($file, $knownDirs);
    }

    /**
     * Match every ancestor of the file against the known directories, so a media
     * nested under a shared root (`tenants/acme/{id}-{hash}`) protects its own
     * files without protecting its siblings or the shared root itself.
     *
     * @param  array<string, true>  $knownDirs
     */
    protected function isWithinKnownDirectory(string $file, array $knownDirs): bool
    {
        // A media stored at the disk root could own any managed file; keep them all rather than guess.
        if (isset($knownDirs[''])) {
            return true;
        }

        $ancestor = '';

        foreach (array_slice(explode('/', $file), 0, -1) as $segment) {
            $ancestor = $ancestor === '' ? $segment : $ancestor.'/'.$segment;

            if (isset($knownDirs[$ancestor])) {
                return true;
            }
        }

        return false;
    }

    protected function contains(string $directory, string $file): bool
    {
        return $directory !== '' && str_starts_with($file, $directory.'/');
    }

    /** Treat an unreadable modification time as recent, so an unknown age never leads to deletion. */
    protected function isRecent(Filesystem $filesystem, string $file, int $recentSince): bool
    {
        try {
            return $filesystem->lastModified($file) > $recentSince;
        } catch (Throwable) {
            return true;
        }
    }

    protected function deleteFile(Filesystem $filesystem, string $file): bool
    {
        try {
            $deleted = $filesystem->delete($file);
        } catch (Throwable $e) {
            $this->error("    Failed to delete [$file]: {$e->getMessage()}");

            return false;
        }

        if (! $deleted) {
            $this->error("    Failed to delete [$file].");
        }

        return $deleted;
    }

    /**
     * Resolve which disks to scan: the `--disk` override when set, or the union
     * of every disk referenced by a Media record, every disk explicitly registered
     * for a conversion, and the config-level defaults for conversions and
     * responsive variants. Returns an empty list when no media exists yet.
     *
     * @return string[]
     */
    protected function resolveDisksToScan(): array
    {
        if ($disk = $this->option('disk')) {
            return [$disk];
        }

        $disks = $this->mediaQuery()->distinct()->pluck('disk')->all();

        if (empty($disks)) {
            return [];
        }

        $extra = array_filter([
            ...app(ConversionRegistry::class)->disks(),
            config('mediaman.conversions.disk'),
            config('mediaman.responsive_images.disk'),
        ]);

        return array_values(array_unique(array_merge($disks, $extra)));
    }
}

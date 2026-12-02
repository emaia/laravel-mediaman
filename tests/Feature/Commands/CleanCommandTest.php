<?php

use Emaia\MediaMan\ConversionRegistry;
use Emaia\MediaMan\MediaUploader;
use Emaia\MediaMan\Models\Media;
use Emaia\MediaMan\Resolvers\DefaultMediaResolver;
use Emaia\MediaMan\Resolvers\MediaResolver;
use Emaia\MediaMan\Resolvers\RecognizesMediaDirectories;
use Emaia\MediaMan\Tests\Models\SoftDeletingMedia;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

it('reports no orphans when everything is clean', function () {
    $file = UploadedFile::fake()->image('photo.jpg');
    MediaUploader::source($file)->upload();

    $this->artisan('mediaman:clean')
        ->expectsOutputToContain('Media records whose primary disk is here: 1')
        ->expectsOutputToContain('No orphaned files found')
        ->expectsOutputToContain('No reverse orphans found')
        ->assertExitCode(0);
});

it('reports nothing to scan when no media exists', function () {
    $this->artisan('mediaman:clean', ['--force' => true])
        ->expectsOutputToContain('No disks to scan.')
        ->assertExitCode(0);
});

it('detects orphaned files on disk without a media record', function () {
    Storage::fake('orphan-disk');
    $orphan = '999-'.str_repeat('a', 32);
    Storage::disk('orphan-disk')->put("{$orphan}/orphan.txt", 'orphan content');

    $this->artisan('mediaman:clean', ['--disk' => 'orphan-disk'])
        ->expectsOutputToContain('Found 1 orphaned file(s)')
        ->expectsOutputToContain("{$orphan}/orphan.txt")
        ->assertExitCode(0);
});

it('does not delete orphaned files in dry run mode', function () {
    Storage::fake('dry-run-disk');
    $orphan = '999-'.str_repeat('a', 32);
    Storage::disk('dry-run-disk')->put("{$orphan}/evil.php", 'bad content');

    $this->artisan('mediaman:clean', ['--disk' => 'dry-run-disk'])
        ->expectsOutputToContain('Run with --force to delete orphaned files.')
        ->assertExitCode(0);

    expect(Storage::disk('dry-run-disk')->exists("{$orphan}/evil.php"))->toBeTrue();
});

it('deletes orphaned files with --force flag', function () {
    Storage::fake('force-disk');
    $orphan = '999-'.str_repeat('a', 32);
    Storage::disk('force-disk')->put("{$orphan}/evil.php", 'bad content');

    $this->artisan('mediaman:clean', ['--disk' => 'force-disk', '--force' => true, '--min-age' => 0])
        ->expectsOutputToContain('Deleted')
        ->assertExitCode(0);

    expect(Storage::disk('force-disk')->exists("{$orphan}/evil.php"))->toBeFalse();
});

it('detects multiple orphaned files', function () {
    Storage::fake('multi-orphan-disk');
    $orphanA = '777-'.str_repeat('a', 32);
    $orphanB = '888-'.str_repeat('b', 32);
    Storage::disk('multi-orphan-disk')->put("{$orphanA}/file1.txt", 'x');
    Storage::disk('multi-orphan-disk')->put("{$orphanB}/file2.txt", 'y');

    $this->artisan('mediaman:clean', ['--disk' => 'multi-orphan-disk'])
        ->expectsOutputToContain('Found 2 orphaned file(s)')
        ->assertExitCode(0);
});

it('detects reverse orphans when media record has no file on disk', function () {
    $media = new Media;
    $media->name = 'lostfile';
    $media->file_name = 'lost.jpg';
    $media->disk = self::DEFAULT_DISK;
    $media->mime_type = 'image/jpeg';
    $media->size = 100;
    $media->save();

    $this->artisan('mediaman:clean')
        ->expectsOutputToContain('Found 1 record(s) with missing files')
        ->expectsOutputToContain('lostfile')
        ->assertExitCode(0);
});

it('shows record count correctly', function () {
    MediaUploader::source(UploadedFile::fake()->image('a.jpg'))->upload();
    MediaUploader::source(UploadedFile::fake()->image('b.jpg'))->upload();

    $this->artisan('mediaman:clean')
        ->expectsOutputToContain('Media records whose primary disk is here: 2')
        ->assertExitCode(0);
});

it('does not flag files within a valid media directory as orphans', function () {
    $media = MediaUploader::source(UploadedFile::fake()->image('photo.jpg'))->upload();

    $this->artisan('mediaman:clean')
        ->expectsOutputToContain('No orphaned files found')
        ->expectsOutputToContain('No reverse orphans found')
        ->assertExitCode(0);
});

it('preserves valid media files when --force is used', function () {
    $media = MediaUploader::source(UploadedFile::fake()->image('photo.jpg'))->upload();

    $orphan = '666-'.str_repeat('c', 32);
    Storage::disk(self::DEFAULT_DISK)->put("{$orphan}/evil.txt", 'x');

    $this->artisan('mediaman:clean', ['--force' => true, '--min-age' => 0])
        ->assertExitCode(0);

    expect(Storage::disk(self::DEFAULT_DISK)->exists($media->getPath()))->toBeTrue();
    expect(Storage::disk(self::DEFAULT_DISK)->exists("{$orphan}/evil.txt"))->toBeFalse();
});

it('handles non-existent disk gracefully', function () {
    $this->artisan('mediaman:clean', ['--disk' => 'nonexistent'])
        ->expectsOutputToContain('not defined')
        ->assertExitCode(1);
});

it('allows scanning a specific disk', function () {
    Storage::fake('secondary');
    $orphan = '555-'.str_repeat('d', 32);
    Storage::disk('secondary')->put("{$orphan}/other.txt", 'data');

    $this->artisan('mediaman:clean', ['--disk' => 'secondary'])
        ->expectsOutputToContain('Disk: secondary')
        ->expectsOutputToContain('Media records whose primary disk is here: 0')
        ->expectsOutputToContain("{$orphan}/other.txt")
        ->assertExitCode(0);
});

it('does not flag conversion files as orphans on a conversion-only disk', function () {
    Storage::fake('public');
    Storage::fake('default');

    $registry = app(ConversionRegistry::class);
    $registry->register('thumb', fn ($img) => $img->resize(200, 200), disk: 'public');

    $media = new Media;
    $media->name = 'test';
    $media->file_name = 'photo.jpg';
    $media->mime_type = 'image/jpeg';
    $media->disk = 'default';
    $media->size = 1024;
    $media->save();

    $mediaDir = $media->getDirectory();
    Storage::disk('default')->put($media->getPath(), 'original-content');

    // Put conversion files on the public disk (conversion-only disk)
    Storage::disk('public')->put("{$mediaDir}/conversions/thumb/photo.webp", 'thumb-content');

    // Orphan a MediaMan-shaped directory whose Media record no longer exists.
    $orphanDir = '999-'.str_repeat('a', 32);
    Storage::disk('public')->put("{$orphanDir}/bad.txt", 'orphan');

    $this->artisan('mediaman:clean', ['--disk' => 'public'])
        ->expectsOutputToContain('Disk: public')
        ->assertExitCode(0);

    // Media record is on 'default', not 'public'
    $this->artisan('mediaman:clean', ['--disk' => 'public'])
        ->expectsOutputToContain('Found 1 orphaned file(s)')
        ->expectsOutputToContain($orphanDir)
        ->doesntExpectOutputToContain("{$mediaDir}/conversions/thumb/photo.webp");
});

it('delegates orphan recognition to the bound MediaResolver — custom shapes participate', function () {
    Storage::fake('public');

    // Custom resolver that produces `tenant-acme/{id}` directories instead of
    // the default `{id}-{md5}`. The orphan recognition must follow the resolver,
    // not the default regex.
    $custom = new class extends DefaultMediaResolver
    {
        public function directory(Media $media): string
        {
            return 'tenant-acme/'.$media->getKey();
        }

        public function isManagedDirectory(string $segment): bool
        {
            return $segment === 'tenant-acme';
        }
    };
    app()->instance(MediaResolver::class, $custom);

    // Foreign files MediaMan must not touch
    Storage::disk('public')->put('.gitignore', "*\n");
    Storage::disk('public')->put('999-'.str_repeat('a', 32).'/bad.txt', 'looks default but is not our shape');

    // Orphan in the CUSTOM shape — no Media record references it
    Storage::disk('public')->put('tenant-acme/42/photo.jpg', 'orphan');

    $this->artisan('mediaman:clean', ['--disk' => 'public'])
        ->expectsOutputToContain('Found 1 orphaned file(s)')
        ->expectsOutputToContain('tenant-acme/42/photo.jpg')
        ->doesntExpectOutputToContain('.gitignore')
        ->doesntExpectOutputToContain('999-')
        ->assertExitCode(0);
});

it('ignores files outside the MediaMan directory pattern (.gitignore, foreign apps)', function () {
    Storage::fake('public');

    // Files Laravel and friends put on disks MediaMan happens to share
    Storage::disk('public')->put('.gitignore', "*\n!.gitignore\n");
    Storage::disk('public')->put('.gitkeep', '');
    Storage::disk('public')->put('README.md', 'docs');
    Storage::disk('public')->put('other-app/cache/foo.txt', 'foreign');
    Storage::disk('public')->put('uploads/profile.jpg', 'foreign');

    // A genuine MediaMan-shaped orphan that SHOULD still be flagged
    $orphanDir = '777-'.str_repeat('b', 32);
    Storage::disk('public')->put("{$orphanDir}/leftover.jpg", 'orphan');

    $this->artisan('mediaman:clean', ['--disk' => 'public'])
        ->expectsOutputToContain('Found 1 orphaned file(s)')
        ->expectsOutputToContain($orphanDir)
        ->doesntExpectOutputToContain('.gitignore')
        ->doesntExpectOutputToContain('.gitkeep')
        ->doesntExpectOutputToContain('README.md')
        ->doesntExpectOutputToContain('other-app')
        ->doesntExpectOutputToContain('uploads/profile.jpg')
        ->assertExitCode(0);
});

function bindTenantResolver(): void
{
    app()->instance(MediaResolver::class, new class extends DefaultMediaResolver
    {
        public function directory(Media $media): string
        {
            return 'tenants/'.$media->getCustomProperty('tenant').'/'.parent::directory($media);
        }

        public function isManagedDirectory(string $segment): bool
        {
            return $segment === 'tenants';
        }
    });
}

function tenantMedia(string $tenant, string $disk = 'public'): Media
{
    $media = new Media;
    $media->name = 'photo';
    $media->file_name = 'photo.jpg';
    $media->mime_type = 'image/jpeg';
    $media->disk = $disk;
    $media->size = 1024;
    $media->custom_properties = ['tenant' => $tenant];
    $media->save();

    Storage::disk($disk)->put($media->getPath(), 'original');

    return $media;
}

it('deletes only the orphan when valid media share its tenant directory', function () {
    Storage::fake('public');
    bindTenantResolver();

    $first = tenantMedia('acme');
    $second = tenantMedia('acme');
    $other = tenantMedia('globex');

    $variants = [
        $first->getDirectory().'/conversions/thumb/photo.webp',
        $second->getDirectory().'/'.Media::RESPONSIVE_DIR.'/photo_320w.webp',
    ];

    foreach ($variants as $variant) {
        Storage::disk('public')->put($variant, 'variant');
    }

    $orphan = 'tenants/acme/999-'.str_repeat('a', 32).'/photo.jpg';
    Storage::disk('public')->put($orphan, 'orphan');
    Storage::disk('public')->put('other-app/cache.txt', 'foreign');

    $this->artisan('mediaman:clean', ['--disk' => 'public'])
        ->expectsOutputToContain('Found 1 orphaned file(s)')
        ->expectsOutputToContain($orphan)
        ->assertExitCode(0);

    expect(Storage::disk('public')->exists($orphan))->toBeTrue();

    $this->artisan('mediaman:clean', ['--disk' => 'public', '--force' => true, '--min-age' => 0])
        ->expectsOutputToContain('Found 1 orphaned file(s)')
        ->expectsOutputToContain('Deleted 1 orphaned file(s)')
        ->assertExitCode(0);

    expect(Storage::disk('public')->exists($orphan))->toBeFalse()
        ->and(Storage::disk('public')->exists('other-app/cache.txt'))->toBeTrue();

    foreach ([$first, $second, $other] as $media) {
        expect(Storage::disk('public')->exists($media->getPath()))->toBeTrue();
    }

    foreach ($variants as $variant) {
        expect(Storage::disk('public')->exists($variant))->toBeTrue();
    }
});

it('protects nested media variants stored on a secondary disk', function () {
    Storage::fake('default');
    Storage::fake('public');
    bindTenantResolver();

    $media = tenantMedia('acme', 'default');
    $variant = $media->getDirectory().'/conversions/thumb/photo.webp';
    Storage::disk('public')->put($variant, 'variant');

    $this->artisan('mediaman:clean', ['--disk' => 'public', '--force' => true])
        ->expectsOutputToContain('No orphaned files found')
        ->assertExitCode(0);

    expect(Storage::disk('public')->exists($variant))->toBeTrue();
});

it('matches known media directories on whole path segments only', function () {
    Storage::fake('public');
    bindTenantResolver();

    $media = tenantMedia('acme');
    $directory = $media->getDirectory();

    $lookalikes = [
        $directory.'-old/photo.jpg',
        'tenants/acme-old/'.basename($directory).'/photo.jpg',
    ];

    foreach ($lookalikes as $lookalike) {
        Storage::disk('public')->put($lookalike, 'orphan');
    }

    $this->artisan('mediaman:clean', ['--disk' => 'public', '--force' => true, '--min-age' => 0])
        ->expectsOutputToContain('Found 2 orphaned file(s)')
        ->assertExitCode(0);

    expect(Storage::disk('public')->exists($media->getPath()))->toBeTrue();

    foreach ($lookalikes as $lookalike) {
        expect(Storage::disk('public')->exists($lookalike))->toBeFalse();
    }
});

it('flags nothing when a resolver places media at the disk root', function () {
    Storage::fake('public');
    app()->instance(MediaResolver::class, new class extends DefaultMediaResolver
    {
        public function directory(Media $media): string
        {
            return '';
        }

        public function isManagedDirectory(string $segment): bool
        {
            return true;
        }
    });

    $media = tenantMedia('acme');
    Storage::disk('public')->put('999-'.str_repeat('a', 32).'/photo.jpg', 'unknown');

    $this->artisan('mediaman:clean', ['--disk' => 'public', '--force' => true])
        ->expectsOutputToContain('No orphaned files found')
        ->assertExitCode(0);

    expect(Storage::disk('public')->exists($media->getPath()))->toBeTrue();
});

function ageFile(string $disk, string $path, int $minutes): void
{
    touch(Storage::disk($disk)->path($path), time() - $minutes * 60);
}

it('keeps orphans modified within --min-age and deletes older ones', function () {
    Storage::fake('public');
    $recent = '998-'.str_repeat('a', 32).'/photo.jpg';
    $stale = '999-'.str_repeat('b', 32).'/photo.jpg';
    Storage::disk('public')->put($recent, 'upload in progress');
    Storage::disk('public')->put($stale, 'orphan');
    ageFile('public', $recent, 59);
    ageFile('public', $stale, 61);

    $this->artisan('mediaman:clean', ['--disk' => 'public', '--force' => true])
        ->expectsOutputToContain('Found 2 orphaned file(s)')
        ->expectsOutputToContain('Deleted 1 orphaned file(s)')
        ->expectsOutputToContain('Kept 1 orphaned file(s) modified in the last 60 minute(s)')
        ->assertExitCode(0);

    expect(Storage::disk('public')->exists($recent))->toBeTrue()
        ->and(Storage::disk('public')->exists($stale))->toBeFalse();

    $this->artisan('mediaman:clean', ['--disk' => 'public', '--force' => true, '--min-age' => 0])
        ->expectsOutputToContain('Deleted 1 orphaned file(s)')
        ->assertExitCode(0);

    expect(Storage::disk('public')->exists($recent))->toBeFalse();
});

it('rejects an invalid --min-age', function (string $value) {
    $this->artisan('mediaman:clean', ['--min-age' => $value])
        ->expectsOutputToContain('--min-age must be a non-negative whole number of minutes')
        ->assertExitCode(1);
})->with(['-1', '1.5', 'abc', '']);

it('keeps an orphan whose modification time cannot be read', function () {
    Storage::fake('public');
    $orphan = '999-'.str_repeat('a', 32).'/photo.jpg';
    $realFilesystem = Storage::disk('public');
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('allFiles')->andReturn([$orphan]);
    $filesystem->shouldReceive('lastModified')->with($orphan)->andThrow(new RuntimeException('stat failed'));
    $filesystem->shouldNotReceive('delete');
    Storage::set('public', $filesystem);

    try {
        $this->artisan('mediaman:clean', ['--disk' => 'public', '--force' => true])
            ->expectsOutputToContain('Kept 1 orphaned file(s) modified in the last 60 minute(s)')
            ->assertExitCode(0);
    } finally {
        Storage::set('public', $realFilesystem);
    }
});

it('reports orphans it fails to delete and exits non-zero', function (Closure $delete) {
    Storage::fake('public');
    $orphan = '999-'.str_repeat('a', 32).'/photo.jpg';
    $realFilesystem = Storage::disk('public');
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('allFiles')->andReturn([$orphan]);
    $filesystem->shouldReceive('delete')->once()->with($orphan)->andReturnUsing($delete);
    Storage::set('public', $filesystem);

    try {
        $this->artisan('mediaman:clean', ['--disk' => 'public', '--force' => true, '--min-age' => 0])
            ->expectsOutputToContain("Failed to delete [$orphan]")
            ->expectsOutputToContain('Deleted 0 orphaned file(s)')
            ->assertExitCode(1);
    } finally {
        Storage::set('public', $realFilesystem);
    }
})->with([
    'returns false' => [fn () => false],
    'throws' => [fn () => throw new RuntimeException('denied')],
]);

it('protects files of soft-deleted media and of the configured media model', function () {
    Storage::fake('public');
    Config::set('mediaman.models.media', SoftDeletingMedia::class);
    Schema::table(config('mediaman.tables.media'), fn ($table) => $table->softDeletes());

    $media = new SoftDeletingMedia;
    $media->name = 'photo';
    $media->file_name = 'photo.jpg';
    $media->mime_type = 'image/jpeg';
    $media->disk = 'public';
    $media->size = 1024;
    $media->save();
    Storage::disk('public')->put($media->getPath(), 'original');
    $media->delete();

    expect(SoftDeletingMedia::query()->count())->toBe(0);

    $this->artisan('mediaman:clean', ['--disk' => 'public', '--force' => true, '--min-age' => 0])
        ->expectsOutputToContain('No orphaned files found')
        ->assertExitCode(0);

    expect(Storage::disk('public')->exists($media->getPath()))->toBeTrue();
});

it('recognizes UUID and ULID keyed directories in the default layout', function (string $key) {
    Storage::fake('public');
    $orphan = $key.'-'.md5($key).'/photo.jpg';
    Storage::disk('public')->put($orphan, 'orphan');

    $this->artisan('mediaman:clean', ['--disk' => 'public', '--force' => true, '--min-age' => 0])
        ->expectsOutputToContain('Deleted 1 orphaned file(s)')
        ->assertExitCode(0);

    expect(Storage::disk('public')->exists($orphan))->toBeFalse();
})->with([
    'uuid' => ['9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d'],
    'ulid' => ['01jdyh3k6zq0g2m8vx4r5t7b9c'],
]);

it('leaves files outside the media layout when the resolver recognizes media directories', function () {
    Storage::fake('public');
    app()->instance(MediaResolver::class, new class extends DefaultMediaResolver implements RecognizesMediaDirectories
    {
        public function directoryForKey(Media $media, string $appKey): string
        {
            return 'tenants/'.$media->getCustomProperty('tenant').'/'.parent::directoryForKey($media, $appKey);
        }

        public function isManagedDirectory(string $segment): bool
        {
            return $segment === 'tenants';
        }

        public function mediaDirectoryOf(string $path): ?string
        {
            if (str_starts_with($path, 'tenants/acme/escape')) {
                return 'tenants/other/1-'.str_repeat('a', 32);
            }

            return preg_match('#^(tenants/[^/]+/\d+-[a-f0-9]{32})/#', $path, $matches) ? $matches[1] : null;
        }
    });

    $media = tenantMedia('acme');
    $orphan = 'tenants/acme/999-'.str_repeat('a', 32).'/photo.jpg';
    $foreign = ['tenants/acme/logo.png', 'tenants/acme/exports/report.csv', 'tenants/acme/escape/photo.jpg'];

    Storage::disk('public')->put($orphan, 'orphan');

    foreach ($foreign as $file) {
        Storage::disk('public')->put($file, 'foreign');
    }

    $this->artisan('mediaman:clean', ['--disk' => 'public', '--force' => true, '--min-age' => 0])
        ->expectsOutputToContain('Found 1 orphaned file(s)')
        ->expectsOutputToContain('Deleted 1 orphaned file(s)')
        ->assertExitCode(0);

    expect(Storage::disk('public')->exists($orphan))->toBeFalse()
        ->and(Storage::disk('public')->exists($media->getPath()))->toBeTrue();

    foreach ($foreign as $file) {
        expect(Storage::disk('public')->exists($file))->toBeTrue();
    }
});

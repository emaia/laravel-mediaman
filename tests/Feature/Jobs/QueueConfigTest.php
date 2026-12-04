<?php

use Emaia\MediaMan\Jobs\GenerateResponsiveImages;
use Emaia\MediaMan\Jobs\PerformConversions;
use Emaia\MediaMan\MediaUploader;
use Emaia\MediaMan\Models\Media;
use Emaia\MediaMan\Support\QueueConfig;
use Emaia\MediaMan\Tests\Models\Subject;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;

it('leaves the queue connection and name unset by default', function () {
    $media = Media::factory()->create();

    expect(config('mediaman.queue_connection'))->toBeNull()
        ->and(config('mediaman.queue_name'))->toBeNull()
        ->and((new PerformConversions($media, ['thumb']))->connection)->toBeNull()
        ->and((new PerformConversions($media, ['thumb']))->queue)->toBeNull()
        ->and((new GenerateResponsiveImages($media))->queue)->toBeNull();
});

it('applies the configured queue name to both image jobs', function () {
    Config::set('mediaman.queue_name', 'media');
    $media = Media::factory()->create();

    expect((new PerformConversions($media, ['thumb']))->queue)->toBe('media')
        ->and((new GenerateResponsiveImages($media))->queue)->toBe('media');
});

it('applies the configured queue connection to both image jobs', function () {
    Config::set('mediaman.queue_connection', 'redis');
    $media = Media::factory()->create();

    expect((new PerformConversions($media, ['thumb']))->connection)->toBe('redis')
        ->and((new GenerateResponsiveImages($media))->connection)->toBe('redis');
});

it('falls back to the deprecated queue key for the connection', function () {
    Config::set('mediaman.queue_connection', null);
    Config::set('mediaman.queue', 'legacy');
    $media = Media::factory()->create();

    expect((new PerformConversions($media, ['thumb']))->connection)->toBe('legacy')
        ->and((new GenerateResponsiveImages($media))->connection)->toBe('legacy');
});

it('prefers queue_connection over the deprecated queue key', function () {
    Config::set('mediaman.queue_connection', 'redis');
    Config::set('mediaman.queue', 'legacy');
    $media = Media::factory()->create();

    expect((new PerformConversions($media, ['thumb']))->connection)->toBe('redis');
});

it('treats a blank queue_connection as unset', function () {
    Config::set('mediaman.queue_connection', '');
    Config::set('mediaman.queue', 'legacy');
    $media = Media::factory()->create();

    expect((new PerformConversions($media, ['thumb']))->connection)->toBe('legacy');

    Config::set('mediaman.queue', '');

    expect((new PerformConversions($media, ['thumb']))->connection)->toBeNull();
});

it('keeps the queue name independent from the queue connection', function () {
    Config::set('mediaman.queue_connection', 'redis');
    Config::set('mediaman.queue_name', 'media');
    $media = Media::factory()->create();

    $job = new PerformConversions($media, ['thumb']);

    expect($job->connection)->toBe('redis')
        ->and($job->queue)->toBe('media');
});

it('treats a blank queue name as unset', function () {
    Config::set('mediaman.queue_name', '');
    $media = Media::factory()->create();

    expect((new PerformConversions($media, ['thumb']))->queue)->toBeNull()
        ->and((new GenerateResponsiveImages($media))->queue)->toBeNull();
});

it('pushes conversions onto the configured queue when media is attached', function () {
    Queue::fake();
    Config::set('mediaman.queue_name', 'media');
    $media = Media::factory()->create();

    Subject::create()->attachMedia($media, 'default', ['thumb']);

    Queue::assertPushedOn('media', PerformConversions::class);
});

it('pushes responsive generation onto the configured queue', function () {
    Queue::fake();
    Config::set('mediaman.queue_name', 'media');
    Config::set('mediaman.responsive_images.queued', true);
    $media = MediaUploader::source(UploadedFile::fake()->image('photo.jpg'))->upload();

    $media->generateResponsiveImages();

    Queue::assertPushedOn('media', GenerateResponsiveImages::class);
});

it('pushes command-dispatched responsive jobs onto the configured queue', function () {
    Queue::fake();
    Config::set('mediaman.queue_name', 'media');
    MediaUploader::source(UploadedFile::fake()->image('photo.jpg'))->upload();

    $this->artisan('mediaman:generate-responsive', ['--queue' => true])
        ->assertExitCode(0);

    Queue::assertPushedOn('media', GenerateResponsiveImages::class);
});

it('defers to Queue::route() when no queue name is configured', function () {
    app('queue')->route(PerformConversions::class, 'routed');
    Queue::fake();
    $media = Media::factory()->create();

    PerformConversions::dispatch($media, ['thumb']);

    Queue::assertPushedOn('routed', PerformConversions::class);
})->skip(fn () => ! method_exists(QueueManager::class, 'route'), 'Queue::route() requires a newer Laravel release');

it('lets the configured queue name win over Queue::route()', function () {
    app('queue')->route(PerformConversions::class, 'routed');
    Queue::fake();
    Config::set('mediaman.queue_name', 'media');
    $media = Media::factory()->create();

    PerformConversions::dispatch($media, ['thumb']);

    Queue::assertPushedOn('media', PerformConversions::class);
})->skip(fn () => ! method_exists(QueueManager::class, 'route'), 'Queue::route() requires a newer Laravel release');

it('reads the deprecated MEDIAMAN_QUEUE variable when MEDIAMAN_QUEUE_CONNECTION is absent', function () {
    $load = fn () => (require __DIR__.'/../../../config/mediaman.php')['queue_connection'];

    try {
        putenv('MEDIAMAN_QUEUE=legacy');
        expect($load())->toBe('legacy');

        putenv('MEDIAMAN_QUEUE_CONNECTION=redis');
        expect($load())->toBe('redis');
    } finally {
        putenv('MEDIAMAN_QUEUE');
        putenv('MEDIAMAN_QUEUE_CONNECTION');
    }
});

it('queues responsive generation by default', function () {
    expect(config('mediaman.responsive_images.queued'))->toBeTrue()
        ->and(QueueConfig::queuesResponsiveGeneration())->toBeTrue()
        ->and(QueueConfig::usesDeprecatedResponsiveQueueKey())->toBeFalse();
});

it('generates responsive images inline when queued is false', function () {
    Queue::fake();
    Config::set('mediaman.responsive_images.queued', false);
    $media = MediaUploader::source(UploadedFile::fake()->image('photo.jpg', 800, 600))->upload();

    $media->generateResponsiveImages();

    Queue::assertNotPushed(GenerateResponsiveImages::class);
    expect($media->fresh()->hasResponsiveImages())->toBeTrue();
});

it('falls back to the deprecated responsive queue key from a published config', function () {
    Queue::fake();
    Config::set('mediaman.responsive_images', ['queue' => false] + array_diff_key(
        config('mediaman.responsive_images'),
        ['queued' => true],
    ));
    $media = MediaUploader::source(UploadedFile::fake()->image('photo.jpg', 800, 600))->upload();

    $media->generateResponsiveImages();

    Queue::assertNotPushed(GenerateResponsiveImages::class);
    expect(QueueConfig::queuesResponsiveGeneration())->toBeFalse()
        ->and(QueueConfig::usesDeprecatedResponsiveQueueKey())->toBeTrue();
});

it('prefers queued over the deprecated responsive queue key', function () {
    Config::set('mediaman.responsive_images.queued', true);
    Config::set('mediaman.responsive_images.queue', false);

    expect(QueueConfig::queuesResponsiveGeneration())->toBeTrue()
        ->and(QueueConfig::usesDeprecatedResponsiveQueueKey())->toBeFalse();
});

it('reads the deprecated MEDIAMAN_RESPONSIVE_QUEUE variable when MEDIAMAN_RESPONSIVE_QUEUED is absent', function () {
    $load = fn () => (require __DIR__.'/../../../config/mediaman.php')['responsive_images']['queued'];

    try {
        expect($load())->toBeTrue();

        putenv('MEDIAMAN_RESPONSIVE_QUEUE=false');
        expect($load())->toBeFalse();

        putenv('MEDIAMAN_RESPONSIVE_QUEUED=true');
        expect($load())->toBeTrue();
    } finally {
        putenv('MEDIAMAN_RESPONSIVE_QUEUE');
        putenv('MEDIAMAN_RESPONSIVE_QUEUED');
    }
});

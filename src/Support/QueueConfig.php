<?php

namespace Emaia\MediaMan\Support;

use function Illuminate\Support\enum_value;

/**
 * Resolve whether and where MediaMan's image jobs are queued.
 *
 * Blank connection and queue names resolve to null so the job leaves the setting
 * unset and Laravel's defaults, including application Queue::route() rules, still apply.
 */
final class QueueConfig
{
    /**
     * Resolve the queue connection, falling back to the deprecated `mediaman.queue` key.
     */
    public static function connection(): ?string
    {
        return self::filled(config('mediaman.queue_connection'))
            ?? self::filled(config('mediaman.queue'));
    }

    public static function name(): ?string
    {
        return self::filled(config('mediaman.queue_name'));
    }

    /**
     * Determine whether the connection comes only from the deprecated `mediaman.queue` key.
     */
    public static function usesDeprecatedConnectionKey(): bool
    {
        return self::filled(config('mediaman.queue_connection')) === null
            && self::filled(config('mediaman.queue')) !== null;
    }

    /**
     * Determine whether responsive generation runs as a queued job instead of inline.
     *
     * Falls back to the deprecated `responsive_images.queue` key, which published configs
     * keep because Laravel merges package config one level deep only.
     */
    public static function queuesResponsiveGeneration(): bool
    {
        return (bool) (config('mediaman.responsive_images.queued')
            ?? config('mediaman.responsive_images.queue')
            ?? true);
    }

    /**
     * Determine whether the responsive toggle comes only from the deprecated `responsive_images.queue` key.
     */
    public static function usesDeprecatedResponsiveQueueKey(): bool
    {
        return config('mediaman.responsive_images.queued') === null
            && config('mediaman.responsive_images.queue') !== null;
    }

    private static function filled(mixed $value): ?string
    {
        $value = enum_value($value);

        return is_string($value) && $value !== '' ? $value : null;
    }
}

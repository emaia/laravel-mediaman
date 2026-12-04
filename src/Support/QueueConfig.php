<?php

namespace Emaia\MediaMan\Support;

use function Illuminate\Support\enum_value;

/**
 * Resolve where MediaMan's image jobs are queued.
 *
 * Blank values resolve to null so the job leaves the setting unset and Laravel's
 * defaults, including application Queue::route() rules, still apply.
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

    private static function filled(mixed $value): ?string
    {
        $value = enum_value($value);

        return is_string($value) && $value !== '' ? $value : null;
    }
}

<?php

namespace Emaia\MediaMan\Resolvers;

use Emaia\MediaMan\Models\Media;

/**
 * Opt-in capability that lets `mediaman:rotate-paths` locate media stored under a previous `app.key`.
 * The command refuses media whose `directoryForKey()` under the current key differs from `directory()`.
 */
interface RotatesDirectories
{
    /** Resolve the base directory `directory()` would return if `app.key` were `$appKey`. */
    public function directoryForKey(Media $media, string $appKey): string;
}

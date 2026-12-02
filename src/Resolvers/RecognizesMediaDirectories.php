<?php

namespace Emaia\MediaMan\Resolvers;

/**
 * Opt-in capability that lets `mediaman:clean` tell media directories apart from other files
 * stored under a root claimed by `isManagedDirectory()`.
 */
interface RecognizesMediaDirectories
{
    /** Return the media directory containing `$path`, or `null` when the path is not part of the media layout. */
    public function mediaDirectoryOf(string $path): ?string;
}

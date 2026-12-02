<?php

namespace Emaia\MediaMan\Resolvers;

use DateTimeInterface;
use Emaia\MediaMan\Models\Media;

class DefaultMediaResolver implements MediaResolver, RotatesDirectories
{
    public function directory(Media $media): string
    {
        return $this->directoryForKey($media, (string) config('app.key'));
    }

    /** Override this instead of `directory()` to change the layout and keep `mediaman:rotate-paths` working. */
    public function directoryForKey(Media $media, string $appKey): string
    {
        return $media->getKey().'-'.md5($media->getKey().$appKey);
    }

    public function pathForConversion(Media $media, string $conversion): string
    {
        return $this->directory($media).'/'.Media::CONVERSIONS_DIR.'/'.$conversion;
    }

    public function pathForResponsive(Media $media): string
    {
        return $this->directory($media).'/'.Media::RESPONSIVE_DIR;
    }

    public function url(Media $media, ?string $conversion = null): string
    {
        $filesystem = $conversion !== null
            ? $media->conversionFilesystem($conversion)
            : $media->filesystem();

        $path = $media->getPath($conversion ?? '');
        $url = $filesystem->url($path);

        $url = $this->applyPrefix($url);
        $url = $this->applyVersioning($url, $media);

        return $url;
    }

    public function temporaryUrl(Media $media, DateTimeInterface $expiration, ?string $conversion = null): string
    {
        $filesystem = $conversion !== null
            ? $media->conversionFilesystem($conversion)
            : $media->filesystem();

        return $filesystem->temporaryUrl(
            $media->getPath($conversion ?? ''),
            $expiration
        );
    }

    public function baseName(string $originalName): string
    {
        return $this->sanitizeName($originalName);
    }

    public function conversionFileName(string $originalName, string $conversion, string $extension): string
    {
        $baseName = pathinfo($originalName, PATHINFO_FILENAME);

        return $baseName.'.'.$extension;
    }

    public function responsiveFileName(string $originalName, int $width, string $format): string
    {
        $baseName = pathinfo($originalName, PATHINFO_FILENAME);

        return "{$baseName}_{$width}w.$format";
    }

    /** Mirrors `directory()`'s `{key}-{md5}` shape for integer, UUID and ULID keys — override when you change the layout. */
    public function isManagedDirectory(string $segment): bool
    {
        return (bool) preg_match(
            '/^(\d+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}|[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26})-[a-f0-9]{32}$/',
            $segment
        );
    }

    /** Prepend `url.prefix`; strips scheme+host from absolute URLs first (S3+CDN case). */
    protected function applyPrefix(string $url): string
    {
        $prefix = config('mediaman.url.prefix');

        if ($prefix === null) {
            return $url;
        }

        if (preg_match('#^https?://#i', $url)) {
            $parts = parse_url($url);
            $url = $parts['path'] ?? '/';

            if (isset($parts['query'])) {
                $url .= '?'.$parts['query'];
            }
        }

        return rtrim($prefix, '/').'/'.ltrim($url, '/');
    }

    /** Apply the configured cache-busting strategy. */
    protected function applyVersioning(string $url, Media $media): string
    {
        return match (config('mediaman.url.versioning')) {
            'timestamp' => $this->appendTimestamp($url, $media),
            default => $url,
        };
    }

    protected function appendTimestamp(string $url, Media $media): string
    {
        $updatedAt = $media->getAttribute($media->getUpdatedAtColumn());

        if (! $updatedAt instanceof DateTimeInterface) {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'v='.$updatedAt->getTimestamp();
    }

    protected function sanitizeName(string $fileName): string
    {
        $fileName = preg_replace('/[\x00\p{C}]/u', '', $fileName);

        $extension = pathinfo($fileName, PATHINFO_EXTENSION);
        $name = pathinfo($fileName, PATHINFO_FILENAME);

        $name = str_replace(
            ['..', '#', '/', '\\', ' ', '?', '%', '*', ':', '|', '"', "'", '<', '>'],
            '-',
            $name
        );

        $name = str_replace('.', '-', $name);

        $name = preg_replace('/-+/', '-', $name);
        $name = trim($name, '-');

        if ($name === '') {
            $name = 'unnamed';
        }

        return $extension !== '' ? "$name.$extension" : $name;
    }
}

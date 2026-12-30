<?php

namespace App\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class BuildFingerprint
{
    private const PUBLIC_ASSETS = [
        'app.js',
        'platforms.js',
        'twin3d.js',
        'scada3d.js',
        'styles.css',
        'platforms.css',
        'sw.js',
        'manifest.json',
        'bms-version.json',
    ];

    /**
     * Compute a fast deterministic fingerprint across backend PHP code,
     * Blade views, routes, config, and public JS/CSS assets.
     */
    public static function fingerprint(): string
    {
        $ctx = hash_init('fnv1a64');

        foreach ([
            app_path(),
            base_path('routes'),
            resource_path('views'),
            config_path(),
        ] as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $entries = [];
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $path = $file->getPathname();
                $entries[$path] = $file->getMTime() . ':' . $file->getSize();
            }
            ksort($entries);
            foreach ($entries as $path => $meta) {
                hash_update($ctx, $path . '=' . $meta . "\n");
            }
        }

        foreach (self::PUBLIC_ASSETS as $rel) {
            $full = public_path($rel);
            if (is_file($full)) {
                hash_update($ctx, $rel . '=' . @filemtime($full) . ':' . @filesize($full) . "\n");
            }
        }

        return hash_final($ctx);
    }

    /**
     * Compute a short content hash for a public asset to bust browser caches on change.
     */
    public static function assetVersion(string $publicRelativePath): string
    {
        $full = public_path(ltrim($publicRelativePath, '/'));
        if (!is_file($full)) {
            return '1';
        }
        return (string) hash_file('fnv1a32', $full);
    }
}

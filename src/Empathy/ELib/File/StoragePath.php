<?php

declare(strict_types=1);

namespace Empathy\ELib\File;

/**
 * Nested upload paths under public_html/uploads for filesystem-friendly layout.
 *
 * Example: images/a/f/3/photo.jpg with derivative images/a/f/3/tn_photo.jpg
 * (prefix applies to the basename only — never mid_images/…).
 */
final class StoragePath
{
    public const DEFAULT_DEPTH = 3;

    /**
     * Build a category + hash-shard directory (trailing slash), e.g. `images/a/f/3/`.
     * $seed should be stable for the file (e.g. content hash); only hex chars are used.
     */
    public static function nestedDir(string $category, string $seed, int $depth = self::DEFAULT_DEPTH): string
    {
        $category = self::sanitizeCategory($category);
        $depth = max(0, min(8, $depth));
        $hash = strtolower(hash('sha256', $seed));

        $parts = [];
        if ($category !== '') {
            $parts[] = $category;
        }
        for ($i = 0; $i < $depth; $i++) {
            $parts[] = $hash[$i];
        }

        if ($parts === []) {
            return '';
        }

        return implode('/', $parts).'/';
    }

    /**
     * Apply a derivative prefix to the basename of a relative upload path.
     * Flat: foo.jpg + mid_ → mid_foo.jpg
     * Nested: images/a/b/c/foo.jpg + mid_ → images/a/b/c/mid_foo.jpg
     */
    public static function withDerivedPrefix(string $relativePath, string $prefix): string
    {
        $relativePath = self::normalizeRelative($relativePath);
        if ($relativePath === '') {
            return '';
        }

        $prefix = self::normalizeDerivedPrefix($prefix);
        $dir = dirname($relativePath);
        $base = basename($relativePath);
        if ($base === '' || $base === '.' || $base === '..') {
            return '';
        }

        $derived = $prefix.$base;
        if ($dir === '.' || $dir === '') {
            return $derived;
        }

        return str_replace('\\', '/', $dir).'/'.$derived;
    }

    /** Smarty-friendly alias: {$file|upload_derived:'mid'} */
    public static function smartyUploadDerived(string $relativePath, string $prefix = 'tn'): string
    {
        return self::withDerivedPrefix($relativePath, $prefix);
    }

    public static function sanitizeCategory(string $category): string
    {
        $category = strtolower(trim(str_replace('\\', '/', $category), '/'));
        $category = preg_replace('/[^a-z0-9_-]+/', '', $category) ?? '';

        return $category;
    }

    public static function normalizeRelative(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = ltrim($path, '/');
        if ($path === '' || str_contains($path, '..')) {
            return '';
        }

        return $path;
    }

    public static function normalizeDerivedPrefix(string $prefix): string
    {
        $trimmed = rtrim($prefix, '_');

        return $trimmed === '' ? '' : $trimmed.'_';
    }

    /**
     * Ensure $uploadsRoot.$dir exists (mkdir recursive).
     */
    public static function ensureDirectory(string $uploadsRoot, string $dirWithTrailingSlash): void
    {
        if ($dirWithTrailingSlash === '') {
            return;
        }
        $path = rtrim($uploadsRoot, '/').'/'.trim($dirWithTrailingSlash, '/');
        if (!is_dir($path) && !mkdir($path, 0755, true) && !is_dir($path)) {
            throw new \RuntimeException('Could not create upload directory: '.$path);
        }
    }
}

<?php

declare(strict_types=1);

namespace Empathy\ELib;

use Empathy\ELib\File\StoragePath;
use Empathy\MVC\Config as EConfig;

// overrides for testing purposes
if (defined('MVC_TEST_MODE')) {

    function is_uploaded_file(string $filename): bool
    {
        return file_exists($filename);
    }

    function move_uploaded_file(string $filename, string $destination): bool
    {
        return copy($filename, $destination);
    }
}

class File
{
    /** @var array<string, string> extension (lower) → mime (GD-native formats) */
    private const ALLOWED_TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
    ];

    /**
     * HEIC/HEIF are accepted on upload then converted to JPEG via Imagick.
     *
     * @var list<string>
     */
    private const HEIC_EXTS = ['heic', 'heif'];

    /** @var list<string> */
    private const HEIC_MIMES = [
        'image/heic',
        'image/heif',
        'image/heic-sequence',
        'image/heif-sequence',
    ];

    /** @var array<string, string> mime → format key */
    private const MIME_TO_FORMAT = [
        'image/jpeg' => 'jpeg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
    ];

    /** Formats that preserve alpha when resampling. */
    private const ALPHA_FORMATS = ['png', 'webp', 'avif'];

    public string $error = '';

    public string $target = '';

    public string $target_dir = '';

    public string $filename = '';

    /** @var list<array{0: string, 1: int, 2: int}> prefix without trailing _; width; height */
    public array $deriv = [];

    public mixed $orig = null;

    public int $origX = 0;

    public int $origY = 0;

    public int $quality = 85;

    public string $gallery = '';

    /** Detected / declared image format: jpeg|png|gif|webp|avif (HEIC becomes jpeg) */
    private string $format = 'jpeg';

    private int $fs_depth = 0;

    /**
     * @param array<string, mixed> $file_post
     *
     * @return list<array<string, mixed>>
     */
    public static function reArrayFiles(array &$file_post): array
    {
        $file_ary = [];
        $file_count = count($file_post['name']);
        $file_keys = array_keys($file_post);

        for ($i = 0; $i < $file_count; $i++) {
            foreach ($file_keys as $key) {
                $file_ary[$i][$key] = $file_post[$key][$i];
            }
        }

        return array_values($file_ary);
    }

    /**
     * Ensure derivative filename prefix ends with exactly one underscore.
     * Callers may pass `tn` or `tn_`.
     */
    public static function derivedPrefix(string $prefix): string
    {
        $trimmed = rtrim($prefix, '_');

        return $trimmed === '' ? '' : $trimmed.'_';
    }

    /** Extensions accepted by {@see upload()} (lowercase, no dots). */
    public static function allowedExtensions(): array
    {
        return array_merge(array_keys(self::ALLOWED_TYPES), self::HEIC_EXTS);
    }

    /**
     * Safe on-disk basename (no path separators / odd characters).
     * Keeps letters, digits, dot, underscore, hyphen; empty → `upload`.
     */
    public static function slugifyBasename(string $name): string
    {
        $name = str_replace(["\0", '/', '\\'], '', $name);
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?? '';
        $name = preg_replace('/_+/', '_', $name) ?? '';
        $name = trim($name, '._-');

        return $name === '' ? 'upload' : $name;
    }

    /**
     * @param list<array{0: string, 1: int, 2: int}> $deriv
     * @param int $fs_depth nested shard depth under uploads/{gallery|images}/… (0 = flat)
     */
    public function __construct(
        string $gallery,
        bool $upload,
        array $deriv,
        int $fs_depth = StoragePath::DEFAULT_DEPTH
    ) {
        $this->fs_depth = max(0, $fs_depth);
        $this->gallery = $gallery;
        $this->target_dir = EConfig::get('DOC_ROOT').'/public_html/uploads/';
        $this->quality = 85;
        $this->error = '';

        if ($deriv === []) {
            $this->deriv = [
                ['l', 800, 600],
                ['tn', 200, 200],
                ['mid', 500, 500],
            ];
        } else {
            $this->deriv = [];
            foreach ($deriv as $item) {
                $this->deriv[] = [
                    rtrim((string) $item[0], '_'),
                    (int) $item[1],
                    (int) $item[2],
                ];
            }
        }

        if ($upload) {
            $this->upload();
            if ($this->error === '') {
                $this->create();
                foreach ($this->deriv as $item) {
                    $this->makeDerived(
                        self::derivedPrefix($item[0]),
                        $item[1],
                        $item[2]
                    );
                }
                $this->destroy($this->orig);
            }
        }
    }

    public function destroy(mixed $image = null): void
    {
        if ($image === null) {
            $image = $this->orig;
        }
        if ($image instanceof \GdImage) {
            imagedestroy($image);
        } elseif ($image instanceof \Imagick) {
            $image->destroy();
        }
    }

    public function create(): void
    {
        $this->format = $this->detectFormat($this->target);
        $img = match ($this->format) {
            'png' => \imagecreatefrompng($this->target),
            'gif' => \imagecreatefromgif($this->target),
            'webp' => \imagecreatefromwebp($this->target),
            'avif' => \imagecreatefromavif($this->target),
            default => \imagecreatefromjpeg($this->target),
        };
        if (!$img instanceof \GdImage) {
            throw new \RuntimeException(
                'Could not load '.$this->format.' image: '.$this->target
            );
        }
        $this->orig = $img;
        $this->origX = imagesx($img);
        $this->origY = imagesy($img);
    }

    public function makeDerived(string $prefix, int $max_width, int $max_height): void
    {
        $quality = ($max_width < 300 || $max_height < 300)
            ? 100
            : $this->quality;

        if ($this->origX > $max_width || $this->origY > $max_height) {
            $factorX = $max_width / $this->origX;
            $factorY = $max_height / $this->origY;
            $factor = min($factorX, $factorY);
        } else {
            $factor = 1;
        }

        $this->spawn(
            $this->origX * $factor,
            $this->origY * $factor,
            self::derivedPrefix($prefix),
            $quality
        );
    }

    /**
     * @param iterable<string> $files
     */
    public function resize(iterable $files): void
    {
        foreach ($files as $file) {
            $this->filename = $file;
            $this->target = $this->target_dir.$file;
            if ($this->filename !== '' && file_exists($this->target)) {
                $this->create();
                foreach ($this->deriv as $item) {
                    $this->makeDerived(
                        self::derivedPrefix($item[0]),
                        $item[1],
                        $item[2]
                    );
                }
                $this->destroy($this->orig);
            }
        }
    }

    public function spawn(float|int $newX, float|int $newY, string $prefix, int $quality): void
    {
        $newX = max(1, (int) floor($newX));
        $newY = max(1, (int) floor($newY));
        if (!$this->orig instanceof \GdImage) {
            throw new \RuntimeException('No source image loaded');
        }

        $img = imagecreatetruecolor($newX, $newY);
        if (!$img instanceof \GdImage) {
            throw new \RuntimeException('Could not create resized image');
        }

        if (in_array($this->format, self::ALPHA_FORMATS, true)) {
            imagealphablending($img, false);
            imagesavealpha($img, true);
            $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefilledrectangle($img, 0, 0, $newX, $newY, $transparent);
            }
        } elseif ($this->format === 'gif') {
            // Preserve single-color transparency when present (animation is not kept).
            $transparentIndex = imagecolortransparent($this->orig);
            if ($transparentIndex >= 0) {
                $rgb = imagecolorsforindex($this->orig, $transparentIndex);
                $fill = imagecolorallocate($img, $rgb['red'], $rgb['green'], $rgb['blue']);
                if ($fill !== false) {
                    imagefill($img, 0, 0, $fill);
                    imagecolortransparent($img, $fill);
                }
            }
        }

        imagecopyresampled(
            $img,
            $this->orig,
            0,
            0,
            0,
            0,
            $newX,
            $newY,
            $this->origX,
            $this->origY
        );

        $rel = StoragePath::withDerivedPrefix($this->filename, self::derivedPrefix($prefix));
        $newTarget = $this->target_dir.$rel;
        $parent = dirname($newTarget);
        if ($parent !== '' && $parent !== '.' && !is_dir($parent)) {
            mkdir($parent, 0755, true);
        }
        $this->writeImage($img, $newTarget, $quality);
        $this->destroy($img);
    }

    /**
     * Remove original + known derivative prefixes (not a broad glob).
     *
     * @param iterable<string> $files
     *
     * @return bool|int
     */
    public function remove(iterable $files): bool|int
    {
        $success_arr = [];
        $all_files = [];

        $prefixes = [''];
        foreach ($this->deriv as $item) {
            $prefixes[] = self::derivedPrefix($item[0]);
        }
        foreach (['tn_', 'mid_', 'l_'] as $extra) {
            if (!in_array($extra, $prefixes, true)) {
                $prefixes[] = $extra;
            }
        }

        foreach ($files as $file) {
            $relative = StoragePath::normalizeRelative(urldecode((string) $file));
            if ($relative === '') {
                continue;
            }
            foreach ($prefixes as $prefix) {
                $candidate = $prefix === ''
                    ? $relative
                    : StoragePath::withDerivedPrefix($relative, $prefix);
                if ($candidate === '') {
                    continue;
                }
                $path = $this->target_dir.$candidate;
                if (is_file($path)) {
                    $all_files[] = $path;
                }
            }
        }

        foreach ($all_files as $file) {
            $success_arr[] = @unlink($file);
        }

        if ($success_arr === []) {
            $fileCount = 0;
            foreach ($files as $_) {
                $fileCount++;
            }

            return $fileCount > 0 ? 1 : 0;
        }

        if (in_array(false, $success_arr, true)) {
            return false;
        }

        return count($success_arr);
    }

    public function getMimeType(): string
    {
        $tmp = $_FILES['file']['tmp_name'] ?? '';
        if (!is_string($tmp) || $tmp === '') {
            return 'application/octet-stream';
        }
        $imgInfo = @getimagesize($tmp);
        if ($imgInfo !== false) {
            return $imgInfo['mime'];
        }

        // HEIC/HEIF: getimagesize often fails; finfo still reports the mime.
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($tmp);
            if (is_string($mime) && $mime !== '') {
                return $mime;
            }
        }

        return 'application/octet-stream';
    }

    /** @phpstan-impure */
    public function upload(): void
    {
        if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            $this->error .= 'Problem uploading file. No file received.';

            return;
        }

        $uploadError = (int) ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE);
        $originalName = (string) ($_FILES['file']['name'] ?? '');

        if ($uploadError !== UPLOAD_ERR_OK || $originalName === '') {
            $this->error .= $this->uploadErrorMessage($uploadError, $originalName);

            return;
        }

        // Client "name" can include paths or odd characters — never trust it on disk.
        $originalName = basename(str_replace("\0", '', $originalName));
        $name_array = explode('.', $originalName);
        $size = count($name_array);
        $ext = strtolower((string) $name_array[$size - 1]);
        $isHeic = in_array($ext, self::HEIC_EXTS, true);

        if ($isHeic) {
            if (!$this->imagickSupportsHeic()) {
                $this->error .= 'HEIC uploads require Imagick with HEIF/libheif support.';

                return;
            }
            $mimeType = $this->getMimeType();
            if (!$this->isHeicPayload((string) $_FILES['file']['tmp_name'], $mimeType)) {
                $this->error .= 'Invalid file format.';

                return;
            }
            $this->format = 'jpeg';
            $diskExt = 'jpg';
        } else {
            if (!isset(self::ALLOWED_TYPES[$ext])) {
                $this->error .= 'Invalid file format.';

                return;
            }

            if (!$this->gdSupportsFormat(self::formatFromExt($ext))) {
                $this->error .= 'Invalid file format.';

                return;
            }

            $mimeType = $this->getMimeType();
            if (self::ALLOWED_TYPES[$ext] !== $mimeType) {
                $this->error .= 'Invalid file format.';

                return;
            }

            $this->format = self::formatFromExt($ext);
            $diskExt = $ext;
        }

        if ($size > 2) {
            $name = implode('.', array_slice($name_array, 0, -1));
        } else {
            $name = $name_array[0];
        }
        $name = self::slugifyBasename($name);

        // Keep on-disk extension lowercase for consistency (JPG → jpg).
        $tmp = (string) $_FILES['file']['tmp_name'];
        $leaf = $name.'.'.$diskExt;
        $seed = is_file($tmp) ? (string) (md5_file($tmp) ?: $leaf) : $leaf;
        $dirRelative = '';
        if ($this->fs_depth > 0) {
            $category = $this->gallery !== ''
                ? StoragePath::sanitizeCategory($this->gallery)
                : 'images';
            if ($category === '') {
                $category = 'images';
            }
            $dirRelative = StoragePath::nestedDir($category, $seed, $this->fs_depth);
            try {
                StoragePath::ensureDirectory($this->target_dir, $dirRelative);
            } catch (\Throwable $e) {
                $this->error .= 'Internal error';

                return;
            }
        }

        $this->target = $this->target_dir.$dirRelative.$leaf;
        $i = 1;
        while (file_exists($this->target)) {
            $leaf = $name.'_'.$i++.'.'.$diskExt;
            $this->target = $this->target_dir.$dirRelative.$leaf;
        }
        $this->filename = substr($this->target, strlen($this->target_dir));

        if ($isHeic) {
            if (!$this->convertHeicToJpeg($tmp, $this->target)) {
                $this->error .= 'Internal error';
                @unlink($this->target);
                $this->filename = '';
                $this->target = '';
            }
        } elseif (!move_uploaded_file($tmp, $this->target)) {
            $this->error .= 'Internal error';
        }
    }

    public function getFile(): string
    {
        // Encode each path segment; keep slashes so nested relatives stay usable.
        $parts = explode('/', str_replace('\\', '/', $this->filename));

        return implode('/', array_map('rawurlencode', $parts));
    }

    public function getFileEncoded(): string
    {
        return htmlentities($this->filename);
    }

    public function getFsDepth(): int
    {
        return $this->fs_depth;
    }

    public function getError(): string
    {
        return $this->error;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function getDimensions(): array
    {
        return [$this->origX, $this->origY];
    }

    private static function formatFromExt(string $ext): string
    {
        return match ($ext) {
            'png' => 'png',
            'gif' => 'gif',
            'webp' => 'webp',
            'avif' => 'avif',
            default => 'jpeg',
        };
    }

    private function detectFormat(string $path): string
    {
        $info = @getimagesize($path);
        if (is_array($info)) {
            $mime = (string) ($info['mime'] ?? '');
            if (isset(self::MIME_TO_FORMAT[$mime])) {
                return self::MIME_TO_FORMAT[$mime];
            }
        }

        return self::formatFromExt(strtolower(pathinfo($path, PATHINFO_EXTENSION)));
    }

    private function gdSupportsFormat(string $format): bool
    {
        return match ($format) {
            'png' => function_exists('imagecreatefrompng') && function_exists('imagepng'),
            'gif' => function_exists('imagecreatefromgif') && function_exists('imagegif'),
            'webp' => function_exists('imagecreatefromwebp') && function_exists('imagewebp'),
            'avif' => function_exists('imagecreatefromavif') && function_exists('imageavif'),
            default => function_exists('imagecreatefromjpeg') && function_exists('imagejpeg'),
        };
    }

    private function uploadErrorMessage(int $code, string $name): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Problem uploading file. File exceeds the server size limit'
                .' (upload_max_filesize='.ini_get('upload_max_filesize')
                .', post_max_size='.ini_get('post_max_size').').',
            UPLOAD_ERR_PARTIAL => 'Problem uploading file. Upload was interrupted.',
            UPLOAD_ERR_NO_FILE => 'Problem uploading file. Empty file?',
            UPLOAD_ERR_NO_TMP_DIR => 'Problem uploading file. Missing temporary folder.',
            UPLOAD_ERR_CANT_WRITE => 'Problem uploading file. Failed to write to disk.',
            UPLOAD_ERR_EXTENSION => 'Problem uploading file. Blocked by a PHP extension.',
            default => $name === ''
                ? 'Problem uploading file. Empty file?'
                : 'Problem uploading file. Upload error code '.$code.'.',
        };
    }

    private function imagickSupportsHeic(): bool
    {
        if (!extension_loaded('imagick') || !class_exists(\Imagick::class)) {
            return false;
        }

        try {
            $formats = array_map(
                'strtoupper',
                array_merge(
                    \Imagick::queryFormats('HEIC'),
                    \Imagick::queryFormats('HEIF')
                )
            );

            return in_array('HEIC', $formats, true) || in_array('HEIF', $formats, true);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Confirm payload is HEIC/HEIF via mime and/or Imagick identify.
     * Some hosts report application/octet-stream for .heic uploads.
     */
    private function isHeicPayload(string $path, string $mime): bool
    {
        if (in_array($mime, self::HEIC_MIMES, true)) {
            return true;
        }

        if ($mime !== 'application/octet-stream' && $mime !== '') {
            return false;
        }

        if (!$this->imagickSupportsHeic()) {
            return false;
        }

        try {
            $im = new \Imagick();
            $im->pingImage($path);
            $fmt = strtoupper($im->getImageFormat());
            $im->clear();
            $im->destroy();

            return in_array($fmt, ['HEIC', 'HEIF'], true);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Convert an uploaded HEIC/HEIF file to JPEG at $dest (first frame only).
     */
    private function convertHeicToJpeg(string $source, string $dest): bool
    {
        if (!$this->imagickSupportsHeic()) {
            return false;
        }

        try {
            $im = new \Imagick();
            $im->readImage($source);
            $im->setIteratorIndex(0);
            $frame = $im->getImage();
            $im->clear();
            $im->destroy();

            // Flatten onto white — HEIC often has no useful alpha for JPEG.
            if ($frame->getImageAlphaChannel()) {
                $frame->setImageBackgroundColor(new \ImagickPixel('white'));
                $frame->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
                $frame = $frame->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
            }

            $frame->setImageFormat('jpeg');
            $frame->setImageCompressionQuality($this->quality);
            $ok = $frame->writeImage($dest);
            $frame->clear();
            $frame->destroy();

            return $ok;
        } catch (\Throwable) {
            return false;
        }
    }

    private function writeImage(\GdImage $img, string $path, int $quality): void
    {
        $ok = match ($this->format) {
            'png' => imagepng(
                $img,
                $path,
                (int) max(0, min(9, (int) round((100 - $quality) / 10)))
            ),
            'gif' => imagegif($img, $path),
            'webp' => imagewebp($img, $path, max(0, min(100, $quality))),
            'avif' => imageavif($img, $path, max(0, min(100, $quality))),
            default => imagejpeg($img, $path, max(0, min(100, $quality))),
        };

        if ($ok === false) {
            throw new \RuntimeException('Could not write '.$this->format.' image: '.$path);
        }
    }
}

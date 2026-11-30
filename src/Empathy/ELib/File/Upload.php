<?php

declare(strict_types=1);

namespace Empathy\ELib\File;

use Empathy\MVC\Config;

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


/**
 * Generic (non-image) upload into nested public_html/uploads/{category}/… paths.
 * Defaults match historical CMS audio: category `audio`, extension `mp3`.
 */
class Upload
{
    public string $error = '';

    public string $target = '';

    public string $target_dir = '';

    public string $file = '';

    public string $filename = '';

    private string $category = 'audio';

    /** @var list<string> */
    private array $allowedExtensions = ['mp3'];

    private int $fsDepth = StoragePath::DEFAULT_DEPTH;

    /**
     * @param list<string>|null $allowedExtensions lowercase, no dots; null = mp3 only
     */
    public function __construct(
        bool $upload = true,
        string $category = 'audio',
        ?array $allowedExtensions = null,
        int $fsDepth = StoragePath::DEFAULT_DEPTH
    ) {
        $this->file = '';
        $this->error = '';
        $this->target = '';
        $this->filename = '';
        $this->target_dir = Config::get('DOC_ROOT').'/public_html/uploads/';
        $this->category = StoragePath::sanitizeCategory($category);
        if ($this->category === '') {
            $this->category = 'files';
        }
        if ($allowedExtensions !== null) {
            $this->allowedExtensions = array_values(array_filter(array_map(
                static fn ($e) => strtolower(ltrim((string) $e, '.')),
                $allowedExtensions
            ), static fn (string $e) => $e !== ''));
        }
        if ($this->allowedExtensions === []) {
            $this->allowedExtensions = ['mp3'];
        }
        $this->fsDepth = max(0, $fsDepth);
        if ($upload) {
            $this->upload();
        }
    }

    public function getFile(): string
    {
        return $this->file;
    }

    public function getFileNameEncoded(): string
    {
        return htmlentities($this->filename);
    }

    public function getError(): string
    {
        return $this->error;
    }

    public function upload(): void
    {
        if (!isset($_FILES['file']['name']) || ($_FILES['file']['name'] === '')) {
            $this->error .= 'Problem uploading file. Empty file?';

            return;
        }

        $originalName = basename(str_replace("\0", '', (string) $_FILES['file']['name']));
        $name_array = explode('.', $originalName);
        $size = count($name_array);
        $ext = strtolower((string) $name_array[$size - 1]);

        if (!in_array($ext, $this->allowedExtensions, true)) {
            $this->error .= 'Invalid file format.';

            return;
        }

        if ($size > 2) {
            $name = implode('.', array_slice($name_array, 0, -1));
        } else {
            $name = (string) $name_array[0];
        }
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?? 'upload';
        $name = trim($name, '._-');
        if ($name === '') {
            $name = 'upload';
        }

        $tmp = (string) ($_FILES['file']['tmp_name'] ?? '');
        $leaf = $name.'.'.$ext;
        $seed = ($tmp !== '' && is_file($tmp)) ? (string) (md5_file($tmp) ?: $leaf) : $leaf;

        $dirRelative = '';
        if ($this->fsDepth > 0) {
            $dirRelative = StoragePath::nestedDir($this->category, $seed, $this->fsDepth);
            try {
                StoragePath::ensureDirectory($this->target_dir, $dirRelative);
            } catch (\Throwable) {
                $this->error .= 'Internal error';

                return;
            }
        } else {
            $dirRelative = $this->category.'/';
            try {
                StoragePath::ensureDirectory($this->target_dir, $dirRelative);
            } catch (\Throwable) {
                $this->error .= 'Internal error';

                return;
            }
        }

        $this->target = $this->target_dir.$dirRelative.$leaf;
        $i = 1;
        while (file_exists($this->target)) {
            $leaf = $name.'_'.$i++.'.'.$ext;
            $this->target = $this->target_dir.$dirRelative.$leaf;
        }

        $this->filename = $leaf;
        $this->file = substr($this->target, strlen($this->target_dir));

        if ($tmp === '' || !move_uploaded_file($tmp, $this->target)) {
            $this->error .= 'Internal error';
        }
    }

    /**
     * @param iterable<string> $files relative paths as stored in DB
     *
     * @return bool|int
     */
    public function remove(iterable $files): bool|int
    {
        $success_arr = [];
        $all_files = [];

        foreach ($files as $file) {
            $relative = StoragePath::normalizeRelative((string) $file);
            if ($relative === '') {
                continue;
            }
            $path = $this->target_dir.$relative;
            if (is_file($path)) {
                $all_files[] = $path;
                continue;
            }
            // Legacy glob for odd historical paths.
            $matched = glob($this->target_dir.$relative);
            if (is_array($matched)) {
                $all_files = array_merge($all_files, $matched);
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
}

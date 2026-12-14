<?php

namespace App\Support;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

/**
 * A Filesystem whose atomic replace() survives concurrent writers on Windows.
 *
 * On POSIX, rename() atomically overwrites the target even while it is open. On
 * Windows it fails with "Access is denied (code: 5)" when another process is
 * writing or require-ing the target. After compiled views are wiped (deploy
 * runs optimize:clear), the dashboard's parallel Livewire island requests make
 * Blaze compile the same Flux components at the same moment, and the failed
 * rename turned into a 500.
 */
class RaceSafeFilesystem extends Filesystem
{
    private const MOVE_ATTEMPTS = 5;

    private const RETRY_DELAY_MICROSECONDS = 50_000;

    /**
     * Write the content to a temporary file and move it over the target.
     *
     * A failed move is ignored only when the target already holds exactly this
     * content, meaning another process won the race with identical output.
     *
     * @param  string  $path
     * @param  string  $content
     * @param  int|null  $mode
     *
     * @throws RuntimeException when the target still differs after every attempt.
     */
    public function replace($path, $content, $mode = null): void
    {
        // If the path already exists and is a symlink, get the real path...
        clearstatcache(true, $path);

        $path = realpath($path) ?: $path;

        $tempPath = tempnam(dirname($path), basename($path));

        $moved = false;

        try {
            // Fix permissions of tempPath because `tempnam()` creates it with permissions set to 0600...
            if (! is_null($mode)) {
                @chmod($tempPath, $mode);
            } else {
                @chmod($tempPath, 0777 - umask());
            }

            file_put_contents($tempPath, $content);

            for ($attempt = 1; $attempt <= self::MOVE_ATTEMPTS; $attempt++) {
                if ($moved = $this->moveIntoPlace($tempPath, $path)) {
                    return;
                }

                if ($this->alreadyContains($path, $content)) {
                    return;
                }

                if ($attempt < self::MOVE_ATTEMPTS) {
                    usleep(self::RETRY_DELAY_MICROSECONDS);
                }
            }

            throw new RuntimeException("Unable to move [{$tempPath}] into place at [{$path}].");
        } finally {
            // Once moved, the temporary name is free for another process to reuse.
            if (! $moved) {
                @unlink($tempPath);
            }
        }
    }

    /**
     * Rename the temporary file over the target, without raising a warning.
     */
    protected function moveIntoPlace(string $from, string $to): bool
    {
        return @rename($from, $to);
    }

    /**
     * Whether the target file already holds exactly the given content.
     */
    private function alreadyContains(string $path, string $content): bool
    {
        clearstatcache(true, $path);

        if (! is_file($path)) {
            return false;
        }

        // The winning process may still hold the file, so a failed read is not an error.
        $existing = @hash_file('xxh128', $path);

        return $existing !== false && hash_equals(hash('xxh128', $content), $existing);
    }
}

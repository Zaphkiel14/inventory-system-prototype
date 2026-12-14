<?php

use App\Support\RaceSafeFilesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\Compilers\Compiler;

/*
 * On Windows, renaming over a compiled view that another request just wrote
 * fails with "Access is denied". A failed rename is simulated through the
 * moveIntoPlace() seam, so these run on any OS.
 */

beforeEach(function () {
    $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'race-safe-filesystem-test-'.Str::random(12);
    File::makeDirectory($this->directory);
    $this->target = $this->directory.DIRECTORY_SEPARATOR.'view.php';
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

function filesystemWithFailingMove(): RaceSafeFilesystem
{
    return new class extends RaceSafeFilesystem
    {
        public int $moveAttempts = 0;

        protected function moveIntoPlace(string $from, string $to): bool
        {
            $this->moveAttempts++;

            return false;
        }
    };
}

/** Every file in the directory, temp files included. */
function filesIn(string $directory): array
{
    return array_values(array_diff(scandir($directory), ['.', '..']));
}

it('replaces the content of a file', function () {
    file_put_contents($this->target, 'old');

    (new RaceSafeFilesystem)->replace($this->target, 'new');

    expect(file_get_contents($this->target))->toBe('new')
        ->and(filesIn($this->directory))->toBe(['view.php']);
});

it('accepts a failed move when the target already holds the same content', function () {
    file_put_contents($this->target, 'compiled');
    $files = filesystemWithFailingMove();

    $files->replace($this->target, 'compiled');

    expect($files->moveAttempts)->toBeGreaterThan(0)
        ->and(file_get_contents($this->target))->toBe('compiled')
        ->and(filesIn($this->directory))->toBe(['view.php']);
});

it('retries, then throws, when the move fails and the target holds different content', function () {
    file_put_contents($this->target, 'stale');
    $files = filesystemWithFailingMove();

    expect(fn () => $files->replace($this->target, 'fresh'))->toThrow(RuntimeException::class);

    expect($files->moveAttempts)->toBeGreaterThan(1)
        ->and(file_get_contents($this->target))->toBe('stale')
        ->and(filesIn($this->directory))->toBe(['view.php']);
});

it('is the filesystem the app and the Blade compiler write through', function () {
    $files = app('files');
    $compilerFiles = (new ReflectionProperty(Compiler::class, 'files'))->getValue(app('blade.compiler'));

    expect($files)->toBeInstanceOf(RaceSafeFilesystem::class)
        ->and($compilerFiles)->toBe($files);
});

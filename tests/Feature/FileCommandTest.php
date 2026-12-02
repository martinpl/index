<?php

use App\Entries\File;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File as Filesystem;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\artisan;

/**
 * Write a file with the given name and contents to a temporary directory, returning its path.
 */
function temporaryFile(string $name, string $contents): string
{
    $directory = sys_get_temp_dir().'/file-command-test';
    Filesystem::ensureDirectoryExists($directory);
    Filesystem::put("$directory/$name", $contents);

    return "$directory/$name";
}

afterEach(function () {
    Filesystem::deleteDirectory(sys_get_temp_dir().'/file-command-test');
});

test('imports files into the file library', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $image = UploadedFile::fake()->image('beach.jpg', 640, 480);
    $path = temporaryFile('beach.jpg', $image->getContent());

    artisan('file:import', ['files' => [$path], '--alt' => 'A sandy beach', '--user' => $user->id, '--owner' => 'plugins/importer'])
        ->expectsOutput("Imported [$path] as file [1].")
        ->assertSuccessful();

    $file = File::sole();

    expect($file->only(['name', 'user_id', 'owner']))->toBe(['name' => 'beach', 'user_id' => $user->id, 'owner' => 'plugins/importer'])
        ->and([$file->alt(), $file->mimeType(), $file->width(), $file->height()])->toBe(['A sandy beach', 'image/jpeg', 640, 480]);
    Storage::disk('public')->assertExists($file->filePath());
    expect($path)->toBeFile();
});

test('imports the valid files and reports the others', function () {
    Storage::fake('public');
    $image = UploadedFile::fake()->image('beach.jpg');
    $valid = temporaryFile('beach.jpg', $image->getContent());
    $html = temporaryFile('page.html', '<!DOCTYPE html><html><body>Hello</body></html>');

    artisan('file:import', ['files' => ['missing.jpg', $html, $valid]])
        ->expectsOutput('File [missing.jpg] does not exist.')
        ->expectsOutput('Files of type [text/html] may not be added to the file library.')
        ->expectsOutput("Imported [$valid] as file [1].")
        ->assertFailed();

    expect(File::count())->toBe(1);
});

test('does not import files for an unknown user', function () {
    artisan('file:import', ['files' => ['beach.jpg'], '--user' => 999])
        ->expectsOutput('The selected user is invalid.')
        ->assertFailed();
});

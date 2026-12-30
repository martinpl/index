<?php

namespace App\Entries;

use App\Facades\Filter;
use App\Facades\ImageSizes;
use App\Jobs\GenerateImageSizes;
use App\Models\Entry;
use App\Models\FileUsage;
use App\Models\InternalEntry;
use App\Terms\FileFolder;
use Database\Factories\FileFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * A file in the file library, like an image or a document, kept as an entry with the path of the file as its content,
 * and the details of the file in its meta, like `mime_type`, `metadata` (its `filesize`, and the `width` and `height` of images) and `alt`.
 *
 * Files always have the `internal` status, so they are not served as pages nor counted as the entries of their authors.
 *
 * @property string|null $content
 *
 * @method static Builder<static> ofType(string $type)
 * @method static Builder<static> inFolder(FileFolder|int|null $folder)
 */
#[UseFactory(FileFactory::class)]
class File extends InternalEntry
{
    public static string $type = 'file';

    /**
     * The disk the files are stored on.
     */
    const DISK = 'public';

    /**
     * The types files are grouped by, matching the first part of their MIME type, with archives of the `ARCHIVES` MIME types,
     * and documents for the rest.
     */
    const TYPES = ['image', 'video', 'audio', 'document', 'archive'];

    /**
     * The MIME types of archives, like ZIP files.
     */
    const ARCHIVES = [
        'application/zip', 'application/x-zip-compressed', 'application/x-7z-compressed', 'application/vnd.rar', 'application/x-rar-compressed',
        'application/x-tar', 'application/gzip', 'application/x-gzip', 'application/x-bzip2', 'application/x-xz',
    ];

    /**
     * The MIME types of the images resized to the registered image sizes, keeping their format, and the animation of GIFs.
     */
    const RESIZABLE = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];

    /**
     * The MIME types of the images the dashboard resizes in the browser while they upload, as browsers cannot encode AVIF images
     * nor keep the animation of GIFs.
     */
    const BROWSER_RESIZABLE = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * The minutes the server waits for the browser to send the sizes of an image it resizes, before resizing it to the ones still missing.
     */
    const BROWSER_RESIZE_MINUTES = 2;

    /**
     * The focus point of images without one, their centre.
     */
    const CENTRE = ['x' => 50, 'y' => 50];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...parent::casts(), 'content' => 'json'];
    }

    /**
     * @return array{name?: string, slug?: string, icon?: string, can?: string, listing?: string, editor?: string, menu_position?: int}
     */
    public static function config(): array
    {
        return [
            'name' => 'File',
            'icon' => 'lucide-files',
            'can' => 'entries.file.manage',
            'listing' => 'pages::dashboard.files',
            'editor' => 'pages::dashboard.files',
            'menu_position' => 20,
        ];
    }

    /**
     * Describe files in the JSON API by their type, size and alternative text, giving images the `img` tag `@image` renders as
     * their content, or the URLs and dimensions of their sizes when the request asks for them with `content=structure`.
     */
    public static function registered(array $type): void
    {
        Filter::add("api.entry.{$type['key']}", fn (array $data, File $file, Request $request): array => [
            ...$data,
            'content' => match (true) {
                $request->query('content') === 'structure' => $file->sizes(),
                $file->isImage() => $file->img()->toHtml(),
                default => null,
            },
            'mime_type' => $file->mimeType(),
            'file_type' => $file->fileType(),
            'file_size' => $file->fileSize(),
            'width' => $file->width(),
            'height' => $file->height(),
            'alt' => $file->alt(),
        ]);
    }

    /**
     * Where the file is chosen, like in the content or thumbnail of entries, or in settings.
     *
     * @return HasMany<FileUsage, $this>
     */
    public function usages(): HasMany
    {
        return $this->hasMany(FileUsage::class, 'file_id');
    }

    /**
     * The folders the file is in, which is one at most.
     *
     * @return BelongsToMany<FileFolder, $this>
     */
    public function folders(): BelongsToMany
    {
        return $this->termsOf(FileFolder::class);
    }

    /**
     * The folder the file is in, or null when it is in none.
     */
    public function folder(): ?FileFolder
    {
        return $this->folders->first();
    }

    /**
     * Move the file into the given folder, or out of any folder when none is given.
     */
    public function moveTo(?FileFolder $folder): void
    {
        $this->folders()->detach($this->folders()->pluck($this->folders()->getRelated()->getQualifiedKeyName()));

        if ($folder) {
            $this->folders()->attach($folder);
        }

        $this->unsetRelation('folders');
    }

    /**
     * The extensions of the files that may be added to the file library, which plugins may change through the `file.extensions` filter.
     *
     * Files are stored with the extension guessed from their contents, so a file can only be added when that extension is listed.
     *
     * @return list<string>
     */
    public static function extensions(): array
    {
        return Filter::apply('file.extensions', [
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg',
            'mp4', 'webm', 'mov',
            'mp3', 'wav', 'ogg', 'm4a',
            'pdf', 'txt', 'csv', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'zip',
        ]);
    }

    /**
     * The validation rules of a file uploaded to the file library.
     *
     * @return list<string>
     */
    public static function uploadRules(): array
    {
        return ['required', 'file', 'mimes:'.implode(',', static::extensions())];
    }

    /**
     * The path of the file on the disk, which is the content of the entry.
     */
    public function filePath(): ?string
    {
        return $this->content;
    }

    public function fileName(): string
    {
        return basename((string) $this->filePath());
    }

    /**
     * The URL of the file, as files have no page of their own.
     */
    public function url(): string
    {
        return Storage::disk(self::DISK)->url((string) $this->filePath());
    }

    public function mimeType(): string
    {
        return $this->getMeta('mime_type', 'application/octet-stream');
    }

    /**
     * The size of the file in bytes.
     */
    public function fileSize(): ?int
    {
        return $this->getMeta('metadata', [])['filesize'] ?? null;
    }

    public function width(): ?int
    {
        return $this->getMeta('metadata', [])['width'] ?? null;
    }

    public function height(): ?int
    {
        return $this->getMeta('metadata', [])['height'] ?? null;
    }

    /**
     * The longest side the image is still to be shrunk to in the background, in pixels, or null when it is kept as it is, like
     * the images added before the site had a maximum image size.
     */
    public function shrinkTo(): ?int
    {
        return $this->getMeta('metadata', [])['shrink_to'] ?? null;
    }

    /**
     * Record that the image is not to be shrunk any more, with the size and dimensions it has since, if it was.
     *
     * @param  array{filesize?: int, width?: int, height?: int}  $shrunk
     */
    public function recordShrunk(array $shrunk = []): void
    {
        // Read again, as the sizes resized in the browser may be recorded meanwhile.
        $this->unsetRelation('meta');

        $this->setMeta('metadata', Arr::except([...$this->getMeta('metadata', []), ...$shrunk], 'shrink_to'), 'core');
    }

    /**
     * Whether the file is an image of known dimensions that can be resized to the registered image sizes.
     */
    public function hasSizes(): bool
    {
        return in_array($this->mimeType(), self::RESIZABLE, true) && $this->width() && $this->height();
    }

    /**
     * Whether the dashboard resizes the image in the browser, as browsers can encode images of its type.
     */
    public function isBrowserResizable(): bool
    {
        return in_array($this->mimeType(), self::BROWSER_RESIZABLE, true);
    }

    /**
     * The sizes the image was resized to, as `recordSizes` records them, keyed by the registered image size, with the signature
     * of the size it was resized for and, unless the image is not larger than the size, the `path`, `width` and `height` of the
     * resized image. See `sizes` for their URLs.
     *
     * @return array<string, array{signature: string}|array{signature: string, path: string, width: int, height: int}>
     */
    public function recordedSizes(): array
    {
        return $this->getMeta('metadata', [])['sizes'] ?? [];
    }

    /**
     * The directory of the resized images on the disk, beside the file, e.g. `files/2026/11/sizes/photo.jpg`.
     */
    public function sizesDirectory(): string
    {
        $path = $this->filePath();

        return dirname($path).'/sizes/'.basename($path);
    }

    /**
     * The registered image sizes the image was not resized to yet, or since they changed.
     *
     * @return list<string>
     */
    public function missingSizes(): array
    {
        if (! $this->hasSizes()) {
            return [];
        }

        $sizes = $this->recordedSizes();

        return array_keys(array_filter(
            ImageSizes::list()->all(),
            fn (array $size, string $key): bool => ($sizes[$key]['signature'] ?? null) !== $this->sizeSignature($size),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * The signature of the image resized to the registered size, which is the size's own, with the focus point of the image for
     * cropped sizes, so the image is resized again when either changes, like `300x300-crop@25,60`.
     *
     * @param  array{signature: string, crop: bool}  $size
     */
    public function sizeSignature(array $size): string
    {
        $focus = $this->focus();

        return $size['crop'] && $this->hasFocus() ? "{$size['signature']}@{$focus['x']},{$focus['y']}" : $size['signature'];
    }

    /**
     * The path of the image resized to the size and dimensions, in the sizes directory, with the focus point of cropped sizes,
     * so their URL changes with it, like `thumbnail-300x300.jpg` or `thumbnail-300x300-25-60.jpg`.
     *
     * @param  array{key: string, crop: bool}  $size
     */
    public function sizePath(array $size, int $width, int $height): string
    {
        $focus = $this->focus();
        $suffix = $size['crop'] && $this->hasFocus() ? "-{$focus['x']}-{$focus['y']}" : '';

        return $this->sizesDirectory()."/{$size['key']}-{$width}x{$height}$suffix.".pathinfo((string) $this->filePath(), PATHINFO_EXTENSION);
    }

    /**
     * The point of the image kept in view when it is cropped, in percents of its width and height, its centre unless set.
     *
     * @return array{x: int, y: int}
     */
    public function focus(): array
    {
        return $this->getMeta('focus', self::CENTRE);
    }

    /**
     * Whether the image has a focus point other than its centre.
     */
    public function hasFocus(): bool
    {
        return $this->focus() !== self::CENTRE;
    }

    /**
     * Set the point of the image kept in view when it is cropped, in percents of its width and height, cropping its cropped sizes
     * again around it in the background.
     *
     * @param  bool  $resizedInBrowser  Whether the browser crops the image again first, so it is cropped in the background only later.
     * @return bool Whether the focus point changed.
     */
    public function setFocus(int $x, int $y, bool $resizedInBrowser = false): bool
    {
        $focus = ['x' => max(0, min(100, $x)), 'y' => max(0, min(100, $y))];

        if ($focus === $this->focus()) {
            return false;
        }

        $this->setMeta('focus', $focus === self::CENTRE ? null : $focus, 'core');
        $this->generateMissingSizes($resizedInBrowser);

        return true;
    }

    /**
     * The focus point within the image resized to the given size, in percents of its width and height, which moves within the
     * area cropped for cropped sizes.
     *
     * @return array{x: float|int, y: float|int}
     */
    protected function focusIn(string $size): array
    {
        $focus = $this->focus();
        $width = $this->width();
        $height = $this->height();

        if (! $width || ! $height || ! isset($this->sizes()[$size]) || ! $area = ImageSizes::cropArea($size, $width, $height, $focus)) {
            return $focus;
        }

        return [
            'x' => round(max(0, min(100, ($width * $focus['x'] / 100 - $area['x']) / $area['width'] * 100)), 1),
            'y' => round(max(0, min(100, ($height * $focus['y'] / 100 - $area['y']) / $area['height'] * 100)), 1),
        ];
    }

    /**
     * Resize the image to the sizes it is missing in the background, like sizes registered by a theme after it was added, and shrink
     * it when it was uploaded larger than the maximum image size. The image is resized once at a time, so the sizes it is missing
     * meanwhile are not resized again before then.
     *
     * @param  bool  $resizedInBrowser  Whether the browser resizes the image first, so it is resized only `BROWSER_RESIZE_MINUTES` later,
     *                                  to the sizes the browser does not send by then, unless the browser cannot resize images of its type.
     */
    public function generateMissingSizes(bool $resizedInBrowser = false): void
    {
        if ($this->missingSizes() || $this->shrinkTo()) {
            GenerateImageSizes::dispatch($this)->delay($resizedInBrowser && $this->isBrowserResizable() ? now()->addMinutes(self::BROWSER_RESIZE_MINUTES) : null);

            // Resized now when the queue is sync.
            $this->unsetRelation('meta');
        }
    }

    /**
     * Record the images the image was resized to, or the sizes it is not resized to as it is not larger than them, keyed by their size,
     * deleting the resized images they replace.
     *
     * @param  array<string, array{signature: string}|array{signature: string, path: string, width: int, height: int}>  $resized
     */
    public function recordSizes(array $resized): void
    {
        // Read again, as the image may be resized meanwhile, like in the browser and on the server.
        $this->unsetRelation('meta');
        $sizes = $this->recordedSizes();

        foreach ($resized as $key => $size) {
            $previous = $sizes[$key]['path'] ?? null;

            if ($previous && $previous !== ($size['path'] ?? null)) {
                Storage::disk(self::DISK)->delete($previous);
            }

            $sizes[$key] = $size;
        }

        $this->setMeta('metadata', [...$this->getMeta('metadata', []), 'sizes' => $sizes], 'core');
    }

    /**
     * The URL and dimensions of the images the image was resized to, keyed by their size.
     *
     * @return array<string, array{url: string, width: int, height: int}>
     */
    public function sizes(): array
    {
        $images = [];

        foreach ($this->recordedSizes() as $size => $resized) {
            if (isset($resized['path'])) {
                $images[$size] = ['url' => Storage::disk(self::DISK)->url($resized['path']), 'width' => $resized['width'], 'height' => $resized['height']];
            }
        }

        return $images;
    }

    /**
     * The URL and dimensions of the image resized to the given image size, `large` by default, or of the original image for the `full` size,
     * the sizes the image is not larger than, and the sizes it is not resized to yet, which it is resized to in the background.
     *
     * @return array{url: string, width: int|null, height: int|null}
     */
    public function sized(string $size = 'large'): array
    {
        $this->generateMissingSizes();

        return $this->sizes()[$size] ?? ['url' => $this->url(), 'width' => $this->width(), 'height' => $this->height()];
    }

    /**
     * The URL of the image resized to the given image size, or of the original image when it is not resized to it.
     */
    public function sizeUrl(string $size = 'large'): string
    {
        return $this->sized($size)['url'];
    }

    /**
     * The `img` tag of the image resized to the given image size, `large` by default, with the `srcset` of its other sizes of the same
     * aspect ratio, its alternative text, lazy loading, and the `object-position` of its focus point, for images covering their box.
     * The given attributes replace these, removed when `false` or `null`, but for a `null` `alt`, and the `sizes` go with the `srcset`,
     * like for images shown at a fixed size with `['srcset' => false]`.
     *
     * @param  array<string, scalar|null>  $attributes
     */
    public function img(string $size = 'large', array $attributes = []): HtmlString
    {
        $image = $this->sized($size);

        $srcset = $this->srcset($image);
        $focus = $this->hasFocus() ? $this->focusIn($size) : null;

        $attributes = [
            'src' => $image['url'],
            'srcset' => $srcset,
            'sizes' => $srcset ? "(max-width: {$image['width']}px) 100vw, {$image['width']}px" : null,
            'width' => $image['width'],
            'height' => $image['height'],
            'loading' => 'lazy',
            'decoding' => 'async',
            'style' => $focus ? "object-position: {$focus['x']}% {$focus['y']}%" : null,
            ...$attributes,
            'alt' => $attributes['alt'] ?? $this->alt() ?? '',
        ];

        if (! $attributes['srcset']) {
            $attributes['sizes'] = null;
        }

        $html = collect($attributes)
            ->reject(fn (mixed $value): bool => $value === false || $value === null)
            ->map(fn (mixed $value, string $key): string => $value === true ? e($key) : e($key).'="'.e($value).'"')
            ->implode(' ');

        return new HtmlString("<img $html />");
    }

    /**
     * The `img` tag of the image, given as a file or the ID of one, like `@image($entry->thumbnail(), 'thumbnail')` renders it,
     * or nothing when it is not an image or was deleted.
     *
     * @param  array<string, scalar|null>  $attributes
     */
    public static function imageTag(self|int|string|null $file, string $size = 'large', array $attributes = []): HtmlString
    {
        if (! $file instanceof self) {
            $file = filled($file) ? static::query()->ofType('image')->find($file) : null;
        }

        return $file?->isImage() ? $file->img($size, $attributes) : new HtmlString('');
    }

    /**
     * The `srcset` of the original image and its resized images of the same aspect ratio as the given one, by their width,
     * or null when there is no other.
     *
     * @param  array{url: string, width: int|null, height: int|null}  $image
     */
    protected function srcset(array $image): ?string
    {
        if (! $image['width'] || ! $image['height']) {
            return null;
        }

        $candidates = collect($this->sizes())
            ->push(['url' => $this->url(), 'width' => $this->width(), 'height' => $this->height()])
            ->filter(fn (array $candidate): bool => $candidate['width'] && $candidate['height'] && $this->hasSameRatio($candidate, $image))
            ->sortBy('width')
            ->unique('width');

        return $candidates->count() > 1
            ? $candidates->map(fn (array $candidate): string => "{$candidate['url']} {$candidate['width']}w")->implode(', ')
            : null;
    }

    /**
     * Whether the images have the same aspect ratio, but for the rounding of their dimensions, comparing them at the width of the smaller one.
     *
     * @param  array{width: int, height: int}  $image
     * @param  array{width: int, height: int}  $other
     */
    protected function hasSameRatio(array $image, array $other): bool
    {
        [$smaller, $larger] = $image['width'] <= $other['width'] ? [$image, $other] : [$other, $image];

        return abs($larger['height'] * $smaller['width'] / $larger['width'] - $smaller['height']) <= 1;
    }

    /**
     * The alternative text describing the image for people who cannot see it.
     */
    public function alt(): ?string
    {
        return $this->getMeta('alt');
    }

    /**
     * The type of the file, one of the `TYPES`.
     */
    public function fileType(): string
    {
        return static::typeOf($this->mimeType());
    }

    public function isImage(): bool
    {
        return $this->fileType() === 'image';
    }

    /**
     * The type of files of the given MIME type, one of the `TYPES`.
     */
    public static function typeOf(string $mimeType): string
    {
        $type = strstr($mimeType, '/', true);

        return match (true) {
            in_array($type, ['image', 'video', 'audio'], true) => $type,
            in_array($mimeType, self::ARCHIVES, true) => 'archive',
            default => 'document',
        };
    }

    /**
     * Delete the entry with its file and resized images, as files are not trashed but deleted permanently.
     */
    protected function performDeleteOnModel(): void
    {
        $path = $this->filePath();
        $sizesDirectory = $this->sizesDirectory();

        $this->forceDeleting = true;
        parent::performDeleteOnModel();
        $this->forceDeleting = false;

        if ($path) {
            Storage::disk(self::DISK)->delete($path);
            Storage::disk(self::DISK)->deleteDirectory($sizesDirectory);
        }
    }

    /**
     * Scope to the files directly in the given folder, or to the files in no folder when none is given.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inFolder(Builder $query, FileFolder|int|null $folder): void
    {
        if ($folder === null) {
            $query->doesntHave('folders');

            return;
        }

        $query->whereHas('folders', fn (Builder $query) => $query->whereKey($folder instanceof FileFolder ? $folder->getKey() : $folder));
    }

    /**
     * Scope to files of the given type, one of the `TYPES`.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ofType(Builder $query, string $type): void
    {
        if ($type === 'archive') {
            $query->where(function (Builder $query): void {
                foreach (self::ARCHIVES as $mimeType) {
                    $query->orWhere(fn (Builder $query) => $query->whereMeta('mime_type', $mimeType));
                }
            });

            return;
        }

        if ($type !== 'document') {
            $query->whereMeta('mime_type', 'like', "$type/%");

            return;
        }

        foreach (['image', 'video', 'audio'] as $other) {
            $query->whereMeta('mime_type', 'not like', "$other/%");
        }

        foreach (self::ARCHIVES as $mimeType) {
            $query->whereMeta('mime_type', '!=', $mimeType);
        }
    }
}

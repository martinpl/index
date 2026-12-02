<?php

namespace App\Blocks;

use App\Entries\File;
use App\Schema\FilePicker;
use App\Schema\Text;
use Illuminate\Contracts\View\View;

class Image extends Block
{
    public static string $type = 'image';

    /**
     * @return array{name?: string, icon?: string, description?: string}
     */
    public static function config(): array
    {
        return ['icon' => 'lucide-image', 'description' => 'An image with an optional caption.'];
    }

    public static function schema(): array
    {
        return [
            FilePicker::make('file')->label(__('Image'))->type('image')->required(),
            Text::make('alt')
                ->label(__('Alternative text'))
                ->description(__('Describes the image for people who cannot see it, defaulting to the one of the chosen image.'))
                ->rules('string', 'max:255'),
            Text::make('caption')->label(__('Caption'))->rules('string', 'max:255'),
        ];
    }

    /**
     * Render the chosen image of the file library, or nothing when it was deleted.
     */
    public function render(): View
    {
        $file = filled($this->data['file'] ?? null) ? File::ofType('image')->whereKey($this->data['file'])->first() : null;

        return view('blocks.image', [
            'block' => $this,
            'attributes' => $this->htmlAttributes(),
            'file' => $file,
            'alt' => ($this->data['alt'] ?? null) ?: $file?->alt(),
            'caption' => $this->data['caption'] ?? null,
        ]);
    }
}

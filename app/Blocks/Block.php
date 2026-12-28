<?php

namespace App\Blocks;

use App\Facades\BlockType;
use App\Facades\Filter;
use App\Schema\Component;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\View\ComponentAttributeBag;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
abstract class Block implements Arrayable, Htmlable, JsonSerializable
{
    /**
     * The block type key, required in block type classes.
     */
    public static string $type;

    public string $id;

    /**
     * @param  array<string, mixed>  $data  The values of the block's fields, keyed by field name.
     * @param  array<string, mixed>  $attributes  The HTML attributes of the block's root element, like its `id` and `class`.
     */
    public function __construct(public array $data = [], ?string $id = null, public array $attributes = [])
    {
        $this->id = $id ?? Str::lower((string) Str::ulid());
    }

    /**
     * The block type config when this class is registered as a block type.
     *
     * @return array{name?: string, icon?: string, description?: string, entry_types?: list<string>}
     */
    public static function config(): array
    {
        return [];
    }

    /**
     * The components whose fields hold the block's data, edited in the block editor.
     *
     * @return list<Component>
     */
    public static function schema(): array
    {
        return [];
    }

    public function type(): string
    {
        return static::$type;
    }

    /**
     * The HTML attributes of the block's root element, leaving out the empty ones,
     * with the `block-{type}` class that stylesheets style the block by and the `canvas-spacing` and `canvas-container`
     * classes of `resources/css/canvas.css`.
     */
    public function htmlAttributes(): ComponentAttributeBag
    {
        return (new ComponentAttributeBag(array_filter($this->attributes, filled(...))))->class(['block-'.$this->type(), 'canvas-spacing', 'canvas-container']);
    }

    /**
     * Render the block, by default with the `blocks.{type}` view receiving its data, the block itself
     * and the `$attributes` of its root element.
     */
    public function render(): View|Htmlable|string
    {
        return view('blocks.'.static::$type, [...$this->data, 'block' => $this, 'attributes' => $this->htmlAttributes()]);
    }

    /**
     * The HTML of the block, which plugins may change through the `block.render` filter.
     */
    public function toHtml(): string
    {
        $html = $this->render();

        return Filter::apply('block.render', trim(match (true) {
            $html instanceof View => $html->render(),
            $html instanceof Htmlable => $html->toHtml(),
            default => $html,
        }), $this);
    }

    /**
     * The IDs of the files of the file library chosen in the block's fields, like the image of an image block.
     *
     * @return list<int>
     */
    public function fileIds(): array
    {
        return BlockType::form($this->type())->getFileIds($this->data);
    }

    /**
     * What the block editor shows in place of the block when it renders nothing, or null to ask for setting it up.
     */
    public function placeholder(): ?string
    {
        return null;
    }

    /**
     * The blocks that replace the block when it is detached in the block editor, like the blocks of the section
     * a section block shows, or null when it cannot be detached.
     */
    public function detach(): ?BlockCollection
    {
        return null;
    }

    /**
     * @return array{id: string, type: string, data: array<string, mixed>, attributes: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type(),
            'data' => $this->data,
            'attributes' => $this->attributes,
        ];
    }

    /**
     * @return array{id: string, type: string, data: array<string, mixed>, attributes: array<string, mixed>}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}

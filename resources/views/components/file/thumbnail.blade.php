@props(['file', 'class' => null])

@php
    $icons = ['image' => 'lucide-file-image', 'video' => 'lucide-file-video', 'audio' => 'lucide-file-audio', 'archive' => 'lucide-file-archive', 'document' => 'lucide-file-text'];
@endphp

@if ($file->isImage())
    @image($file, 'thumbnail', $attributes->twMerge(['bg-muted shrink-0 rounded-md object-cover', $class])->getAttributes())
@else
    <span {{ $attributes->twMerge(['bg-muted text-muted-foreground flex shrink-0 items-center justify-center rounded-md', $class]) }}>
        <x-dynamic-component :component="$icons[$file->fileType()]" class="size-1/2 max-h-12 max-w-12" />
    </span>
@endif

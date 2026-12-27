<?php

namespace App\Support;

use App\Enums\LogLevel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Reads the log files of the app, which every site shares, telling which package each entry comes from.
 *
 * @phpstan-type LogEntry array{logged_at: CarbonImmutable, level: LogLevel, source: string, summary: string, exception: string|null, text: string}
 */
class LogReader
{
    /**
     * How much of the end of a log file is read, in bytes, as files growing for months don't fit in memory.
     */
    public const int MAX_BYTES = 5 * 1024 ** 2;

    /**
     * The log files, the last written first, in the directory the app's log is written to, keyed by their name.
     *
     * @return Collection<string, SplFileInfo>
     */
    public function files(): Collection
    {
        $directory = dirname(config('logging.channels.single.path', storage_path('logs/laravel.log')));

        return collect(File::isDirectory($directory) ? File::files($directory) : [])
            ->filter(fn (SplFileInfo $file): bool => $file->getExtension() === 'log' && $file->isReadable())
            ->sortByDesc(fn (SplFileInfo $file): int => $file->getMTime())
            ->keyBy(fn (SplFileInfo $file): string => $file->getFilename());
    }

    /**
     * Whether only the end of the file is read.
     */
    public function isTruncated(SplFileInfo $file): bool
    {
        return $file->getSize() > self::MAX_BYTES;
    }

    /**
     * The entries at the end of the file, latest first, keyed by their position in it, which stays the same as it grows.
     *
     * @return Collection<int, LogEntry>
     */
    public function entries(SplFileInfo $file): Collection
    {
        $offset = max(0, $file->getSize() - self::MAX_BYTES);
        $content = (string) file_get_contents($file->getPathname(), offset: $offset, length: self::MAX_BYTES);

        $levels = strtoupper(implode('|', array_column(LogLevel::cases(), 'value')));

        // An entry starts with its date, channel and level, and may go on for many lines, like those of a stack trace. The
        // text before the first one is the rest of an entry whose start was not read, and a line whose date is not a valid one
        // only looks like the start of another.
        preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[T ][^\]\n]+)\] [^\s:]+\.('.$levels.'): /m', $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $matches = array_values(array_filter($matches, fn (array $match): bool => strtotime($match[1][0]) !== false));

        $entries = [];

        foreach ($matches as $index => [[$header, $start], [$date], [$level]]) {
            $end = $matches[$index + 1][0][1] ?? strlen($content);
            $text = mb_scrub(rtrim(substr($content, $start, $end - $start)));

            $entries[$offset + $start] = [
                'logged_at' => Date::parse($date),
                'level' => LogLevel::from(strtolower($level)),
                'source' => $this->source($text),
                'summary' => $this->summary(substr($text, strlen($header))),
                'exception' => $this->exception($text),
                'text' => $text,
            ];
        }

        return collect($entries)->reverse();
    }

    /**
     * The owner key of the package the entry comes from, like `plugins/blog`, or `core`: the one that logged it, see
     * `PackageServiceProvider::log()`, the one whose file threw the exception, or the first one in its stack trace. Libraries
     * bundled by a package don't count in the trace, as its middleware is in the trace of every request.
     */
    protected function source(string $text): string
    {
        $package = '((?:plugins|themes)/[\w.-]+)';
        $path = preg_quote(base_path(), '~').'/'.$package;

        foreach ([
            '~"owner":"'.$package.'"~',
            '~ at '.$path.'/[^\n]+:\d+\)$~m',
            '~'.$path.'/(?!vendor/|vendor-prefixed/)~',
        ] as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                return $matches[1];
            }
        }

        return 'core';
    }

    /**
     * The first line of the message, leaving out the context logged with it.
     */
    protected function summary(string $message): string
    {
        return Str::of($message)->before("\n")->before(' {"')->trim()->limit(300)->toString();
    }

    /**
     * The class of the exception logged with the entry, without its namespace.
     */
    protected function exception(string $text): ?string
    {
        return preg_match('/"exception":"\[object\] \(([^\s(]+)\(code: /', $text, $matches)
            ? class_basename(str_replace('\\\\', '\\', $matches[1]))
            : null;
    }
}

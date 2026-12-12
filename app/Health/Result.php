<?php

namespace App\Health;

use App\Enums\HealthStatus;

/**
 * The result of a check of the site's health, telling what was found in its title, like "Your site uses HTTPS", why it
 * matters and how to fix it in its description, and where to fix it with its links:
 *
 *     Result::recommended(__('Comments wait for review'))
 *         ->description(__('12 comments have waited for review for more than a week.'))
 *         ->link(__('Review comments'), route('dashboard.entries', 'comment'));
 *
 * @phpstan-consistent-constructor
 */
class Result
{
    protected ?string $description = null;

    /**
     * @var list<array{label: string, url: string}>
     */
    protected array $links = [];

    public function __construct(public readonly HealthStatus $status, public readonly string $title) {}

    /**
     * Nothing to do: the check passed.
     */
    public static function good(string $title): static
    {
        return new static(HealthStatus::Good, $title);
    }

    /**
     * The site works, but would be safer, faster or more reliable with a change.
     */
    public static function recommended(string $title): static
    {
        return new static(HealthStatus::Recommended, $title);
    }

    /**
     * A problem keeping the site from working well, or putting it at risk, to fix as soon as possible.
     */
    public static function critical(string $title): static
    {
        return new static(HealthStatus::Critical, $title);
    }

    public function description(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Add a link to a page where the user fixes what was found, or learns more about it.
     */
    public function link(string $label, string $url): static
    {
        $this->links[] = ['label' => $label, 'url' => $url];

        return $this;
    }

    /**
     * @return array{status: HealthStatus, title: string, description: string|null, links: list<array{label: string, url: string}>}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'title' => $this->title,
            'description' => $this->description,
            'links' => $this->links,
        ];
    }
}

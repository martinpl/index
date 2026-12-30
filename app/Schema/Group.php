<?php

namespace App\Schema;

use App\Schema\Concerns\HasSchema;

class Group extends Field
{
    use HasSchema;

    public string $view = 'schema.group';

    public function getDefault(): array
    {
        return [...$this->childDefaults(), ...(value($this->default) ?? [])];
    }

    public function getRules(string $path): array
    {
        return [$path => ['array', ...$this->rules], ...$this->childRules($path)];
    }

    public function getValidationAttributes(string $path): array
    {
        return [...parent::getValidationAttributes($path), ...$this->childValidationAttributes($path)];
    }

    public function cast(mixed $value): array
    {
        return $this->castChildren($value);
    }

    public function serialize(mixed $value): array
    {
        return $this->serializeChildren($value);
    }

    public function getFileIds(mixed $value): array
    {
        return $this->childFileIds($value);
    }
}

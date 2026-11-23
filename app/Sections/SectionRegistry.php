<?php

namespace App\Sections;

use InvalidArgumentException;

class SectionRegistry
{
    /** @var array<string, SectionType> */
    protected array $types = [];

    /** @param list<class-string<SectionType>> $classes */
    public function __construct(array $classes)
    {
        foreach ($classes as $class) {
            $this->register(new $class);
        }
    }

    public function register(SectionType $type): void
    {
        $this->types[$type->key()] = $type;
    }

    /** @return array<string, SectionType> */
    public function all(): array
    {
        return $this->types;
    }

    public function has(?string $key): bool
    {
        return is_string($key) && array_key_exists($key, $this->types);
    }

    public function find(?string $key): ?SectionType
    {
        return $this->has($key) ? $this->types[$key] : null;
    }

    public function get(string $key): SectionType
    {
        return $this->find($key) ?? throw new InvalidArgumentException("Section type [{$key}] tidak terdaftar.");
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->types);
    }
}

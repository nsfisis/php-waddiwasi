<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal;

/**
 * Mapping from symbolic identifiers to indices.
 *
 * @internal
 */
final class IndexSpace
{
    private int $count = 0;

    /**
     * @var array<string, int>
     */
    private array $indices = [];

    /**
     * @param string $description
     *   What the indices refer to. It is used in error messages.
     */
    public function __construct(
        public readonly string $description,
    ) {
    }

    /**
     * Allocates a new index.
     *
     * @return bool
     *   False if the identifier is already used.
     */
    public function add(?string $id): bool
    {
        if ($id !== null) {
            if (isset($this->indices[$id])) {
                return false;
            }
            $this->indices[$id] = $this->count;
        }
        $this->count++;
        return true;
    }

    public function find(string $id): ?int
    {
        return $this->indices[$id] ?? null;
    }

    public function count(): int
    {
        return $this->count;
    }
}

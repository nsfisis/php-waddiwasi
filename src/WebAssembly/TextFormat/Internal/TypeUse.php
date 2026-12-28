<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal;

/**
 * @internal
 */
final readonly class TypeUse
{
    /**
     * @param ?list<?string> $paramIds
     *   Identifiers of the parameters, or null if the referred type is not
     *   defined.
     */
    public function __construct(
        public int $type,
        public ?array $paramIds,
    ) {
    }
}

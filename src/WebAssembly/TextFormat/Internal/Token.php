<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal;

/**
 * @internal
 */
final readonly class Token
{
    /**
     * @param int $offset
     *   The position in the source text in bytes.
     */
    public function __construct(
        public TokenKind $kind,
        public string $text,
        public int $offset,
    ) {
    }

    public function isAtom(string $text): bool
    {
        return $this->kind === TokenKind::Atom && $this->text === $text;
    }
}

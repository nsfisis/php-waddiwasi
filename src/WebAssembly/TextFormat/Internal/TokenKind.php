<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal;

/**
 * @internal
 */
enum TokenKind
{
    case LeftParen;
    case RightParen;

    // Symbolic identifier, including the leading "$".
    case Id;

    // String literal. The text of the token is the unescaped byte sequence.
    case String;

    // Keyword or number. They are distinguished by the parser.
    case Atom;

    case Eof;
}

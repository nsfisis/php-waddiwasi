<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal;

use Nsfisis\Waddiwasi\WebAssembly\TextFormat\InvalidTextFormatException;
use function hexdec;
use function mb_check_encoding;
use function mb_chr;
use function pack;
use function preg_match;
use function sprintf;
use function str_replace;
use function strcspn;
use function strlen;
use function strpos;
use function strrpos;
use function strspn;
use function substr;
use function substr_count;

/**
 * @internal
 */
final class Lexer
{
    private const string WHITE_SPACES = " \t\n\r";

    private const string ID_CHARS = '0123456789'
        . 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
        . 'abcdefghijklmnopqrstuvwxyz'
        . "!#\$%&'*+-./:<=>?@\\^_`|~";

    // Characters that cannot occur in a string literal without escaping.
    private const string STRING_SPECIAL_CHARS = "\"\\\x7F"
        . "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0A\x0B\x0C\x0D\x0E\x0F"
        . "\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\x1B\x1C\x1D\x1E\x1F";

    private int $pos = 0;

    private readonly int $len;

    public function __construct(
        private readonly string $source,
    ) {
        $this->len = strlen($source);
    }

    /**
     * @return non-empty-list<Token>
     *   The last token is always Eof.
     */
    public function tokenize(): array
    {
        if (! mb_check_encoding($this->source, 'UTF-8')) {
            throw new InvalidTextFormatException('malformed UTF-8 encoding');
        }

        $tokens = [];
        while (true) {
            $this->skipSpaces();
            if ($this->pos >= $this->len) {
                $tokens[] = new Token(TokenKind::Eof, '', $this->pos);
                return $tokens;
            }
            $tokens[] = $this->nextToken();
        }
    }

    public static function createException(string $source, int $offset, string $message): InvalidTextFormatException
    {
        $before = substr($source, 0, $offset);
        $line = substr_count($before, "\n") + 1;
        $lastNewLine = strrpos($before, "\n");
        $column = $lastNewLine === false ? $offset + 1 : $offset - $lastNewLine;
        return new InvalidTextFormatException(sprintf('%s (at line %d, column %d)', $message, $line, $column));
    }

    private function skipSpaces(): void
    {
        while (true) {
            $this->pos += strspn($this->source, self::WHITE_SPACES, $this->pos);
            $next = substr($this->source, $this->pos, 2);
            if ($next === ';;') {
                $this->pos += strcspn($this->source, "\n", $this->pos);
            } elseif ($next === '(;') {
                $this->skipBlockComment();
            } else {
                return;
            }
        }
    }

    private function skipBlockComment(): void
    {
        $start = $this->pos;
        $this->pos += 2;
        $depth = 1;
        while ($depth > 0) {
            $this->pos += strcspn($this->source, '(;', $this->pos);
            if ($this->pos >= $this->len) {
                throw $this->error('unclosed comment', $start);
            }
            $next = substr($this->source, $this->pos, 2);
            if ($next === '(;') {
                $depth++;
                $this->pos += 2;
            } elseif ($next === ';)') {
                $depth--;
                $this->pos += 2;
            } else {
                $this->pos++;
            }
        }
    }

    private function nextToken(): Token
    {
        $start = $this->pos;
        $c = $this->source[$start];
        if ($c === '(') {
            $this->pos++;
            return new Token(TokenKind::LeftParen, $c, $start);
        }
        if ($c === ')') {
            $this->pos++;
            return new Token(TokenKind::RightParen, $c, $start);
        }

        if ($c === '"') {
            $token = new Token(TokenKind::String, $this->scanString(), $start);
        } else {
            $length = strspn($this->source, self::ID_CHARS, $start);
            if ($length === 0) {
                throw $this->error('illegal character', $start);
            }
            $this->pos += $length;
            $text = substr($this->source, $start, $length);
            if ($text === '$') {
                throw $this->error('empty identifier', $start);
            }
            $token = new Token($c === '$' ? TokenKind::Id : TokenKind::Atom, $text, $start);
        }

        // Tokens other than parentheses must be separated from each other.
        if ($this->pos < $this->len) {
            $next = $this->source[$this->pos];
            if ($next === '"' || strspn($next, self::ID_CHARS) !== 0) {
                throw $this->error('unknown operator: missing separator between tokens', $start);
            }
        }
        return $token;
    }

    private function scanString(): string
    {
        $start = $this->pos;
        $this->pos++;
        $result = '';
        while (true) {
            $length = strcspn($this->source, self::STRING_SPECIAL_CHARS, $this->pos);
            $result .= substr($this->source, $this->pos, $length);
            $this->pos += $length;
            if ($this->pos >= $this->len) {
                throw $this->error('unclosed string', $start);
            }
            $c = $this->source[$this->pos];
            if ($c === '"') {
                $this->pos++;
                return $result;
            }
            if ($c !== '\\') {
                throw $this->error('illegal character in string', $this->pos);
            }
            $result .= $this->scanEscapeSequence();
        }
    }

    private function scanEscapeSequence(): string
    {
        $start = $this->pos;
        $c = substr($this->source, $start + 1, 1);
        $simple = match ($c) {
            't' => "\t",
            'n' => "\n",
            'r' => "\r",
            '"', "'", '\\' => $c,
            default => null,
        };
        if ($simple !== null) {
            $this->pos += 2;
            return $simple;
        }

        if ($c === 'u') {
            $end = strpos($this->source, '}', $start);
            $escape = $end === false ? '' : substr($this->source, $start, $end - $start + 1);
            if (preg_match('/\A\\\\u\{0*+((?:_?[0-9A-Fa-f])*+)\}\z/', $escape, $matches) === 1 && $escape !== '\\u{}' && $escape[3] !== '_') {
                $digits = str_replace('_', '', $matches[1]);
                $codePoint = strlen($digits) <= 6 ? (int) hexdec($digits) : 0x110000;
                if ($codePoint < 0xD800 || ($codePoint >= 0xE000 && $codePoint < 0x110000)) {
                    $this->pos += strlen($escape);
                    return mb_chr($codePoint, 'UTF-8');
                }
            }
            throw $this->error('invalid unicode escape', $start);
        }

        $hex = substr($this->source, $start + 1, 2);
        if (preg_match('/\A[0-9A-Fa-f]{2}\z/', $hex) === 1) {
            $this->pos += 3;
            return pack('H*', $hex);
        }
        throw $this->error('invalid escape sequence', $start);
    }

    private function error(string $message, int $offset): InvalidTextFormatException
    {
        return self::createException($this->source, $offset, $message);
    }
}

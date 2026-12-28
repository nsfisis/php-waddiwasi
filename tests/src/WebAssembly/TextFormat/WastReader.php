<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\Tests\WebAssembly\TextFormat;

use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal\Lexer;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal\TokenKind;
use function count;
use function implode;
use function in_array;
use function substr;

/**
 * Extracts modules in the text format from .wast scripts.
 */
final readonly class WastReader
{
    /**
     * @return list<?string>
     *   Source texts of the modules in the order of appearance. Null for
     *   modules in the binary format.
     */
    public static function readModules(string $source): array
    {
        $tokens = (new Lexer($source))->tokenize();
        $modules = [];
        $hasCommand = false;
        for ($i = 0; $i < count($tokens); $i++) {
            if ($tokens[$i]->kind !== TokenKind::LeftParen) {
                continue;
            }
            $head = $tokens[$i + 1];
            if (in_array($head->text, ['invoke', 'get', 'register'], true) || str_starts_with($head->text, 'assert_')) {
                $hasCommand = true;
                continue;
            }
            if (! $head->isAtom('module')) {
                continue;
            }
            $hasCommand = true;

            $begin = $i;
            $depth = 0;
            do {
                $depth += match ($tokens[$i]->kind) {
                    TokenKind::LeftParen => 1,
                    TokenKind::RightParen => -1,
                    default => 0,
                };
                $i++;
            } while ($depth > 0);
            $i--;

            $format = $tokens[$begin + 2];
            if ($format->kind === TokenKind::Id) {
                $format = $tokens[$begin + 3];
            }
            if ($format->isAtom('binary')) {
                $modules[] = null;
            } elseif ($format->isAtom('quote')) {
                $strings = [];
                for ($j = $begin; $j < $i; $j++) {
                    if ($tokens[$j]->kind === TokenKind::String) {
                        $strings[] = $tokens[$j]->text;
                    }
                }
                $modules[] = implode("\n", $strings);
            } else {
                $offset = $tokens[$begin]->offset;
                $modules[] = substr($source, $offset, $tokens[$i]->offset + 1 - $offset);
            }
        }
        // The entire script is a single module whose "(module ...)" is omitted.
        return $hasCommand ? $modules : [$source];
    }
}

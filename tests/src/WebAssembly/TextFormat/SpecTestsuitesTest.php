<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\Tests\WebAssembly\TextFormat;

use Nsfisis\Waddiwasi\BitOps\BinaryConversion;
use Nsfisis\Waddiwasi\Stream\FileStream;
use Nsfisis\Waddiwasi\WebAssembly\BinaryFormat\Decoder;
use Nsfisis\Waddiwasi\WebAssembly\BinaryFormat\InvalidBinaryFormatException;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Instructions\Instrs\Control\BlockType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Instructions\Instrs\Control\BlockTypes;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Module;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\FuncType;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\InvalidTextFormatException;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Parser;
use Nsfisis\Waddiwasi\WebAssembly\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnitEnum;
use function array_filter;
use function array_map;
use function array_values;
use function basename;
use function bin2hex;
use function count;
use function file_get_contents;
use function get_object_vars;
use function glob;
use function is_array;
use function is_float;
use function is_object;
use function json_decode;

/**
 * Parses all modules in the official test suites, and compares the results
 * with those decoded from the corresponding binaries.
 */
final class SpecTestsuitesTest extends TestCase
{
    private const string FIXTURES_DIR = __DIR__ . '/../../../fixtures/spec_testsuites/core';

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTestsuites(): iterable
    {
        foreach (glob(self::FIXTURES_DIR . '/*.wast') as $path) {
            $name = basename($path, '.wast');
            yield $name => [$name];
        }
    }

    #[DataProvider('provideTestsuites')]
    public function testParse(string $name): void
    {
        $script = json_decode(file_get_contents(self::FIXTURES_DIR . "/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);
        $commands = array_values(array_filter($script['commands'], fn ($command) => isset($command['filename'])));
        $sources = WastReader::readModules(file_get_contents(self::FIXTURES_DIR . "/{$name}.wast"));
        $this->assertCount(count($commands), $sources);

        foreach ($commands as $i => $command) {
            $source = $sources[$i];
            if ($source === null) {
                continue;
            }
            $message = "{$command['filename']} (at {$command['line']})";
            match ($command['type']) {
                'assert_malformed' => $this->assertMalformed($source, $message),
                'assert_invalid' => $this->assertInvalid($source, $command['filename'], $message),
                default => $this->assertSame(
                    self::dump($this->decode($command['filename'])),
                    self::dump((new Parser($source))->parse()),
                    $message,
                ),
            };
        }
    }

    private function assertMalformed(string $source, string $message): void
    {
        $exception = null;
        try {
            (new Parser($source))->parse();
        } catch (InvalidTextFormatException $e) {
            $exception = $e;
        }
        $this->assertNotNull($exception, "parsing {$message} is expected to fail");
    }

    private function assertInvalid(string $source, string $filename, string $message): void
    {
        try {
            $module = (new Parser($source))->parse();
        } catch (InvalidTextFormatException) {
            // Malformed text is also a form of invalid module.
            $this->addToAssertionCount(1);
            return;
        }
        $this->assertNotEmpty((new Validator($module))->validate()->errors, "validating {$message} is expected to fail");

        try {
            $expected = $this->decode($filename);
        } catch (InvalidBinaryFormatException) {
            return;
        }
        $this->assertSame(self::dump($expected), self::dump($module), $message);
    }

    private function decode(string $filename): Module
    {
        return (new Decoder(new FileStream(self::FIXTURES_DIR . "/{$filename}")))->decode();
    }

    /**
     * Converts a module so that it can be compared by ===, distinguishing NaNs
     * by their bit patterns.
     */
    private static function dump(Module $module): mixed
    {
        return self::dumpValue($module, $module->types);
    }

    /**
     * @param list<FuncType> $types
     */
    private static function dumpValue(mixed $value, array $types): mixed
    {
        if ($value instanceof BlockTypes\TypeIdx) {
            // wast2json encodes block types in the short form if possible even
            // when they are given by type indices explicitly.
            $type = $types[$value->inner] ?? null;
            if ($type !== null && $type->params === [] && count($type->results) <= 1) {
                $value = BlockType::ValType($type->results[0] ?? null);
            }
        }
        $dump = fn (mixed $v) => self::dumpValue($v, $types);
        return match (true) {
            is_float($value) => 'float:' . bin2hex(BinaryConversion::serializeF64($value)),
            is_array($value) => array_map($dump, $value),
            $value instanceof UnitEnum => $value::class . '::' . $value->name,
            is_object($value) => [$value::class, array_map($dump, get_object_vars($value))],
            default => $value,
        };
    }
}

<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\Tests\WebAssembly\TextFormat;

use Nsfisis\Waddiwasi\BitOps\BinaryConversion;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Linker;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Runtime;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Store;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Instructions\Instr;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\ElemMode;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\ExportDesc;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Module;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\InvalidTextFormatException;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function bin2hex;
use function strrev;

final class ParserTest extends TestCase
{
    public function testExecuteParsedModule(): void
    {
        $module = self::parse(<<<'WAT'
            (module $fib
              (func $fib (export "fib") (param $n i32) (result i32)
                (if (result i32) (i32.lt_u (local.get $n) (i32.const 2))
                  (then (local.get $n))
                  (else
                    (i32.add
                      (call $fib (i32.sub (local.get $n) (i32.const 1)))
                      (call $fib (i32.sub (local.get $n) (i32.const 2))))))))
            WAT);
        $runtime = Runtime::instantiate($module, new Linker(Store::empty()));
        $this->assertSame([55], $runtime->invoke('fib', [10]));
    }

    public function testEmptySource(): void
    {
        $this->assertEquals(self::parse('(module)'), self::parse(''));
        $this->assertEquals(self::parse('(module)'), self::parse(" ;; comment\n(; (; nested ;) ;)"));
    }

    public function testParseCanBeCalledTwice(): void
    {
        $parser = new Parser('(module (func $f (param i32)) (export "f" (func $f)))');
        $this->assertEquals($parser->parse(), $parser->parse());
    }

    public function testFoldedInstructionsAreEquivalentToPlainOnes(): void
    {
        $this->assertEquals(
            self::parse('(func (result i32) i32.const 1 i32.const 2 i32.add if $l (result i32) i32.const 3 else $l i32.const 4 end $l)'),
            self::parse('(func (result i32) (if $l (result i32) (i32.add (i32.const 1) (i32.const 2)) (then (i32.const 3)) (else (i32.const 4))))'),
        );
    }

    public function testShadowedLabel(): void
    {
        $module = self::parse('(func (block $a (block $b (block $a (br $a) (br $b)) (br $a))))');
        $this->assertEquals(
            self::parse('(func (block (block (block (br 0) (br 1)) (br 1))))'),
            $module,
        );
    }

    public function testInlineExportsRefersToFollowingDefinitions(): void
    {
        $module = self::parse('(import "m" "f" (func)) (func (export "a") (export "b") (call $g)) (func $g)');
        $this->assertEquals([ExportDesc::Func(1), ExportDesc::Func(1)], [$module->exports[0]->desc, $module->exports[1]->desc]);
        $this->assertEquals([Instr::Call(2)], $module->funcs[0]->body);
    }

    public function testInlineElementSegmentOccupiesIndex(): void
    {
        $module = self::parse('(table funcref (elem $f $f)) (elem $e func $f) (func $f (elem.drop $e))');
        $this->assertSame(2, $module->tables[0]->type->limits->min);
        $this->assertSame(2, $module->tables[0]->type->limits->max);
        $this->assertEquals(ElemMode::Active(0, [Instr::I32Const(0)]), $module->elems[0]->mode);
        $this->assertEquals([Instr::ElemDrop(1)], $module->funcs[0]->body);
    }

    public function testLocalIndicesFollowParametersOfReferredType(): void
    {
        $module = self::parse('(func (type $t) (local $x i32) (drop (local.get $x))) (type $t (func (param i32 i32)))');
        $this->assertEquals(Instr::LocalGet(2), $module->funcs[0]->body[0]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideF32Literals(): iterable
    {
        yield 'zero with huge exponent' => ['0e99999999999999999999', '00000000'];
        yield 'negative zero' => ['-0', '80000000'];
        yield 'canonical NaN' => ['nan', '7fc00000'];
        yield 'signaling NaN' => ['-nan:0x1', 'ff800001'];
        yield 'max' => ['0x1.fffffep+127', '7f7fffff'];
        yield 'rounded down to max' => ['340282356779733661637539395458142568447', '7f7fffff'];
        yield 'min subnormal' => ['0x1p-149', '00000001'];
        yield 'rounded up to min normal' => ['0x0.ffffffp-126', '00800000'];
        yield 'halfway to min subnormal' => ['0x1p-150', '00000000'];
        yield 'slightly greater than halfway to min subnormal' => ['0x1.00000000000000000000001p-150', '00000001'];
        // 1 + 2^-24 is halfway between two adjacent values.
        yield 'halfway' => ['1.000000059604644775390625', '3f800000'];
        yield 'slightly greater than halfway' => ['1.00000005960464477539062500000000000000001', '3f800001'];
        yield 'slightly less than halfway of odd' => ['1.00000017881393432617187499999999999999999', '3f800001'];
        yield 'exponent notation' => ['100000005960464477539062500000000000000001e-41', '3f800001'];
        yield 'hexadecimal exponent cancels digits' => ['0x0.0000_0000_0000_0000_0001p80', '3f800000'];
    }

    #[DataProvider('provideF32Literals')]
    public function testF32Literal(string $literal, string $bits): void
    {
        $instr = self::parse("(func (f32.const {$literal}))")->funcs[0]->body[0];
        $this->assertSame($bits, bin2hex(strrev(BinaryConversion::serializeF32($instr->value))));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMalformedSources(): iterable
    {
        yield 'unknown operator' => ["(module\n  (func (foo)))", 'unknown operator foo (at line 2, column 10)'];
        yield 'nonexistent reinterpretation' => ['(func i32.reinterpret_f64)', 'unknown operator i32.reinterpret_f64 (at line 1, column 7)'];
        yield 'unclosed module' => ['(module', 'unexpected token end of input (at line 1, column 8)'];
        yield 'unclosed func' => ['(func', 'unexpected token: unclosed parenthesis (at line 1, column 1)'];
        yield 'lone parenthesis' => ['(', 'unexpected token: unclosed parenthesis (at line 1, column 1)'];
        yield 'extra parenthesis' => ['(module))', "unexpected token ')' (at line 1, column 9)"];
        yield 'unclosed comment' => ['(; (; ;)', 'unclosed comment (at line 1, column 1)'];
        yield 'unclosed string' => ['(data "a', 'unclosed string (at line 1, column 7)'];
        yield 'surrogate' => ['(data "\u{d800}")', 'invalid unicode escape (at line 1, column 8)'];
        yield 'empty identifier' => ['(func $)', 'empty identifier (at line 1, column 7)'];
        yield 'undefined identifier' => ['(func (call $f))', 'unknown func $f (at line 1, column 13)'];
        yield 'duplicate identifier' => ['(func $f) (func $f)', 'duplicate func $f (at line 1, column 17)'];
        yield 'local after unknown type' => ['(func (type 9) (local $x i32))', 'unknown type (at line 1, column 23)'];
        yield 'float overflow by rounding' => ['(func (f32.const 0x1.ffffffp127))', 'constant out of range (at line 1, column 18)'];
        yield 'explicitly positive integer' => ['(func (i32.const +0x80000000))', 'i32 constant out of range (at line 1, column 18)'];
        yield 'missing immediate' => ['(func (i32.const))', "unexpected token ')' (at line 1, column 17)"];
        yield 'zero alignment' => ['(func (i32.load align=0))', 'alignment must be a power of two (at line 1, column 17)'];
    }

    #[DataProvider('provideMalformedSources')]
    public function testMalformedSource(string $source, string $message): void
    {
        $this->expectExceptionObject(new InvalidTextFormatException($message));
        self::parse($source);
    }

    private static function parse(string $source): Module
    {
        return (new Parser($source))->parse();
    }
}

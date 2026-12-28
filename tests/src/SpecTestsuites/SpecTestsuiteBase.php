<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\Tests\SpecTestsuites;

use Nsfisis\Waddiwasi\BitOps\BinaryConversion;
use Nsfisis\Waddiwasi\Stream\FileStream;
use Nsfisis\Waddiwasi\WebAssembly\BinaryFormat\Decoder;
use Nsfisis\Waddiwasi\WebAssembly\BinaryFormat\InvalidBinaryFormatException;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Extern;
use Nsfisis\Waddiwasi\WebAssembly\Execution\FuncInst;
use Nsfisis\Waddiwasi\WebAssembly\Execution\GlobalInst;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Linker;
use Nsfisis\Waddiwasi\WebAssembly\Execution\MemInst;
use Nsfisis\Waddiwasi\WebAssembly\Execution\NumericOps;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Ref;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Refs\RefExtern;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Refs\RefFunc;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Refs\RefNull;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Runtime;
use Nsfisis\Waddiwasi\WebAssembly\Execution\StackOverflowException;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Store;
use Nsfisis\Waddiwasi\WebAssembly\Execution\TableInst;
use Nsfisis\Waddiwasi\WebAssembly\Execution\TrapException;
use Nsfisis\Waddiwasi\WebAssembly\Execution\TrapKind;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Instructions\Instrs\Control\BlockType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Instructions\Instrs\Control\BlockTypes;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Module;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\FuncType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\GlobalType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\Limits;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\MemType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\Mut;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\TableType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\ValType;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\InvalidTextFormatException;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Parser;
use Nsfisis\Waddiwasi\WebAssembly\Validation\Validator;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnitEnum;
use function count;
use function is_array;
use function is_float;
use function is_object;
use function sprintf;

abstract class SpecTestsuiteBase extends TestCase
{
    private const string FIXTURES_DIR = __DIR__ . '/../../fixtures/spec_testsuites/core';

    /**
     * Source texts of the modules in the last used .wast file.
     *
     * @var ?array{string, list<?string>}
     */
    private static ?array $textSources = null;

    private static $modules = [];

    private static $runtimes = [];

    private static $registeredModules = [];

    private static $registeredRuntimes = [];

    private static $store = null;

    protected function runModuleCommand(
        string $filename,
        ?string $name,
        int $line,
    ): void {
        $moduleName = $name ?? '_';
        $module = $this->loadModule($filename);
        self::$modules[$moduleName] = $module;
        if (self::$store === null) {
            self::$store = Store::empty();
        }
        $spectestExterns = [
            'memory' => Extern::Mem(new MemInst(new MemType(new Limits(1, 2)))),
            'table' => Extern::Table(new TableInst(new TableType(new Limits(10, 20), ValType::FuncRef), [
                Ref::RefNull(ValType::FuncRef),
                Ref::RefNull(ValType::FuncRef),
                Ref::RefNull(ValType::FuncRef),
                Ref::RefNull(ValType::FuncRef),
                Ref::RefNull(ValType::FuncRef),
                Ref::RefNull(ValType::FuncRef),
                Ref::RefNull(ValType::FuncRef),
                Ref::RefNull(ValType::FuncRef),
                Ref::RefNull(ValType::FuncRef),
                Ref::RefNull(ValType::FuncRef),
            ])),
            'global_i32' => Extern::Global_(new GlobalInst(new GlobalType(Mut::Const, ValType::I32), 666)),
            'global_i64' => Extern::Global_(new GlobalInst(new GlobalType(Mut::Const, ValType::I64), 666)),
            'global_f32' => Extern::Global_(new GlobalInst(new GlobalType(Mut::Const, ValType::F32), NumericOps::truncateF64ToF32(666.6))),
            'global_f64' => Extern::Global_(new GlobalInst(new GlobalType(Mut::Const, ValType::F64), 666.6)),
            'print' => Extern::Func(FuncInst::Host(new FuncType([], []), fn () => null)),
            'print_i32' => Extern::Func(FuncInst::Host(new FuncType([ValType::I32], []), fn () => null)),
            'print_i64' => Extern::Func(FuncInst::Host(new FuncType([ValType::I64], []), fn () => null)),
            'print_f32' => Extern::Func(FuncInst::Host(new FuncType([ValType::F32], []), fn () => null)),
            'print_f64' => Extern::Func(FuncInst::Host(new FuncType([ValType::F64], []), fn () => null)),
            'print_i32_f32' => Extern::Func(FuncInst::Host(new FuncType([ValType::I32, ValType::F32], []), fn () => null)),
            'print_f64_f64' => Extern::Func(FuncInst::Host(new FuncType([ValType::F64, ValType::F64], []), fn () => null)),
        ];
        $linker = new Linker(self::$store);
        foreach ($spectestExterns as $externName => $extern) {
            $linker->register('spectest', $externName, $extern);
        }
        foreach (self::$registeredRuntimes as $registeredModuleName => $registeredRuntime) {
            $linker->registerNamespace($registeredModuleName, $registeredRuntime);
        }
        $runtime = Runtime::instantiate($module, $linker);
        self::$runtimes[$moduleName] = $runtime;
        if ($moduleName !== '_') {
            self::$modules['_'] = $module;
            self::$runtimes['_'] = $runtime;
        }
        $this->assertTrue(true);
    }

    protected function runAssertReturnCommand(
        array $action,
        array $expected,
        int $line,
    ): void {
        try {
            $this->assertWasmInvokeResults(
                $expected,
                $this->doAction($action),
                "at {$line}",
            );
        } catch (TrapException $e) {
            $this->assertTrue(false, "assert_return: trap, {$e} at {$line}");
        }
    }

    protected function runAssertTrapCommand(
        array $action,
        string $text,
        int $line,
    ): void {
        $exception = null;
        try {
            $this->doAction($action);
        } catch (TrapException $e) {
            $exception = $e;
        }
        $this->assertNotNull($exception, "at {$line}");
        $this->assertTrapKind($text, $e->getTrapKind(), "at {$line}");
    }

    protected function runAssertMalformedCommand(
        string $filename,
        string $text,
        int $line,
    ): void {
        $exception = null;
        try {
            $this->loadModule($filename);
        } catch (InvalidBinaryFormatException|InvalidTextFormatException $e) {
            $exception = $e;
        }
        // @todo Check error message.
        $this->assertNotNull($exception, "loading {$filename} is expected to fail (at {$line})");
    }

    protected function runAssertInvalidCommand(
        string $filename,
        string $text,
        int $line,
    ): void {
        try {
            $module = $this->loadModule($filename);
        } catch (InvalidBinaryFormatException) {
            // Malformed binary is also a form of invalid module.
            $this->assertTextFormatIsInvalid($filename, $line);
            return;
        }
        $result = (new Validator($module))->validate();
        // @todo Check error message.
        $this->assertNotEmpty($result->errors, "validating {$filename} is expected to fail (at {$line})");
    }

    protected function runAssertExhaustionCommand(
        array $action,
        string $text,
        int $line,
    ): void {
        $exception = null;
        try {
            $this->doAction($action);
        } catch (StackOverflowException $e) {
            $exception = $e;
        }
        $this->assertNotNull($exception, "at {$line}");
        // @todo Check $text?
    }

    protected function runAssertUninstantiableCommand(
        string $filename,
        string $text,
        int $line,
    ): void {
        $module = $this->loadModule($filename);
        $exception = null;
        if (self::$store === null) {
            self::$store = Store::empty();
        }
        $linker = new Linker(self::$store);
        foreach (self::$registeredRuntimes as $registeredModuleName => $registeredRuntime) {
            $linker->registerNamespace($registeredModuleName, $registeredRuntime);
        }
        try {
            Runtime::instantiate($module, $linker);
        } catch (RuntimeException $e) {
            $exception = $e;
        }
        // @todo Check error message.
        $this->assertNotNull($exception, "instantiating {$filename} is expected to fail (at {$line})");
    }

    protected function runAssertUnlinkableCommand(
        string $filename,
        string $text,
        int $line,
    ): void {
        $module = $this->loadModule($filename);
        $exception = null;
        if (self::$store === null) {
            self::$store = Store::empty();
        }
        $linker = new Linker(self::$store);
        foreach (self::$registeredRuntimes as $registeredModuleName => $registeredRuntime) {
            $linker->registerNamespace($registeredModuleName, $registeredRuntime);
        }
        try {
            Runtime::instantiate($module, $linker);
        } catch (RuntimeException $e) {
            $exception = $e;
        }
        // @todo Check error message.
        $this->assertNotNull($exception, "linking {$filename} is expected to fail (at {$line})");
    }

    protected function runActionCommand(
        array $action,
        int $line,
    ): void {
        $this->doAction($action);
        $this->assertTrue(true);
    }

    protected function runRegisterCommand(
        ?string $name,
        string $as,
        int $line,
    ): void {
        $targetModuleName = $name ?? '_';
        $targetModule = self::$modules[$targetModuleName];
        $runtime = self::$runtimes[$targetModuleName];
        self::$registeredModules[$as] = $targetModule;
        self::$registeredRuntimes[$as] = $runtime;
        if ($name !== null) {
            self::$registeredModules[$name] = $targetModule;
            self::$registeredRuntimes[$name] = $runtime;
        }
        $this->assertTrue(true);
    }

    /**
     * @param array{type: string, value: string} $arg
     */
    private static function wastValueToInternalValue(array $arg): int|string|float|Ref
    {
        $type = $arg['type'];
        $value = $arg['value'];
        return match ($type) {
            'i32' => BinaryConversion::deserializeS32(BinaryConversion::serializeI32((int) $value)),
            'i64' => BinaryConversion::deserializeS64(self::convertInt64ToBinary($value)),
            'f32' => match ($value) {
                'nan:canonical', 'nan:arithmetic' => $value,
                default => BinaryConversion::deserializeF32(BinaryConversion::serializeI32((int) $value)),
            },
            'f64' => match ($value) {
                'nan:canonical', 'nan:arithmetic' => $value,
                default => BinaryConversion::deserializeF64(self::convertInt64ToBinary($value)),
            },
            'externref' => $value === 'null' ? Ref::RefNull(ValType::ExternRef) : Ref::RefExtern((int) $value),
            'funcref' => $value === 'null' ? Ref::RefNull(ValType::FuncRef) : Ref::RefFunc((int) $value),
            default => throw new RuntimeException("unknown type: {$type}"),
        };
    }

    private function doAction(
        array $action,
    ): array {
        $targetModuleName = $action['module'] ?? '_';
        $targetModule = self::$modules[$targetModuleName];
        $actionType = $action['type'];
        $actionField = $action['field'];
        if ($actionType === 'invoke') {
            $actionArgs = $action['args'];
            $runtime = self::$runtimes[$targetModuleName];
            return $runtime->invoke(
                $actionField,
                array_map(self::wastValueToInternalValue(...), $actionArgs),
            );
        } elseif ($actionType === 'get') {
            $runtime = self::$runtimes[$targetModuleName];
            $addr = $runtime->getExport($actionField)->addr;
            return [$runtime->store->globals[$addr]->value];
        }
        $this->assertTrue(false, "unknown action: {$actionType}");
    }

    /**
     * @param list<mixed> $actualResults
     * @param list<array{type: string, value: string}> $expectedResults
     */
    private function assertWasmInvokeResults(
        array $expectedResults,
        array $actualResults,
        string $message = '',
    ): void {
        if ($message !== '') {
            $message = " ({$message})";
        }
        $this->assertCount(
            count($expectedResults),
            $actualResults,
            'results count mismatch' . $message,
        );

        for ($i = 0; $i < count($expectedResults); $i++) {
            $expectedResult = $expectedResults[$i];
            $expectedValue = self::wastValueToInternalValue($expectedResult);
            $actualResult = $actualResults[$i];
            if ($expectedValue === 'nan:canonical') {
                $this->assertTrue(
                    is_nan($actualResult),
                    "result {$i} is not NaN" . $message,
                );
                $actualBits = sprintf('%064b', BinaryConversion::reinterpretF64AsI64($actualResult));
                if (str_starts_with($actualBits, '0')) {
                    $this->assertSame(
                        sprintf('%064b', BinaryConversion::reinterpretF64AsI64(NAN)),
                        $actualBits,
                        "result {$i} is not canonical NaN" . $message,
                    );
                } else {
                    $this->assertSame(
                        sprintf('1%b', BinaryConversion::reinterpretF64AsI64(NAN)),
                        $actualBits,
                        "result {$i} is not canonical NaN" . $message,
                    );
                }
            } elseif ($expectedValue === 'nan:arithmetic') {
                $this->assertTrue(
                    is_nan($actualResult),
                    "result {$i} is not NaN" . $message,
                );
                $actualBits = sprintf('%064b', BinaryConversion::reinterpretF64AsI64($actualResult));
                if (str_starts_with($actualBits, '0')) {
                    $this->assertStringStartsWith(
                        '0111111111111',
                        $actualBits,
                        "result {$i} is not arithmetic NaN" . $message,
                    );
                } else {
                    $this->assertStringStartsWith(
                        '1111111111111',
                        $actualBits,
                        "result {$i} is not arithmetic NaN" . $message,
                    );
                }
            } elseif (is_float($expectedValue) && is_nan($expectedValue)) {
                $this->assertTrue(
                    is_nan($actualResult),
                    "result {$i} is not NaN" . $message,
                );
                $this->assertSame(
                    sprintf('%b', BinaryConversion::reinterpretF64AsI64($expectedValue)),
                    sprintf('%b', BinaryConversion::reinterpretF64AsI64($actualResult)),
                    "result {$i} Nan payload mismatch" . $message,
                );
            } elseif ($expectedValue instanceof RefNull) {
                $this->assertInstanceOf(
                    RefNull::class,
                    $actualResult,
                    "result {$i} is not a null" . $message,
                );
            } elseif ($expectedValue instanceof RefExtern) {
                $this->assertInstanceOf(
                    RefExtern::class,
                    $actualResult,
                    "result {$i} is not an externref" . $message,
                );
                $this->assertSame(
                    $expectedValue->addr,
                    $actualResult->addr,
                    "result {$i} mismatch" . $message,
                );
            } elseif ($expectedValue instanceof RefFunc) {
                $this->assertInstanceOf(
                    RefFunc::class,
                    $actualResult,
                    "result {$i} is not an funcref" . $message,
                );
                $this->assertSame(
                    $expectedValue->addr,
                    $actualResult->addr,
                    "result {$i} mismatch" . $message,
                );
            } else {
                $this->assertSame(
                    $expectedValue,
                    $actualResult,
                    "result {$i} mismatch" . $message,
                );
            }
        }
    }

    private function assertTrapKind(
        string $expectedErrorMessage,
        TrapKind $kind,
        string $message = '',
    ): void {
        if ($message !== '') {
            $message = " ({$message})";
        }
        $actualErrorMessage = match ($kind) {
            TrapKind::Unknown => 'unknown',
            TrapKind::Unreachable => 'unreachable',
            TrapKind::OutOfBoundsMemoryAccess => 'out of bounds memory access',
            TrapKind::OutOfBoundsTableAccess => 'out of bounds table access',
            TrapKind::UninitializedElement => 'uninitialized element',
            TrapKind::IndirectCallTypeMismatch => 'indirect call type mismatch',
            TrapKind::UndefinedElement => 'undefined element',
            TrapKind::DivideByZero => 'integer divide by zero',
            TrapKind::IntegerOverflow => 'integer overflow',
            TrapKind::InvalidConversionToInteger => 'invalid conversion to integer',
        };
        $this->assertStringContainsString(
            $actualErrorMessage,
            $expectedErrorMessage,
            'trap kind mismatch' . $message,
        );
    }

    /**
     * Loads a module in either the binary format or the text format.
     *
     * If the binary is converted from the text format, this method also checks
     * that parsing the original text gives the same module.
     */
    private function loadModule(string $filename): Module
    {
        $filePath = self::FIXTURES_DIR . "/{$filename}";
        if (str_ends_with($filename, '.wat')) {
            return (new Parser(file_get_contents($filePath)))->parse();
        }
        $module = (new Decoder(new FileStream($filePath)))->decode();
        $source = self::findTextSource($filename);
        if ($source !== null) {
            $this->assertSame(
                self::dumpModule($module),
                self::dumpModule((new Parser($source))->parse()),
                "parsing the source of {$filename} gives a different module",
            );
        }
        return $module;
    }

    private function assertTextFormatIsInvalid(string $filename, int $line): void
    {
        $source = self::findTextSource($filename);
        $errors = null;
        if ($source !== null) {
            try {
                $errors = (new Validator((new Parser($source))->parse()))->validate()->errors;
            } catch (InvalidTextFormatException) {
                // Malformed text is also a form of invalid module.
            }
        }
        $this->assertNotSame([], $errors, "validating the source of {$filename} is expected to fail (at {$line})");
    }

    /**
     * Finds the source text of a module in the .wast file.
     *
     * wast2json does not output the source text of a module unless the module
     * is malformed.
     *
     * @return ?string
     *   Null if the module is written in the binary format.
     */
    private static function findTextSource(string $filename): ?string
    {
        // The filename is in the form of "{testsuite}.{index}.wasm".
        [$testsuite, $index] = explode('.', $filename);
        if (self::$textSources === null || self::$textSources[0] !== $testsuite) {
            $script = file_get_contents(self::FIXTURES_DIR . "/{$testsuite}.wast");
            self::$textSources = [$testsuite, WastReader::readModules($script)];
        }
        return self::$textSources[1][(int) $index];
    }

    /**
     * Converts a module so that it can be compared by ===, distinguishing NaNs
     * by their bit patterns.
     */
    private static function dumpModule(Module $module): mixed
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

    private static function convertInt64ToBinary(string $value): string
    {
        // 2^63-1 < $value
        if (bccomp(bcsub(bcpow('2', '63'), '1'), $value) < 0) {
            $value = bcsub($value, bcpow('2', '64'));
        }
        return BinaryConversion::serializeI64((int) $value);
    }
}

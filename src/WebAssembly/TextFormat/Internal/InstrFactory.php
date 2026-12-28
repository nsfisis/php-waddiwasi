<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal;

use Nsfisis\Waddiwasi\WebAssembly\Structure\Instructions\Instr;

/**
 * Creates instructions from their names.
 *
 * @internal
 */
final readonly class InstrFactory
{
    /**
     * Exponents of the natural alignment of memory instructions.
     */
    private const array NATURAL_ALIGNMENTS = [
        'i32.load' => 2,
        'i64.load' => 3,
        'f32.load' => 2,
        'f64.load' => 3,
        'i32.load8_s' => 0,
        'i32.load8_u' => 0,
        'i32.load16_s' => 1,
        'i32.load16_u' => 1,
        'i64.load8_s' => 0,
        'i64.load8_u' => 0,
        'i64.load16_s' => 1,
        'i64.load16_u' => 1,
        'i64.load32_s' => 2,
        'i64.load32_u' => 2,
        'i32.store' => 2,
        'i64.store' => 3,
        'f32.store' => 2,
        'f64.store' => 3,
        'i32.store8' => 0,
        'i32.store16' => 1,
        'i64.store8' => 0,
        'i64.store16' => 1,
        'i64.store32' => 2,
    ];

    private function __construct()
    {
    }

    /**
     * Creates an instruction that has no immediates.
     *
     * @return ?Instr
     *   Null if there is no such instruction.
     */
    public static function createWithoutImmediates(string $name): ?Instr
    {
        return match ($name) {
            'unreachable' => Instr::Unreachable(),
            'nop' => Instr::Nop(),
            'return' => Instr::Return_(),
            'drop' => Instr::Drop(),
            'memory.size' => Instr::MemorySize(),
            'memory.grow' => Instr::MemoryGrow(),
            'i32.eqz' => Instr::I32Eqz(),
            'i32.eq' => Instr::I32Eq(),
            'i32.ne' => Instr::I32Ne(),
            'i32.lt_s' => Instr::I32LtS(),
            'i32.lt_u' => Instr::I32LtU(),
            'i32.gt_s' => Instr::I32GtS(),
            'i32.gt_u' => Instr::I32GtU(),
            'i32.le_s' => Instr::I32LeS(),
            'i32.le_u' => Instr::I32LeU(),
            'i32.ge_s' => Instr::I32GeS(),
            'i32.ge_u' => Instr::I32GeU(),
            'i64.eqz' => Instr::I64Eqz(),
            'i64.eq' => Instr::I64Eq(),
            'i64.ne' => Instr::I64Ne(),
            'i64.lt_s' => Instr::I64LtS(),
            'i64.lt_u' => Instr::I64LtU(),
            'i64.gt_s' => Instr::I64GtS(),
            'i64.gt_u' => Instr::I64GtU(),
            'i64.le_s' => Instr::I64LeS(),
            'i64.le_u' => Instr::I64LeU(),
            'i64.ge_s' => Instr::I64GeS(),
            'i64.ge_u' => Instr::I64GeU(),
            'f32.eq' => Instr::F32Eq(),
            'f32.ne' => Instr::F32Ne(),
            'f32.lt' => Instr::F32Lt(),
            'f32.gt' => Instr::F32Gt(),
            'f32.le' => Instr::F32Le(),
            'f32.ge' => Instr::F32Ge(),
            'f64.eq' => Instr::F64Eq(),
            'f64.ne' => Instr::F64Ne(),
            'f64.lt' => Instr::F64Lt(),
            'f64.gt' => Instr::F64Gt(),
            'f64.le' => Instr::F64Le(),
            'f64.ge' => Instr::F64Ge(),
            'i32.clz' => Instr::I32Clz(),
            'i32.ctz' => Instr::I32Ctz(),
            'i32.popcnt' => Instr::I32Popcnt(),
            'i32.add' => Instr::I32Add(),
            'i32.sub' => Instr::I32Sub(),
            'i32.mul' => Instr::I32Mul(),
            'i32.div_s' => Instr::I32DivS(),
            'i32.div_u' => Instr::I32DivU(),
            'i32.rem_s' => Instr::I32RemS(),
            'i32.rem_u' => Instr::I32RemU(),
            'i32.and' => Instr::I32And(),
            'i32.or' => Instr::I32Or(),
            'i32.xor' => Instr::I32Xor(),
            'i32.shl' => Instr::I32Shl(),
            'i32.shr_s' => Instr::I32ShrS(),
            'i32.shr_u' => Instr::I32ShrU(),
            'i32.rotl' => Instr::I32RotL(),
            'i32.rotr' => Instr::I32RotR(),
            'i64.clz' => Instr::I64Clz(),
            'i64.ctz' => Instr::I64Ctz(),
            'i64.popcnt' => Instr::I64Popcnt(),
            'i64.add' => Instr::I64Add(),
            'i64.sub' => Instr::I64Sub(),
            'i64.mul' => Instr::I64Mul(),
            'i64.div_s' => Instr::I64DivS(),
            'i64.div_u' => Instr::I64DivU(),
            'i64.rem_s' => Instr::I64RemS(),
            'i64.rem_u' => Instr::I64RemU(),
            'i64.and' => Instr::I64And(),
            'i64.or' => Instr::I64Or(),
            'i64.xor' => Instr::I64Xor(),
            'i64.shl' => Instr::I64Shl(),
            'i64.shr_s' => Instr::I64ShrS(),
            'i64.shr_u' => Instr::I64ShrU(),
            'i64.rotl' => Instr::I64RotL(),
            'i64.rotr' => Instr::I64RotR(),
            'f32.abs' => Instr::F32Abs(),
            'f32.neg' => Instr::F32Neg(),
            'f32.ceil' => Instr::F32Ceil(),
            'f32.floor' => Instr::F32Floor(),
            'f32.trunc' => Instr::F32Trunc(),
            'f32.nearest' => Instr::F32Nearest(),
            'f32.sqrt' => Instr::F32Sqrt(),
            'f32.add' => Instr::F32Add(),
            'f32.sub' => Instr::F32Sub(),
            'f32.mul' => Instr::F32Mul(),
            'f32.div' => Instr::F32Div(),
            'f32.min' => Instr::F32Min(),
            'f32.max' => Instr::F32Max(),
            'f32.copysign' => Instr::F32CopySign(),
            'f64.abs' => Instr::F64Abs(),
            'f64.neg' => Instr::F64Neg(),
            'f64.ceil' => Instr::F64Ceil(),
            'f64.floor' => Instr::F64Floor(),
            'f64.trunc' => Instr::F64Trunc(),
            'f64.nearest' => Instr::F64Nearest(),
            'f64.sqrt' => Instr::F64Sqrt(),
            'f64.add' => Instr::F64Add(),
            'f64.sub' => Instr::F64Sub(),
            'f64.mul' => Instr::F64Mul(),
            'f64.div' => Instr::F64Div(),
            'f64.min' => Instr::F64Min(),
            'f64.max' => Instr::F64Max(),
            'f64.copysign' => Instr::F64CopySign(),
            'i32.wrap_i64' => Instr::I32WrapI64(),
            'i32.trunc_f32_s' => Instr::I32TruncF32S(),
            'i32.trunc_f32_u' => Instr::I32TruncF32U(),
            'i32.trunc_f64_s' => Instr::I32TruncF64S(),
            'i32.trunc_f64_u' => Instr::I32TruncF64U(),
            'i64.extend_i32_s' => Instr::I64ExtendI32S(),
            'i64.extend_i32_u' => Instr::I64ExtendI32U(),
            'i64.trunc_f32_s' => Instr::I64TruncF32S(),
            'i64.trunc_f32_u' => Instr::I64TruncF32U(),
            'i64.trunc_f64_s' => Instr::I64TruncF64S(),
            'i64.trunc_f64_u' => Instr::I64TruncF64U(),
            'f32.convert_i32_s' => Instr::F32ConvertI32S(),
            'f32.convert_i32_u' => Instr::F32ConvertI32U(),
            'f32.convert_i64_s' => Instr::F32ConvertI64S(),
            'f32.convert_i64_u' => Instr::F32ConvertI64U(),
            'f32.demote_f64' => Instr::F32DemoteF64(),
            'f64.convert_i32_s' => Instr::F64ConvertI32S(),
            'f64.convert_i32_u' => Instr::F64ConvertI32U(),
            'f64.convert_i64_s' => Instr::F64ConvertI64S(),
            'f64.convert_i64_u' => Instr::F64ConvertI64U(),
            'f64.promote_f32' => Instr::F64PromoteF32(),
            'i32.reinterpret_f32' => Instr::I32ReinterpretF32(),
            'i64.reinterpret_f64' => Instr::I64ReinterpretF64(),
            'f32.reinterpret_i32' => Instr::F32ReinterpretI32(),
            'f64.reinterpret_i64' => Instr::F64ReinterpretI64(),
            'i32.extend8_s' => Instr::I32Extend8S(),
            'i32.extend16_s' => Instr::I32Extend16S(),
            'i64.extend8_s' => Instr::I64Extend8S(),
            'i64.extend16_s' => Instr::I64Extend16S(),
            'i64.extend32_s' => Instr::I64Extend32S(),
            'ref.is_null' => Instr::RefIsNull(),
            'i32.trunc_sat_f32_s' => Instr::I32TruncSatF32S(),
            'i32.trunc_sat_f32_u' => Instr::I32TruncSatF32U(),
            'i32.trunc_sat_f64_s' => Instr::I32TruncSatF64S(),
            'i32.trunc_sat_f64_u' => Instr::I32TruncSatF64U(),
            'i64.trunc_sat_f32_s' => Instr::I64TruncSatF32S(),
            'i64.trunc_sat_f32_u' => Instr::I64TruncSatF32U(),
            'i64.trunc_sat_f64_s' => Instr::I64TruncSatF64S(),
            'i64.trunc_sat_f64_u' => Instr::I64TruncSatF64U(),
            'memory.copy' => Instr::MemoryCopy(),
            'memory.fill' => Instr::MemoryFill(),
            default => null,
        };
    }

    /**
     * Returns the exponent of the natural alignment of a memory instruction.
     *
     * @return ?U32
     *   Null if $name is not a load or store instruction.
     */
    public static function getNaturalAlignment(string $name): ?int
    {
        return self::NATURAL_ALIGNMENTS[$name] ?? null;
    }

    /**
     * Creates a load or store instruction.
     *
     * @param U32 $offset
     * @param U32 $align
     *
     * @return ?Instr
     *   Null if there is no such instruction.
     */
    public static function createWithMemArg(string $name, int $offset, int $align): ?Instr
    {
        return match ($name) {
            'i32.load' => Instr::I32Load($offset, $align),
            'i64.load' => Instr::I64Load($offset, $align),
            'f32.load' => Instr::F32Load($offset, $align),
            'f64.load' => Instr::F64Load($offset, $align),
            'i32.load8_s' => Instr::I32Load8S($offset, $align),
            'i32.load8_u' => Instr::I32Load8U($offset, $align),
            'i32.load16_s' => Instr::I32Load16S($offset, $align),
            'i32.load16_u' => Instr::I32Load16U($offset, $align),
            'i64.load8_s' => Instr::I64Load8S($offset, $align),
            'i64.load8_u' => Instr::I64Load8U($offset, $align),
            'i64.load16_s' => Instr::I64Load16S($offset, $align),
            'i64.load16_u' => Instr::I64Load16U($offset, $align),
            'i64.load32_s' => Instr::I64Load32S($offset, $align),
            'i64.load32_u' => Instr::I64Load32U($offset, $align),
            'i32.store' => Instr::I32Store($offset, $align),
            'i64.store' => Instr::I64Store($offset, $align),
            'f32.store' => Instr::F32Store($offset, $align),
            'f64.store' => Instr::F64Store($offset, $align),
            'i32.store8' => Instr::I32Store8($offset, $align),
            'i32.store16' => Instr::I32Store16($offset, $align),
            'i64.store8' => Instr::I64Store8($offset, $align),
            'i64.store16' => Instr::I64Store16($offset, $align),
            'i64.store32' => Instr::I64Store32($offset, $align),
            default => null,
        };
    }
}

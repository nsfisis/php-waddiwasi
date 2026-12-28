<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal;

use Nsfisis\Waddiwasi\BitOps\BinaryConversion;
use Nsfisis\Waddiwasi\BitOps\FloatTraits;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\InvalidTextFormatException;
use function assert;
use function bcadd;
use function bccomp;
use function bcdiv;
use function bcmul;
use function bcpow;
use function bcsub;
use function decbin;
use function hexdec;
use function is_infinite;
use function is_numeric;
use function ltrim;
use function max;
use function min;
use function preg_match;
use function rtrim;
use function str_pad;
use function str_repeat;
use function str_replace;
use function strlen;
use function strspn;
use function substr;

/**
 * Converts number literals to values.
 *
 * @internal
 */
final readonly class NumberParser
{
    private const string NUM = '[0-9](?:_?[0-9])*+';

    private const string HEX_NUM = '[0-9A-Fa-f](?:_?[0-9A-Fa-f])*+';

    // Exponents whose absolute value is greater than this are clamped.
    private const int EXPONENT_LIMIT = 1_000_000_000_000_000;

    private function __construct()
    {
    }

    /**
     * @return U32
     */
    public static function parseU32(string $s): int
    {
        [$sign, $magnitude] = self::parseInteger($s);
        if ($sign !== '') {
            throw new InvalidTextFormatException('unexpected token');
        }
        if ($magnitude === null || $magnitude < 0 || $magnitude > 0xFFFFFFFF) {
            throw new InvalidTextFormatException('i32 constant out of range');
        }
        return $magnitude;
    }

    /**
     * @return S32
     */
    public static function parseI32(string $s): int
    {
        [$sign, $magnitude] = self::parseInteger($s);
        $max = match ($sign) {
            '' => 0xFFFFFFFF,
            '+' => 0x7FFFFFFF,
            '-' => 0x80000000,
        };
        if ($magnitude === null || $magnitude < 0 || $magnitude > $max) {
            throw new InvalidTextFormatException('i32 constant out of range');
        }
        if ($sign === '-') {
            return -$magnitude;
        }
        return $magnitude > 0x7FFFFFFF ? $magnitude - 0x1_0000_0000 : $magnitude;
    }

    /**
     * @return S64
     */
    public static function parseI64(string $s): int
    {
        [$sign, $magnitude] = self::parseInteger($s);
        // A negative $magnitude represents an integer greater than or equal to 2^63.
        $isValid = $magnitude !== null && match ($sign) {
            '' => true,
            '+' => $magnitude >= 0,
            '-' => $magnitude >= 0 || $magnitude === PHP_INT_MIN,
        };
        if (! $isValid) {
            throw new InvalidTextFormatException('i64 constant out of range');
        }
        // Note: -PHP_INT_MIN is not representable in int.
        return $sign === '-' && $magnitude !== PHP_INT_MIN ? -$magnitude : $magnitude;
    }

    /**
     * @return F32
     */
    public static function parseF32(string $s): float
    {
        [$isNegative, $s] = self::splitSign($s);
        $bits = self::parseSpecialFloatToBits($s, FloatTraits::F32_INFINITY_BIT_PATTERN, FloatTraits::F32_MANTISSA_BITS)
            ?? self::parseHexFloatToBits($s, FloatTraits::F32_EXPONENT_BITS, FloatTraits::F32_MANTISSA_BITS)
            ?? self::parseDecimalF32ToBits($s);
        if ($isNegative) {
            $bits |= FloatTraits::F32_SIGN_MASK;
        }
        return BinaryConversion::reinterpretI32AsF32($bits);
    }

    /**
     * @return F64
     */
    public static function parseF64(string $s): float
    {
        [$isNegative, $s] = self::splitSign($s);
        $bits = self::parseSpecialFloatToBits($s, FloatTraits::F64_EXPONENT_MASK, FloatTraits::F64_MANTISSA_BITS)
            ?? self::parseHexFloatToBits($s, FloatTraits::F64_EXPONENT_BITS, FloatTraits::F64_MANTISSA_BITS)
            ?? BinaryConversion::reinterpretF64AsI64(self::parseDecimalF64($s));
        if ($isNegative) {
            $bits |= FloatTraits::F64_SIGN_MASK;
        }
        return BinaryConversion::reinterpretI64AsF64($bits);
    }

    /**
     * @return array{'' | '+' | '-', ?int}
     *   The sign and the magnitude. The magnitude is reinterpreted as a signed
     *   64-bit integer, or null if it does not fit in 64 bits.
     */
    private static function parseInteger(string $s): array
    {
        if (preg_match('/\A([+-]?)(?:0x(' . self::HEX_NUM . ')|(' . self::NUM . '))\z/', $s, $matches) !== 1) {
            throw new InvalidTextFormatException("unknown operator: integer expected, but got '{$s}'");
        }
        $sign = match ($matches[1]) {
            '+' => '+',
            '-' => '-',
            default => '',
        };
        if (isset($matches[3])) {
            return [$sign, self::decimalDigitsToInt(self::normalizeDigits($matches[3]))];
        }
        return [$sign, self::hexDigitsToInt(self::normalizeDigits($matches[2]))];
    }

    private static function decimalDigitsToInt(string $digits): ?int
    {
        if (strlen($digits) < 19) {
            return (int) $digits;
        }
        assert(is_numeric($digits));
        if (strlen($digits) > 20 || bccomp($digits, '18446744073709551615', 0) > 0) {
            return null;
        }
        if (bccomp($digits, '9223372036854775807', 0) > 0) {
            return (int) bcsub($digits, '18446744073709551616', 0);
        }
        return (int) $digits;
    }

    private static function hexDigitsToInt(string $digits): ?int
    {
        if (strlen($digits) > 16) {
            return null;
        }
        $digits = str_pad($digits, 16, '0', STR_PAD_LEFT);
        return ((int) hexdec(substr($digits, 0, 8)) << 32) | (int) hexdec(substr($digits, 8));
    }

    /**
     * Removes underscores and leading zeros.
     */
    private static function normalizeDigits(string $digits): string
    {
        return ltrim(str_replace('_', '', $digits), '0');
    }

    /**
     * @return array{bool, string}
     */
    private static function splitSign(string $s): array
    {
        return match ($s[0] ?? '') {
            '-' => [true, substr($s, 1)],
            '+' => [false, substr($s, 1)],
            default => [false, $s],
        };
    }

    private static function parseSpecialFloatToBits(string $s, int $infinity, int $mantissaBits): ?int
    {
        if ($s === 'inf') {
            return $infinity;
        }
        if ($s === 'nan') {
            return $infinity | (1 << ($mantissaBits - 1));
        }
        if (preg_match('/\Anan:0x(' . self::HEX_NUM . ')\z/', $s, $matches) === 1) {
            $payload = self::hexDigitsToInt(self::normalizeDigits($matches[1]));
            if ($payload === null || $payload <= 0 || $payload >= (1 << $mantissaBits)) {
                throw new InvalidTextFormatException('constant out of range');
            }
            return $infinity | $payload;
        }
        return null;
    }

    /**
     * @return ?int
     *   Bit pattern of the value, or null if $s is not in hexadecimal notation.
     */
    private static function parseHexFloatToBits(string $s, int $exponentBits, int $mantissaBits): ?int
    {
        $pattern = '/\A0x(' . self::HEX_NUM . ')(?:\.(' . self::HEX_NUM . ')?)?(?:[Pp]([+-]?)(' . self::NUM . '))?\z/';
        if (preg_match($pattern, $s, $matches) !== 1) {
            return null;
        }
        $fraction = str_replace('_', '', $matches[2] ?? '');
        $digits = self::normalizeDigits($matches[1] . $fraction);
        if ($digits === '') {
            return 0;
        }

        // The value is equal to $m * 2^$e.
        $e = self::parseExponent($matches[3] ?? '', $matches[4] ?? '') - 4 * strlen($fraction);
        // Take the most significant 60 bits. The rest affects the result only
        // by whether it is zero or not, so squash it into a single bit.
        $rest = substr($digits, 15);
        $m = (int) hexdec(substr($digits, 0, 15)) << 1;
        $e += 4 * strlen($rest) - 1;
        if (strspn($rest, '0') !== strlen($rest)) {
            $m |= 1;
        }

        $minExponent = 2 - (1 << ($exponentBits - 1));
        $exponent = strlen(decbin($m)) - 1 + $e;
        // Drop the lower $shift bits of $m so that the unit in the last place
        // becomes that of the result.
        $shift = max($exponent, $minExponent) - $mantissaBits - $e;
        if ($shift > 62) {
            return 0;
        }
        if ($shift <= 0) {
            $rounded = $m << -$shift;
        } else {
            $rounded = $m >> $shift;
            $remainder = $m & ((1 << $shift) - 1);
            $half = 1 << ($shift - 1);
            // Half to even
            if ($remainder > $half || ($remainder === $half && ($rounded & 1) === 1)) {
                $rounded++;
            }
        }

        $infinity = ((1 << $exponentBits) - 1) << $mantissaBits;
        if ($exponent > -$minExponent + 1) {
            throw new InvalidTextFormatException('constant out of range');
        }
        // If the mantissa is carried up by rounding, the exponent is
        // incremented properly by this addition.
        $bits = max($exponent - $minExponent, 0) * (1 << $mantissaBits) + $rounded;
        if ($bits >= $infinity) {
            throw new InvalidTextFormatException('constant out of range');
        }
        return $bits;
    }

    private static function parseDecimalF64(string $s): float
    {
        if (preg_match('/\A' . self::NUM . '(?:\.(?:' . self::NUM . ')?)?(?:[Ee][+-]?' . self::NUM . ')?\z/', $s) !== 1) {
            throw new InvalidTextFormatException("unknown operator: number expected, but got '{$s}'");
        }
        $value = (float) str_replace('_', '', $s);
        if (is_infinite($value)) {
            throw new InvalidTextFormatException('constant out of range');
        }
        return $value;
    }

    private static function parseDecimalF32ToBits(string $s): int
    {
        $value = self::parseDecimalF64($s);
        $bits = BinaryConversion::reinterpretF32AsI32($value);

        // Rounding to f64 and then to f32 gives a wrong result only if the
        // intermediate value is exactly halfway between two adjacent f32
        // values. In that case, compare it with the original literal.
        if ($value > 0.0) {
            $valueBits = BinaryConversion::reinterpretF64AsI64($value);
            $lower = BinaryConversion::reinterpretF32AsI32(BinaryConversion::reinterpretI64AsF64($valueBits - 1));
            $upper = BinaryConversion::reinterpretF32AsI32(BinaryConversion::reinterpretI64AsF64($valueBits + 1));
            if ($lower !== $upper && $value - self::f32BitsToF64($lower) === self::f32BitsToF64($upper) - $value) {
                $order = self::compareDecimalWithF64($s, $value);
                if ($order !== 0) {
                    $bits = $order < 0 ? $lower : $upper;
                }
            }
        }

        if ($bits >= FloatTraits::F32_INFINITY_BIT_PATTERN) {
            throw new InvalidTextFormatException('constant out of range');
        }
        return $bits;
    }

    private static function f32BitsToF64(int $bits): float
    {
        // Regard the infinity as the successor of the maximum finite value.
        return $bits === FloatTraits::F32_INFINITY_BIT_PATTERN ? 2.0 ** 128 : BinaryConversion::reinterpretI32AsF32($bits);
    }

    /**
     * Compares the exact value of a decimal literal with a float.
     *
     * @param float $value
     *   A positive value in the range of f32.
     */
    private static function compareDecimalWithF64(string $s, float $value): int
    {
        $result = preg_match('/\A([0-9]+)(?:\.([0-9]*))?(?:[Ee]([+-]?)([0-9]+))?\z/', str_replace('_', '', $s), $matches);
        assert($result === 1);
        $fraction = $matches[2] ?? '';
        $exponent = self::parseExponent($matches[3] ?? '', $matches[4] ?? '') - strlen($fraction);
        $digits = ltrim($matches[1] . $fraction, '0');
        $significantDigits = rtrim($digits, '0');
        $exponent += strlen($digits) - strlen($significantDigits);

        // Expand the scientific notation. The number of zeros to be padded is
        // small because the literal is known to be close to $value.
        if ($exponent >= 0) {
            $literal = $significantDigits . str_repeat('0', $exponent);
            $literalScale = 0;
        } else {
            $literalScale = -$exponent;
            $padded = str_pad($significantDigits, $literalScale + 1, '0', STR_PAD_LEFT);
            $literal = substr($padded, 0, -$literalScale) . '.' . substr($padded, -$literalScale);
        }
        assert(is_numeric($literal));

        // $value is a normal number in f64 because it is in the range of f32.
        $bits = BinaryConversion::reinterpretF64AsI64($value);
        $mantissa = bcadd((string) ($bits & FloatTraits::F64_MANTISSA_MASK), (string) (1 << FloatTraits::F64_MANTISSA_BITS), 0);
        $e = ($bits >> FloatTraits::F64_MANTISSA_BITS) - 1023 - FloatTraits::F64_MANTISSA_BITS;
        if ($e >= 0) {
            $valueScale = 0;
            $exact = bcmul($mantissa, bcpow('2', (string) $e, 0), 0);
        } else {
            $valueScale = -$e;
            $exact = bcdiv($mantissa, bcpow('2', (string) -$e, 0), $valueScale);
        }
        return bccomp($literal, $exact, max($literalScale, $valueScale));
    }

    private static function parseExponent(string $sign, string $digits): int
    {
        $digits = self::normalizeDigits($digits);
        $exponent = strlen($digits) > 15 ? self::EXPONENT_LIMIT : min((int) $digits, self::EXPONENT_LIMIT);
        return $sign === '-' ? -$exponent : $exponent;
    }
}

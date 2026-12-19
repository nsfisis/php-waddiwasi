<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\Stream;

use function assert;
use function fclose;
use function fopen;
use function fread;
use function ord;
use function sprintf;
use function strlen;
use function substr;

final class FileStream implements StreamInterface
{
    private const int BUFFER_SIZE = 4096;

    /**
     * @var resource
     */
    private readonly mixed $fp;

    private string $buffer = '';

    /**
     * @var int<0, max>
     */
    private int $bufferPos = 0;

    /**
     * @var int<0, max>
     */
    private int $bufferLen = 0;

    /**
     * @var int<0, max>
     */
    private int $fileOffset = 0;

    public function __construct(
        private readonly string $path,
    ) {
        $fp = fopen($path, 'rb');
        if ($fp === false) {
            throw new IoException("Failed to open file: {$path}");
        }
        $this->fp = $fp;
    }

    public function close(): void
    {
        fclose($this->fp);
    }

    public function read(int $bytes): string
    {
        $pos = $this->bufferPos;
        if ($pos + $bytes <= $this->bufferLen) {
            $this->bufferPos = $pos + $bytes;
            $ret = substr($this->buffer, $pos, $bytes);
            assert($ret !== '');
            return $ret;
        }
        return $this->readAcrossBuffer($bytes);
    }

    public function readByte(): int
    {
        if ($this->bufferLen <= $this->bufferPos) {
            if (! $this->fillBuffer()) {
                throw $this->unexpectedEof(1, 0);
            }
        }
        return ord($this->buffer[$this->bufferPos++]);
    }

    public function peekByte(): int
    {
        if ($this->bufferLen <= $this->bufferPos) {
            if (! $this->fillBuffer()) {
                throw $this->unexpectedEof(1, 0);
            }
        }
        return ord($this->buffer[$this->bufferPos]);
    }

    public function seek(int $bytes): void
    {
        $pos = $this->bufferPos;
        if ($pos + $bytes <= $this->bufferLen) {
            $this->bufferPos = $pos + $bytes;
            return;
        }
        $this->readAcrossBuffer($bytes);
    }

    /**
     * @phpstan-pure
     */
    public function tell(): int
    {
        return $this->fileOffset + $this->bufferPos;
    }

    public function eof(): bool
    {
        if ($this->bufferPos < $this->bufferLen) {
            return false;
        }
        return ! $this->fillBuffer();
    }

    /**
     * @param positive-int $bytes
     *
     * @return non-empty-string
     *
     * @phpstan-impure
     */
    private function readAcrossBuffer(int $bytes): string
    {
        $result = substr($this->buffer, $this->bufferPos);
        $this->bufferPos = $this->bufferLen;
        $needed = $bytes - strlen($result);

        if ($needed >= self::BUFFER_SIZE) {
            // Bypass the buffer.
            $this->discardBuffer();
            while ($needed > 0) {
                $chunk = $this->doRead($needed);
                if ($chunk === '') {
                    throw $this->unexpectedEof($bytes, strlen($result));
                }
                $result .= $chunk;
                $this->fileOffset += strlen($chunk);
                $needed -= strlen($chunk);
            }
            return $result;
        }

        while (true) {
            assert($needed > 0);
            if (! $this->fillBuffer()) {
                throw $this->unexpectedEof($bytes, strlen($result));
            }
            if ($needed <= $this->bufferLen) {
                $result .= substr($this->buffer, 0, $needed);
                $this->bufferPos = $needed;
                assert($result !== '');
                return $result;
            }
            $result .= $this->buffer;
            $this->bufferPos = $this->bufferLen;
            $needed -= $this->bufferLen;
        }
    }

    /**
     * @return bool
     *   Whether the file still has unread contents.
     *
     * @phpstan-impure
     */
    private function fillBuffer(): bool
    {
        $this->discardBuffer();
        $data = $this->doRead(self::BUFFER_SIZE);
        $this->buffer = $data;
        $this->bufferLen = strlen($data);
        return $data !== '';
    }

    private function discardBuffer(): void
    {
        $this->fileOffset += $this->bufferLen;
        $this->buffer = '';
        $this->bufferPos = 0;
        $this->bufferLen = 0;
    }

    /**
     * @param positive-int $bytes
     *
     * @phpstan-impure
     */
    private function doRead(int $bytes): string
    {
        $result = fread($this->fp, $bytes);
        if ($result === false) {
            throw new IoException("Failed to read from file: {$this->path}");
        }
        return $result;
    }

    private function unexpectedEof(int $expected, int $actual): UnexpectedEofException
    {
        return new UnexpectedEofException(sprintf('Unexpected EOF while reading from file: %s (%d bytes expected, %d bytes read)', $this->path, $expected, $actual));
    }
}

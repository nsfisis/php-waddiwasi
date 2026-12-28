<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\Tests\SpecTestsuites\Core;

use Nsfisis\Waddiwasi\Tests\SpecTestsuites\SpecTestsuiteBase;

final class TypeTest extends SpecTestsuiteBase
{
    public function testModule0(): void
    {
        $this->runModuleCommand(
            filename: 'type.0.wasm',
            name: null,
            line: 3,
        );
    }

    public function testAssertMalformed1(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'type.1.wat',
            text: 'unexpected token',
            line: 44,
        );
    }

    public function testAssertMalformed2(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'type.2.wat',
            text: 'unexpected token',
            line: 48,
        );
    }
}

<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\Tests\SpecTestsuites\Core;

use Nsfisis\Waddiwasi\Tests\SpecTestsuites\SpecTestsuiteBase;

final class ObsoleteKeywordsTest extends SpecTestsuiteBase
{
    public function testAssertMalformed0(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'obsolete-keywords.0.wat',
            text: 'unknown operator current_memory',
            line: 3,
        );
    }

    public function testAssertMalformed1(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'obsolete-keywords.1.wat',
            text: 'unknown operator grow_memory',
            line: 11,
        );
    }

    public function testAssertMalformed2(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'obsolete-keywords.2.wat',
            text: 'unknown operator get_local',
            line: 20,
        );
    }

    public function testAssertMalformed3(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'obsolete-keywords.3.wat',
            text: 'unknown operator set_local',
            line: 27,
        );
    }

    public function testAssertMalformed4(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'obsolete-keywords.4.wat',
            text: 'unknown operator tee_local',
            line: 34,
        );
    }

    public function testAssertMalformed5(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'obsolete-keywords.5.wat',
            text: 'unknown operator anyfunc',
            line: 41,
        );
    }

    public function testAssertMalformed6(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'obsolete-keywords.6.wat',
            text: 'unknown operator get_global',
            line: 48,
        );
    }

    public function testAssertMalformed7(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'obsolete-keywords.7.wat',
            text: 'unknown operator set_global',
            line: 56,
        );
    }

    public function testAssertMalformed8(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'obsolete-keywords.8.wat',
            text: 'unknown operator i32.wrap/i64',
            line: 64,
        );
    }

    public function testAssertMalformed9(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'obsolete-keywords.9.wat',
            text: 'unknown operator i32.trunc_s:sat/f32',
            line: 71,
        );
    }

    public function testAssertMalformed10(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'obsolete-keywords.10.wat',
            text: 'unknown operator f32x4.convert_s/i32x4',
            line: 78,
        );
    }
}

<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\Tests\SpecTestsuites\Core;

use Nsfisis\Waddiwasi\Tests\SpecTestsuites\SpecTestsuiteBase;

final class TokenTest extends SpecTestsuiteBase
{
    public function testAssertMalformed0(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.0.wat',
            text: 'unknown operator',
            line: 4,
        );
    }

    public function testAssertMalformed1(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.1.wat',
            text: 'unknown operator',
            line: 8,
        );
    }

    public function testModule2(): void
    {
        $this->runModuleCommand(
            filename: 'token.2.wasm',
            name: null,
            line: 15,
        );
    }

    public function testModule3(): void
    {
        $this->runModuleCommand(
            filename: 'token.3.wasm',
            name: null,
            line: 18,
        );
    }

    public function testModule4(): void
    {
        $this->runModuleCommand(
            filename: 'token.4.wasm',
            name: null,
            line: 21,
        );
    }

    public function testModule5(): void
    {
        $this->runModuleCommand(
            filename: 'token.5.wasm',
            name: null,
            line: 24,
        );
    }

    public function testModule6(): void
    {
        $this->runModuleCommand(
            filename: 'token.6.wasm',
            name: null,
            line: 27,
        );
    }

    public function testModule7(): void
    {
        $this->runModuleCommand(
            filename: 'token.7.wasm',
            name: null,
            line: 30,
        );
    }

    public function testModule8(): void
    {
        $this->runModuleCommand(
            filename: 'token.8.wasm',
            name: null,
            line: 33,
        );
    }

    public function testModule9(): void
    {
        $this->runModuleCommand(
            filename: 'token.9.wasm',
            name: null,
            line: 38,
        );
    }

    public function testModule10(): void
    {
        $this->runModuleCommand(
            filename: 'token.10.wasm',
            name: null,
            line: 43,
        );
    }

    public function testModule11(): void
    {
        $this->runModuleCommand(
            filename: 'token.11.wasm',
            name: null,
            line: 47,
        );
    }

    public function testModule12(): void
    {
        $this->runModuleCommand(
            filename: 'token.12.wasm',
            name: null,
            line: 54,
        );
    }

    public function testModule13(): void
    {
        $this->runModuleCommand(
            filename: 'token.13.wasm',
            name: null,
            line: 58,
        );
    }

    public function testModule14(): void
    {
        $this->runModuleCommand(
            filename: 'token.14.wasm',
            name: null,
            line: 62,
        );
    }

    public function testModule15(): void
    {
        $this->runModuleCommand(
            filename: 'token.15.wasm',
            name: null,
            line: 66,
        );
    }

    public function testModule16(): void
    {
        $this->runModuleCommand(
            filename: 'token.16.wasm',
            name: null,
            line: 70,
        );
    }

    public function testModule17(): void
    {
        $this->runModuleCommand(
            filename: 'token.17.wasm',
            name: null,
            line: 74,
        );
    }

    public function testModule18(): void
    {
        $this->runModuleCommand(
            filename: 'token.18.wasm',
            name: null,
            line: 82,
        );
    }

    public function testAssertMalformed19(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.19.wat',
            text: 'unknown operator',
            line: 86,
        );
    }

    public function testModule20(): void
    {
        $this->runModuleCommand(
            filename: 'token.20.wasm',
            name: null,
            line: 92,
        );
    }

    public function testAssertMalformed21(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.21.wat',
            text: 'unknown label',
            line: 96,
        );
    }

    public function testModule22(): void
    {
        $this->runModuleCommand(
            filename: 'token.22.wasm',
            name: null,
            line: 102,
        );
    }

    public function testAssertMalformed23(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.23.wat',
            text: 'unknown label',
            line: 106,
        );
    }

    public function testModule24(): void
    {
        $this->runModuleCommand(
            filename: 'token.24.wasm',
            name: null,
            line: 112,
        );
    }

    public function testModule25(): void
    {
        $this->runModuleCommand(
            filename: 'token.25.wasm',
            name: null,
            line: 115,
        );
    }

    public function testModule26(): void
    {
        $this->runModuleCommand(
            filename: 'token.26.wasm',
            name: null,
            line: 122,
        );
    }

    public function testAssertMalformed27(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.27.wat',
            text: 'unknown operator',
            line: 126,
        );
    }

    public function testModule28(): void
    {
        $this->runModuleCommand(
            filename: 'token.28.wasm',
            name: null,
            line: 132,
        );
    }

    public function testAssertMalformed29(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.29.wat',
            text: 'unknown operator',
            line: 136,
        );
    }

    public function testModule30(): void
    {
        $this->runModuleCommand(
            filename: 'token.30.wasm',
            name: null,
            line: 142,
        );
    }

    public function testAssertMalformed31(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.31.wat',
            text: 'unknown operator',
            line: 146,
        );
    }

    public function testModule32(): void
    {
        $this->runModuleCommand(
            filename: 'token.32.wasm',
            name: null,
            line: 152,
        );
    }

    public function testAssertMalformed33(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.33.wat',
            text: 'unknown operator',
            line: 156,
        );
    }

    public function testModule34(): void
    {
        $this->runModuleCommand(
            filename: 'token.34.wasm',
            name: null,
            line: 162,
        );
    }

    public function testAssertMalformed35(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.35.wat',
            text: 'unknown operator',
            line: 166,
        );
    }

    public function testModule36(): void
    {
        $this->runModuleCommand(
            filename: 'token.36.wasm',
            name: null,
            line: 172,
        );
    }

    public function testAssertMalformed37(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.37.wat',
            text: 'unknown operator',
            line: 176,
        );
    }

    public function testModule38(): void
    {
        $this->runModuleCommand(
            filename: 'token.38.wasm',
            name: null,
            line: 182,
        );
    }

    public function testAssertMalformed39(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.39.wat',
            text: 'unknown operator',
            line: 186,
        );
    }

    public function testModule40(): void
    {
        $this->runModuleCommand(
            filename: 'token.40.wasm',
            name: null,
            line: 192,
        );
    }

    public function testAssertMalformed41(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.41.wat',
            text: 'unknown operator',
            line: 196,
        );
    }

    public function testModule42(): void
    {
        $this->runModuleCommand(
            filename: 'token.42.wasm',
            name: null,
            line: 202,
        );
    }

    public function testAssertMalformed43(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.43.wat',
            text: 'unknown operator',
            line: 206,
        );
    }

    public function testModule44(): void
    {
        $this->runModuleCommand(
            filename: 'token.44.wasm',
            name: null,
            line: 212,
        );
    }

    public function testAssertMalformed45(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.45.wat',
            text: 'unknown operator',
            line: 216,
        );
    }

    public function testModule46(): void
    {
        $this->runModuleCommand(
            filename: 'token.46.wasm',
            name: null,
            line: 222,
        );
    }

    public function testAssertMalformed47(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.47.wat',
            text: 'unknown operator',
            line: 226,
        );
    }

    public function testModule48(): void
    {
        $this->runModuleCommand(
            filename: 'token.48.wasm',
            name: null,
            line: 232,
        );
    }

    public function testAssertMalformed49(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.49.wat',
            text: 'unknown operator',
            line: 236,
        );
    }

    public function testModule50(): void
    {
        $this->runModuleCommand(
            filename: 'token.50.wasm',
            name: null,
            line: 242,
        );
    }

    public function testAssertMalformed51(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.51.wat',
            text: 'unknown operator',
            line: 246,
        );
    }

    public function testModule52(): void
    {
        $this->runModuleCommand(
            filename: 'token.52.wasm',
            name: null,
            line: 252,
        );
    }

    public function testAssertMalformed53(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.53.wat',
            text: 'unknown operator',
            line: 256,
        );
    }

    public function testAssertMalformed54(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.54.wat',
            text: 'unknown operator',
            line: 264,
        );
    }

    public function testAssertMalformed55(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.55.wat',
            text: 'unknown operator',
            line: 270,
        );
    }

    public function testAssertMalformed56(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.56.wat',
            text: 'unknown operator',
            line: 276,
        );
    }

    public function testAssertMalformed57(): void
    {
        $this->runAssertMalformedCommand(
            filename: 'token.57.wat',
            text: 'unknown operator',
            line: 282,
        );
    }
}

<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\WebAssembly\Structure\Modules;

final readonly class Data
{
    /**
     * @param string $init
     *   Binary string of the initial data.
     */
    public function __construct(
        public string $init,
        public DataMode $mode,
    ) {
    }
}

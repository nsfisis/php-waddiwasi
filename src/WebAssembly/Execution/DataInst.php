<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\WebAssembly\Execution;

final readonly class DataInst
{
    /**
     * @param string $data
     *   Binary string of the data.
     */
    public function __construct(
        public string $data,
    ) {
    }
}

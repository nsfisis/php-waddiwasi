<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use Nsfisis\Waddiwasi\WebAssembly\Execution\Extern;
use Nsfisis\Waddiwasi\WebAssembly\Execution\FuncInst;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Linker;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Runtime;
use Nsfisis\Waddiwasi\WebAssembly\Execution\Store;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\FuncType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\ValType;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Parser;

$source = file_get_contents(__DIR__ . '/hello-world.wat');
\assert($source !== false);
$module = (new Parser($source))->parse();

$store = Store::empty();
$linker = new Linker($store);

$linker->register('', 'putc', Extern::Func(FuncInst::Host(new FuncType([ValType::I32], []), function (Runtime $runtime, int $c) { printf('%c', $c); })));

$runtime = Runtime::instantiate($module, $linker);

$runtime->invoke('main', []);

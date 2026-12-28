# Waddiwasi

This is a WebAssembly runtime written in pure PHP.

It is partially compatible with the WebAssembly specification version 2.0.



## Examples

### Hello, World!

```
$ composer example:hello-world
```

The same program written in the text format (`.wat`) can also be executed without converting it to the binary format.

```
$ composer example:hello-world-wat
```


### PHP on Wasm

The PHP runtime can be compiled to WebAssembly binary. This Wasm runtime can execute it. Currently, "Hello, World!" program works on the PHP runtime on the Wasm runtime.

```
$ composer example:php-on-wasm
```



## Talks

[Talk in PHPerKaigi (in Japanese)](https://fortee.jp/phperkaigi-2024/proposal/bc5dc153-17af-4079-8f1b-2660af97e2c8)



## License

See [LICENSE](./LICENSE).

(module
  (import "" "putc" (func $putc (param i32)))
  (memory 1)
  (data (i32.const 0) "Hello, World!\n\00")

  (func (export "main")
    (local $p i32)
    (loop $continue
      (call $putc (i32.load8_u (local.get $p)))
      (local.set $p (i32.add (local.get $p) (i32.const 1)))
      (br_if $continue (i32.load8_u (local.get $p))))))

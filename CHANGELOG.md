# Changelog

All notable changes to this extension will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.8.14] - 2026-12-05

### Changed

- `deepclone_hydrate()` checks the types of properties inline when the value
  needs no conversion, and doesn't look up the declaration of a mangled key
  twice. Protected keys don't walk the parent classes anymore. Writing 8 typed
  properties needs 8% fewer instructions. For a class that has 4 parents,
  writing protected properties needs 31% fewer.

## [0.8.13] - 2026-11-22

### Fixed

- `deepclone_hydrate()` failed on Symfony's `LazyGhostTrait` objects since
  0.8.11, with "Cannot access protected property". It calls `__set()` for the
  untyped properties that were unset, and `__set()` didn't see the class that
  declares the property in `debug_backtrace()`. It sees it now, like when a
  closure bound to that class writes the property.

## [0.8.12] - 2026-11-19

### Changed

- On PHP 8.6, `deepclone_to_array()` prints the full names in the warnings
  it shares with `serialize()`, like `serialize()` does since PHP 8.6.0. The
  names returned by `__sleep()` and the names of anonymous classes aren't cut
  at their first NUL byte anymore.

## [0.8.11] - 2026-11-16

### Changed

- `deepclone_from_array()` doesn't convert an object to a string anymore when
  a payload puts it in a `string` property: it throws a `TypeError`, like
  `unserialize()`. The conversion called `__toString()` on an object that
  might not be hydrated yet, and crashed on a `BcMath\Number` that still
  waits for its state.
- `deepclone_hydrate()` doesn't create a string anymore for each key that
  names a protected or private property.
- `deepclone_to_array()` evaluates the constant expressions of a class once
  per call to find the closures they declare. It did it again for each
  closure, up to its declaration, running the constructors of attribute
  arguments each time: exporting 20,000 objects that hold the same attribute
  closure took 1.6 s, and takes 8 ms now.
- On PHP 8.5 and 8.6, `ReflectionAttribute::newInstance()` and
  `::getArguments()` cost the same as without the extension for the
  attributes that take literals only. For the others, the extension doesn't
  build the property table of each object of the instance anymore, which
  tripled the memory they use. It also skips scalars, enum cases and literal
  arrays, and needs no table to remember the objects it went through:
  instantiating an attribute that takes two objects costs 10% more than
  without the extension, down from 37%.
- `deepclone_to_array()` scans nested arrays once to tell whether they can be
  shared as is. It scanned them again at each level when one held an object:
  400 levels of 200 scalars over an object took 20 ms, and take 3 ms now.
- `deepclone_to_array()` shares the state that `__serialize()` returns when
  it holds scalars only, like it does for the arrays of properties. It copied
  it before: one million integers took 30 ms and 17 MB.
- `deepclone_to_array()` removes the scope prefix from the names of protected
  and private properties once per class, instead of once per object, and
  looks the classes it met last up by address: exporting a graph of 5,700
  objects that describe entities needs 11% fewer instructions.

### Fixed

- `deepclone_to_array()` crashed on a `stdClass` object whose property table
  has integer keys. `ArrayObject` writes such keys to the object it wraps.
- `deepclone_to_array()` crashed when `__sleep()`, `__serialize()` or a lazy
  initializer assigned a new value to a `&` reference of the graph that holds
  the object being exported.
- `deepclone_to_array()` stops at the exception that an error handler throws
  while it reads the state of an object. It went on before, and could replace
  the exception with a `NotInstantiableException`.
- `deepclone_to_array()` ran the destructor of the instances it creates to
  read the default values of a class. This happened for objects that have
  dynamic properties or that were cast to array, eg by `foreach`, and made
  the call fail when the destructor needed what the constructor sets.
- `deepclone_to_array()` merged the `&` references that `__serialize()` or
  `__sleep()` create and release while the graph is walked, as their addresses
  got reused: references are kept alive until the payload is built, like
  objects.
- The cycles of objects that `__serialize()` creates were never collected
  when the cycle collector ran during `deepclone_to_array()`.
- For classes cached by OPcache, `deepclone_to_array()` exported the
  properties that hold a default value declared with a global constant or an
  enum case, unlike without OPcache.
- `deepclone_to_array()` finds the private properties of anonymous classes
  when `__sleep()` returns them by their mangled name.
- `deepclone_hydrate()` wrote to the property table that a `stdClass` object
  shares with a clone, or with the array it was cast from or to: the write
  changed them too.
- `deepclone_hydrate()` and `deepclone_from_array()` could corrupt memory
  when the destructor of a value they replace in a `stdClass` object, or in a
  dynamic property bound to a reference, wrote to the same object.
- `deepclone_hydrate()` wrote to the lazy proxy itself once it is initialized,
  instead of its real instance. On a lazy object that isn't initialized, the
  default flags ran set hooks, and neither converted scalars to backed enums
  nor left `null` properties uninitialized.
- `deepclone_hydrate()` let `null` uninitialize a readonly property, which
  could then be written again, and bound readonly properties to references
  with `DEEPCLONE_HYDRATE_PRESERVE_REFS`.
- `deepclone_hydrate()` loads the backed enum of a property when needed to
  convert a scalar to its case. The conversion was skipped when the enum
  wasn't loaded yet.
- `deepclone_hydrate()` calls `__set()` for an untyped property that was
  unset, and writes through the reference that an untyped property holds,
  like `ReflectionProperty::setRawValue()`.
- With `DEEPCLONE_HYDRATE_PRESERVE_REFS`, the value of a reference is
  converted like other values: to the type of the property, to the case of a
  backed enum, and `null` leaves the property uninitialized.
- With `DEEPCLONE_HYDRATE_PRESERVE_REFS`, binding a reference to a new dynamic
  property triggers the "Creation of dynamic property" deprecation, like
  writing a value does.
- References bound to a typed property that a child class redeclares are
  tracked by that property. Destroying the object could corrupt memory when
  the reference was bound through the scope of the parent class.
- `deepclone_hydrate()` accepts the keys that an `(array)` cast gives to the
  private properties of an anonymous class, whose name contains a NUL byte.
- `deepclone_hydrate()` rejects mangled keys for `stdClass` objects, like for
  other classes: `"\0*\0foo"` created a public `foo` property.
- `$allowed_classes` can hold `&` references, eg after a `foreach` by
  reference on the list, like the `allowed_classes` option of `unserialize()`.
- Called from `Serializable::unserialize()`, `deepclone_from_array()` could
  corrupt memory when the payload held an object exported as a serialized
  string: unserializing it joined the context of the outer `unserialize()`
  call. Such strings are now unserialized in a context of their own.
- Called from `Serializable::serialize()`, `deepclone_to_array()` exported
  `Serializable` objects as back-references to the stream of the outer
  `serialize()` call, eg `r:2;`, which nothing else can restore. They're
  serialized in a context of their own too.
- On PHP 8.4 and 8.5, `deepclone_hydrate()` with
  `DEEPCLONE_HYDRATE_NO_LAZY_INIT` could corrupt the memory of the next
  request when user code called it while the request shuts down, eg from the
  `stream_close()` of a stream wrapper or from the save handler of a session.
- `deepclone_from_array()` built a reference that holds itself for `"refs"`
  that target each other with hard-reference markers in `"refMasks"`, which
  made the first use of the result loop forever. Such a reference takes the
  value of its target now, and is rejected when it targets itself, also
  through another reference.
- `deepclone_from_array()` throws when the stack limit is reached on deeply
  nested values and masks, on PHP 8.4+. It crashed before.
- `deepclone_from_array()` rejects named closures over abstract methods:
  calling one crashed for the methods of internal interfaces.
- String keys in `"refs"` are kept apart from reference ids. A string key
  could take the place of an id that equals its hash.
- When `deepclone_from_array()` returns lazy ghosts, their properties aren't
  bound to the `&` references that the payload itself holds anymore, like for
  other objects.
- On ZTS builds, first-class callables that an attribute declares over a
  method of another class, or over a function, were only exported as
  references to their declaration on the thread that started PHP. Other
  threads, ie all requests with FrankenPHP, required `$allow_named_closures`.
- The class that declares such a callable was remembered for the lifetime of
  the process: a request that only loaded another class that declares the
  same callable failed.
- A callable over a static method called on a child class, eg `B::m(...)`,
  was exported as the `self::m(...)` that its parent declares in a constant
  expression, and restored as a call on the parent.
- A closure over a method of a parent class, eg `parent::m(...)`, was
  restored as a closure over the method that overrides it. Such closures are
  exported with the class that declares the method, like the ones over
  non-public methods.
- `exit()` was ignored when called while `deepclone_to_array()` evaluates the
  constant expressions of a class, eg by the constructor of an attribute
  argument.
- With the extension loaded on PHP 8.5 and 8.6,
  `ReflectionAttribute::newInstance()` threw an `Error`, or didn't return,
  when the instance holds an array that references itself.
- When it reached the stack limit on deeply nested arrays,
  `deepclone_to_array()` went on level after level, each one throwing again:
  200,000 levels took 90 s and chained 16,000 errors. It throws once now.
- `deepclone_from_array()` replays the states of final internal classes like
  `BcMath\Number` before any user code runs. A payload that orders its states
  another way than `deepclone_to_array()` gave such an object to the
  `__unserialize()` or `__wakeup()` of another one before it was initialized,
  and reading a `BcMath\Number` in that state crashes.

## [0.8.10] - 2026-11-15

### Fixed

- The GC could corrupt memory when it collected the lazy ghosts that
  `deepclone_from_array()` returns, on PHP 8.4.27, 8.5.12 and 8.6. Since
  GH-24050, PHP destroys the table that `get_gc` returns for a garbage cycle.
  The extension returned a table that is part of the context of the ghosts.

## [0.8.9] - 2026-10-14

### Added

- A `package.xml`, so that `install-php-extensions` builds the extension, eg
  `install-php-extensions symfony/php-ext-deepclone@v0.8.9` in a Dockerfile.

### Changed

- `deepclone_from_array()` is faster: 14% fewer instructions on the cached
  payloads of a Symfony app, 18% on a graph of 1600 objects. It resolves
  object ids inline, and writes typed properties right after checking their
  type, like `deepclone_hydrate()` now does too.

### Fixed

- `deepclone_from_array()` read the wakeup flags of `"objectMeta"` as 32-bit
  integers, so `4294967295` read as `-1` and `-4294967296` as no flag. Only
  their sign matters now.
- When `deepclone_from_array()` returns lazy ghosts, it checks the markers of
  their properties and states right away, like for other objects. Unknown
  object or reference ids, values of the wrong type and malformed closures were
  reported on first access before.
- A const-expr closure with a negative or too large closure index is reported
  before its class is looked up, like its other malformed parts.

## [0.8.8] - 2026-10-07

### Fixed

- `deepclone_to_array()` separates the storage that `ArrayObject` and
  `ArrayIterator` return from `__serialize()`, as these classes write to it in
  place: changing such an object after the call changed the payload too.

## [0.8.7] - 2026-09-30

### Fixed

- `deepclone_to_array()` merged the objects that `__serialize()`,
  `__sleep()` or `Serializable::serialize()` create and release while the
  graph is walked, as their handles got reused, eg the dates of two
  `DatePeriod`: they're kept alive until the payload is built. This also makes
  `Serializable::serialize()` see the objects met before as back-references,
  like `serialize()` does.
- `deepclone_to_array()` calls `__serialize()` whatever its visibility, like
  `serialize()` does, instead of throwing.
- References that nothing else holds, eg after `unset()` of the other side,
  are exported as values, like `serialize()` and the polyfill do, instead of
  taking a reference id.
- `deepclone_from_array()` rejected payloads that `deepclone_to_array()`
  produced when a reference holds an array that holds a `&` to a reference
  holding an object, a closure, an enum or an array, eg `$v = [&$arr, &$arr,
  &$x]` with `$arr = ['x' => &$x]`.
- `deepclone_from_array()` rejected `Serializable` objects whose data
  references them back, eg `R:1;`, and leaked the objects already created when
  a nested `__unserialize()` threw.
- `deepclone_from_array()` writes typed properties like `unserialize()` and
  the polyfill do: `null` on a non-nullable one and a scalar on one typed with
  a backed enum throw a `TypeError` instead of leaving it uninitialized or
  casting the scalar, which `deepclone_hydrate()` still does.
- Named closures are created like `Closure::fromCallable()` does: over an
  inherited method, they got the scope of the class of their object, where
  the private properties of the parent class aren't reachable, and over a
  static method, `deepclone_to_array()` exported the class that declares it
  instead of the one it's called on, which `static::` resolves to.
- `deepclone_from_array()` rejects named closures over a non-static method
  without an object, or over a method of a class that their object or class
  doesn't extend, instead of creating them, and throws when it doesn't find
  the function of a top-level one, instead of returning `null`. It creates the
  ones over a method that `__call()` or `__callStatic()` handles, instead of
  returning `null`.
- On PHP 8.4+, `deepclone_from_array()` checks the shape of the named closures
  that lazy objects hold right away, instead of when these are first used.
- `deepclone_from_array()` rejects property names that start with a NUL byte,
  which aren't legal PHP, instead of creating them. An array cast can give
  such names to a `stdClass`, which `deepclone_to_array()` exports as they
  are, like `serialize()`.

## [0.8.6] - 2026-09-29

### Changed

- `deepclone_to_array()` lists the properties of objects and their markers
  object by object in the order of their ids, and the properties selected by
  `__sleep()` in the order it returns them, like the polyfill: both produce
  the same payloads now. `__unserialize()` gets the keys in the order of
  `__sleep()`, like with `unserialize()`, and objects with `__sleep()` are
  exported faster, eg 29% fewer instructions for Doctrine's class metadata.
- Default values returned by `__serialize()` without `__unserialize()` are
  kept: `unserialize()` writes its keys in turn, and a property named by two
  keys kept the value of the first one when the second held the default.

### Fixed

- `deepclone_to_array()` resolves the names returned by `__sleep()` like
  `serialize()`: a bare name selected the private property of a parent class
  by that name, instead of the same-named property of the object's class or,
  when there's none, nothing but a "does not exist" notice. `__sleep()` was
  also ignored on classes that declare `__unserialize()`, and returning both
  `'x'` and `"\0ParentClass\0x"` exported only one of two same-named private
  properties.
- Once the property table of an object got built, eg by `foreach`, a public or
  protected property named like a private property of a parent class was
  exported in the scope of that parent, which lost its value or aborted debug
  builds.
- `deepclone_to_array()` keeps the last of two keys resolving to the same
  property, like `unserialize()` does: a dynamic property named like a private
  property of a parent class, which `unserialize()` writes to that private
  property, or the bare and mangled names of a property returned by
  `__serialize()` without `__unserialize()`. The first one was kept, and debug
  builds of PHP aborted on the duplicate key.
- `deepclone_to_array()` leaked the class name of a private key returned by
  `__serialize()` when no such class was loaded.
- `__sleep()` triggers the warnings of `serialize()`, at the same level: for
  names returned multiple times, for unset untyped properties and for names
  that aren't strings. The warnings lost their `deepclone_to_array():` prefix,
  and the one about `__sleep()` not returning an array names the class.
- Integer keys returned by `__serialize()` without `__unserialize()` were
  dropped, and undeclared protected ones produced a payload that
  `deepclone_from_array()` rejected: both are exported as dynamic properties.
- Closed resources are reported as `Unknown resource` instead of
  `(null) resource`, and top-level resources with the message of nested ones.
- The errors about invalid allowed classes name the `$allowed_classes`
  argument, and the one about named closures of `deepclone_to_array()`
  matches the one of `deepclone_from_array()`. Neither advises installing the
  extension anymore.
- `__unserialize()` gets the numeric names of dynamic properties as integer
  keys when the class doesn't declare `__serialize()`, like with
  `unserialize()`.
- An uninitialized typed property no longer changes the order of the scopes
  in the payload once the property table of an object got built.
- Classes that refuse serialization are rejected whatever methods they
  declare, as `serialize()` does: subclasses of `SplFileInfo` and of the other
  internal classes that refuse it got through when they declared `__wakeup()`
  or `__unserialize()`. Anonymous classes, throwables included, still
  round-trip when they declare one of these.
- `deepclone_from_array()` rejects the classes that refuse serialization, as
  `unserialize()` does, instead of creating objects of them: a `Closure` or a
  `Generator` created that way crashed on first use.
- `deepclone_hydrate()` rejects the anonymous classes that declare neither
  `__wakeup()` nor `__unserialize()`, and the user subclasses of internal
  classes that refuse serialization, as the README already stated.
- `SplMinHeap`, `SplMaxHeap`, `SplPriorityQueue` and `MultipleIterator` are
  handled like `unserialize()` does, instead of being rejected as not
  instantiable by `deepclone_to_array()` and `deepclone_hydrate()`: they are
  created without their internal state, the heaps empty with their default
  flags before PHP 8.5, and `MultipleIterator` without its iterators. Their
  user subclasses already were.
- The classes of the dom, xsl, mysqli and soap extensions that have no
  serialization API, like `DOMNodeList`, `XSLTProcessor`, `mysqli` or, on PHP
  8.6, `SoapClient`, are handled like `unserialize()` does too, instead of
  being rejected as not instantiable: they are created without their internal
  state. Classes of other extensions in that case, like `Redis` or `Imagick`,
  are still rejected, as some of them crash when used without their
  constructor.
- `deepclone_from_array()` throws `DeepClone\NotInstantiableException` for
  abstract classes, interfaces, traits and enums, like `deepclone_hydrate()`
  and the polyfill do, instead of an `Error`.
- `deepclone_hydrate()` words its `DeepClone\NotInstantiableException`
  messages `Type "X" is not instantiable.` like the other functions and the
  polyfill do, instead of `Class "X" is not instantiable.`.
- `deepclone_from_array()` reports invalid ids of `objectMeta` and
  `properties` by their key, like the polyfill does: string keys were reported
  by their hash, and negative ones as unsigned.
- `deepclone_from_array()` rejects markers of masks that match no value, of
  `refMasks` that match no reference and of `resolve` that match no value of
  their property, like the polyfill does, instead of ignoring them.
- `deepclone_from_array()` rejects the internal classes that keep their state
  out of their properties, like `deepclone_to_array()` and
  `deepclone_hydrate()` do, instead of creating them without that state when a
  payload names them: some, like `Relay\Table`, crash PHP that way. This
  includes `IteratorIterator` and the other internal iterators wrapping
  another one.
- The three functions reject the user classes that extend such internal
  classes without declaring a serialization API, eg a subclass of
  `RedisCluster`, which crashed PHP the same way.
- `deepclone_to_array()` keeps the marker of closures held by `&`
  references: named ones, and the ones declared in constant expressions, came
  back as the arrays that encode them.
- `deepclone_to_array()` crashed on malformed mangled keys returned by
  `__serialize()`, eg `"\0"` or `"\0*"`: they're skipped with the notice
  `unserialize()` triggers before failing on them. Once their property table
  got built, the private properties of anonymous classes also got a scope that
  `deepclone_from_array()` rejected.
- `deepclone_hydrate()` crashed when binding a `&` reference to an untyped
  property with `DEEPCLONE_HYDRATE_CALL_HOOKS | DEEPCLONE_HYDRATE_PRESERVE_REFS`.
- `deepclone_hydrate()` throws the `TypeError` of PHP for `null` on a
  non-nullable typed property of an internal class, like the polyfill does,
  instead of leaving it uninitialized: their methods expect it initialized, eg
  `Exception::getTraceAsString()` crashed.

## [0.8.5] - 2026-09-23

### Added

- PHP 8.6 support, with Windows DLLs.

## [0.8.4] - 2026-09-23

### Fixed

- `deepclone_to_array()` initializes lazy objects before exporting them, like
  `clone` does and regardless of `SKIP_INITIALIZATION_ON_SERIALIZE`: they were
  exported without their state, including the lazy ghosts
  `deepclone_from_array()` creates since 0.8.0. A lazy proxy is exported as an
  instance of its own class holding the state of its real instance.
- References bound to properties are kept, declared or dynamic, and
  `deepclone_from_array()` binds them back instead of rejecting them on
  dynamic properties. They were lost once the property table of an object got
  built, eg by `foreach`, and on lazy proxies.
- A property bound to a variable outside the exported graph produced a
  payload that `deepclone_from_array()` rejected, while `deepclone_to_array()`
  wrote through a dangling pointer, which could corrupt the refcount of other
  values.
- `deepclone_hydrate()` with `DEEPCLONE_HYDRATE_PRESERVE_REFS` aborted debug
  builds when a reference targeted a dynamic or hooked property or an
  uninitialized lazy object, and so did lazy ghosts of `deepclone_from_array()`
  on dynamic properties.
- `deepclone_from_array()` rejects more malformed payloads with a
  `ValueError`, where it could abort debug builds or read freed memory: enum
  values that aren't cases, reference records pointing to themselves, and
  malformed hard-reference slots nested in arrays. References that no marker
  declares are copied by value instead of linking the result to the input.
- Payload masks don't carry placeholders or empty entries anymore, making
  payloads identical to the polyfill's.

## [0.8.3] - 2026-08-24

### Fixed

- Compatibility with php-src master, where the `$this` a closure is bound to
  became a `zend_object*` instead of a `zval*`
  ([fbb2e1f](https://github.com/php/php-src/commit/fbb2e1f23d624503e823b43137be17846f211079),
  [7a5e452](https://github.com/php/php-src/commit/7a5e452f14ce2e4719d6e86586652a2fad8c3697)).
  Built against those headers, `deepclone_to_array()` encoded every bound
  closure as unbound, and the lazy ghosts of `deepclone_from_array()`
  segfaulted in `zend_lazy_object_init()` on first touch. PHP 8.2 to 8.5 are
  unaffected.

## [0.8.2] - 2026-06-30

### Changed

- On PHP 8.6+, hydration writes route through the new
  `zend_reflection_property_set_raw_value()` and
  `zend_reflection_property_set_raw_value_without_lazy_initialization()`
  PHPAPI helpers exposed by ext/reflection
  ([php/php-src#21763](https://github.com/php/php-src/pull/21763)), replacing
  the userland `ReflectionProperty` round-trip previously used to set raw
  values on typed, hooked, and lazy properties. Behavior is unchanged; PHP
  8.4 / 8.5 keep the userland fallback.

## [0.8.1] - 2026-06-12

### Fixed

- An unescaped double quote in the `allow_named_closures` refusal message
  terminated the C string literal early and broke compilation on every
  platform.

## [0.8.0] - 2026-06-12

### Added

- `deepclone_to_array()` and `deepclone_from_array()` gained a third
  parameter, `bool $allow_named_closures = false`, gating the by-name
  encoding of closures over named callables (first-class callables such as
  `strlen(...)`, `$obj->method(...)`, `Cls::method(...)`, and
  `Closure::fromCallable()`). Both ends must enable it: with it off (the
  default) `deepclone_to_array()` refuses to encode such a closure and
  `deepclone_from_array()` rejects any payload carrying a by-name closure
  marker, before instantiating anything. A by-name payload can mint a
  `Closure` over any function or method of that name, including internal
  functions like `system()`, so it is restricted to ends that trust each
  other. See SECURITY.md.
- On PHP 8.5+, first-class callables over a method of their own declaring
  class declared in a constant expression (e.g.
  `#[When(self::isStrict(...))]`) now serialize as a reference to their
  declaration site (the same code-free, `allowed_classes`-gated payload as
  anonymous const-expr closures), instead of by name. They round-trip
  without `$allow_named_closures`, restoring the attribute-cache use case for
  first-class-callable arguments. References whose declaring class cannot be
  derived from the closure (cross-class or global-function callables,
  inherited methods, runtime-created callables) still take the by-name path
  and require the opt-in.

### Changed

- **BC break.** Closures over named callables no longer serialize or resolve
  by default; they now require `$allow_named_closures` on both
  `deepclone_to_array()` and `deepclone_from_array()` (see Added). Code that
  relied on the previous unconditional by-name behavior must pass the flag.
  Closures declared in constant expressions are unaffected.

- On PHP 8.4+, `deepclone_from_array()` now creates object nodes whose
  payload slots or replayed `__unserialize` state carry a named-closure or
  const-expr-closure marker as
  native lazy ghosts: all object identities (back-references, shared `&`
  references, `===`) exist when the call returns, but those nodes' property
  hydration, closure resolution included, is deferred until the engine
  first touches each of them. Resolving closures (fake-closure creation,
  attribute-args re-evaluation) is the measurably expensive part of
  hydration, so deferral is restricted to the nodes that carry them; plain
  value slots hydrate eagerly as before (copy-on-write makes them cheaper
  to hydrate than to ghost), as do internal classes, `stdClass` and
  zero-declared-property classes, all mixing freely with lazy ones.
  Closure-bearing `__wakeup`/`__unserialize` nodes defer too: their hook
  runs at the end of their own initialization instead of in the global
  children-first replay sequence, while per-entry validation stays inside
  the call. On PHP 8.2/8.3 everything keeps hydrating eagerly. Structural
  validation and `$allowed_classes` enforcement (including the
  const-expr-closure gate) remain eager; only value-level resolution errors
  (e.g. a stale const-expr closure line, a named-closure target that no
  longer exists) surface at first access instead of inside
  `deepclone_from_array()`, where the engine reverts the ghost and keeps it
  retryable. The shared hydration state lives in the new internal-only
  `DeepClone\HydrationContext` class;
  `ReflectionClass::getLazyInitializer()` returns a Closure bound to it.
  Abandoned half-hydrated graphs are reclaimed by the cycle collector. One
  documented deferral residue: type sources for shared `&` references bound
  to typed properties are registered per node as it hydrates, so a write
  through such a reference is only checked against the already-hydrated
  holders (see README).

### Fixed

- Binding a shared `&` reference to a *typed* declared property aborted
  debug builds (engine deref assertion) and skipped type-source registration
  on release builds, so later writes through the reference bypassed the
  property type. `deepclone_from_array()` and
  `deepclone_hydrate(..., DEEPCLONE_HYDRATE_PRESERVE_REFS)` now mirror
  `unserialize()`: the referenced value is verified against the property
  type and the property is registered as a type source of the reference.
- Resolving an object-ref marker (`true`) against a *ref id* returned either
  an alias or a by-value snapshot of the shared slot depending on which
  consumer resolved first. It is now always a by-value snapshot (deref
  before copy), making the result independent of hydration order, a
  prerequisite for lazy mode, where that order is the user's touch order.
  Such payloads are only ever hand-crafted: `deepclone_to_array()` never
  emits object-ref markers with negative ids.

## [0.7.2] - 2026-06-10

### Fixed

- `deepclone_to_array()` now resolves the `IS_INDIRECT` slots that internal
  classes may leave in the state returned by `__serialize()` (e.g.
  `Random\Randomizer` before PHP 8.3, whose raw property table points into
  the object). The payload previously retained those pointers, and using it
  after the source object was released crashed `deepclone_from_array()` on
  PHP 8.2.

## [0.7.1] - 2026-06-10

### Added

- `deepclone_to_array()` / `deepclone_from_array()` now round-trip closures
  declared in constant expressions (PHP 8.5+: attribute arguments, class
  constants, enum cases, property and parameter defaults, and property hooks).
  Such closures are compile-time-checked to be static and capture-free, so
  they carry no state and are encoded by their declaration site (a new mask
  marker) rather than by code. `deepclone_from_array()` re-evaluates the
  addressed constant expression, selects the closure by a depth-first index,
  and verifies the declaration line still matches, so a payload that outlived a
  code change fails loudly with a "stale payload" error instead of resolving to
  a moved closure. The payload carries names and indices only, never code;
  `allowed_classes` gates both directions (`Closure` to encode, the declaring
  class to decode). Closures created at runtime, and any the scanner cannot
  match, keep throwing `\DeepClone\NotInstantiableException` as before.

### Fixed

- `deepclone_from_array()` now rejects, with a `\ValueError`, a payload that
  creates an object of a class with `__unserialize()` without flagging it for
  its negative-wakeup state replay. Such a crafted payload previously built a
  bare `object_init_ex()` shell that `__unserialize()` never initialized; for
  `BcMath\Number` the `bc_num` stays `NULL` and any operation on it crashed.
  `deepclone_to_array()` only ever emits such a class with the replay flag, so
  well-formed payloads are unaffected (php/php-src#22259 proposed an engine-side
  guard but was declined, as the state is unreachable from userland).

## [0.6.1] - 2026-06-09

### Fixed

- `deepclone_hydrate()` now refuses an internal `final` class with a
  serialization API whose empty serialization payload cannot reconstruct an
  instance (e.g. `BcMath\Number`, whose `bc_num` stays `NULL` until
  `__construct()`/`__unserialize()` runs), throwing the documented
  `\DeepClone\NotInstantiableException` instead of injecting properties into a
  half-built `create_object` shell, which produced an uninitialized object
  that crashed on first use. The engine already refuses
  `ReflectionClass::newInstanceWithoutConstructor()` for such classes; this
  matches that behaviour and the polyfill. The instantiability probe runs under
  `serialize_lock` so it stays isolated when `deepclone_hydrate()` is called
  from inside another `unserialize()` (e.g. `Serializable::unserialize()`).
  Round-trip via `deepclone_to_array()` / `deepclone_from_array()` is
  unaffected; it replays the real state through `__unserialize()`
  (symfony/symfony#64323).
- `deepclone_from_array()` now rejects a malformed payload whose serialized
  class-name blob (a string whose second byte is `:`) decodes to a non-object
  via `unserialize()`, instead of storing the scalar/array result and later
  dereferencing it as a `zend_object*`. Such a payload now throws the documented
  `\ValueError`.
- `deepclone_from_array()` no longer negates a `PHP_INT_MIN` reference id while
  resolving the object-reference, named-closure, and top-level `prepared`
  paths. Negating `ZEND_LONG_MIN` is signed-overflow undefined behaviour; the
  guard already present on the hard-ref path is now applied to the three sibling
  sites, which reject the malformed id with a `\ValueError`.
- Numeric property names (e.g. `$o->{'999'}`) now round-trip through
  `deepclone_to_array()` / `deepclone_from_array()`, matching
  `serialize()`/`unserialize()` (symfony/symfony#64548). `deepclone_to_array()`
  emitted such names as a non-canonical string array key, which both differed
  from the polyfill's `(array)`-cast output and broke as soon as the payload
  passed through `var_export()`/`require` (the OPcache cache-file use case) or
  JSON, where `"999"` re-normalizes to the integer `999` — a key
  `deepclone_from_array()` then rejected. Numeric names are now stored as the
  canonical integer key on output and accepted as integer keys on input.
  Non-canonical names such as `"007"` correctly remain strings.

## [0.6.0] - 2026-04-26

### Removed

- `deepclone_hydrate()` no longer treats the special `"\0"` key as SPL
  internal state. `ArrayObject`, `ArrayIterator`, and `SplObjectStorage`
  all ship `__serialize` / `__unserialize` since PHP 7.4 — callers can
  populate them by instantiating with `deepclone_hydrate()` and calling
  `__unserialize()` with the documented array shape, or by round-tripping
  via `deepclone_from_array()` which routes through `__unserialize`
  natively. The mangled-key resolution path (`"propName"`, `"\0*\0prop"`,
  `"\0Class\0prop"`) is unchanged.

  This removes ~80 lines of bespoke SPL handling — `offsetSet` loops,
  constructor invocation, packed-array shape validation, error paths —
  that duplicated what the classes natively expose. Symfony's
  `Hydrator::hydrate()` / `Instantiator::instantiate()` retain BC by
  translating the legacy `"\0"` shape to `__unserialize()` in user-land.

## [0.5.1] - 2026-04-17

### Fixed

- `deepclone_to_array()` heap-use-after-free when a referenced value
  is copied into an array that later transitions from packed to hash
  storage. `dc_copy_array` stashed pointers into the dst hash in
  `ref_entry->tree_pos` for later dtor; the first insert with a string
  key triggered `zend_hash_packed_to_hash()` which freed the packed
  storage, leaving earlier tree_pos pointers dangling. Fix: force
  mixed/hash storage on dst before the loop.
- `deepclone_to_array()` unsound refcount-based pool-skip: skipping the
  object-pool lookup when `Z_REFCOUNT_P(src) == 1` (without
  `__serialize`) was incorrect when the object is reached via a SHARED
  parent array — the parent is walked multiple times and the object is
  visited twice, but the skip bypassed the pool and tripped
  `zend_hash_index_add_new`'s assertion on the second visit. Fix:
  always do the pool lookup.
- `deepclone_to_array()` `scope_name` leak on private-property skip:
  the `goto next_prop` paths (for `__sleep`-filtered or proto-identical
  values) bypassed the release of `scope_name` allocated in the
  private-key branch. Fix: track `scope_name_owned` and release at
  `next_prop`.
- `deepclone_from_array()` DoS via unbounded IS_LONG `objectMeta`
  count: a 59-byte payload with `objectMeta` as a large integer (e.g.
  `844067442`) triggered multi-GB allocations. Fix: cap the IS_LONG
  form at 1 << 20 (1M); payloads needing more should use the array form
  which is naturally bounded by hash-table size.

All four were found by libFuzzer harnesses with ASAN/UBSAN — two
targeting `deepclone_from_array()` and `deepclone_hydrate()` directly,
and one round-trip harness that builds a graph from a tiny stack
machine and feeds it through `deepclone_to_array()` /
`deepclone_from_array()`. Total: 8.47M executions on hydrate and
6.98M on from_array clean after fixes, plus ~million roundtrip execs.

## [0.5.0] - 2026-04-16

### BC Break

- `deepclone_hydrate()` now interprets `$vars` exclusively as a flat
  mangled-key array (the shape `(array) $obj` produces). The per-class
  scoped shape (`[$class => ['prop' => $val]]`) is no longer supported —
  callers passing the old shape will hit the `"invalid mangled key"` /
  `"not a parent"` errors on NUL-prefixed keys, or silently create a
  dynamic property named after the class on non-NUL keys. Migrate by
  flattening: for each scope entry, use bare names for public / protected
  / most-derived-private, and `"\0ScopeClass\0prop"` for parent-private
  props. Motivation: the two shapes were functionally equivalent (same
  resolution path, same slot writes), and keeping both required an
  intermediate scoped_props HashTable + a double-pass write. Dropping
  scoped mode simplifies the dispatcher into a single key-parse + write
  loop, and removes ~200 lines of C.
- `DEEPCLONE_HYDRATE_MANGLED_VARS` constant removed — flat mangled is
  now the only mode, so the flag is redundant. Callers who were passing
  the flag can simply drop it.
- `DEEPCLONE_HYDRATE_PRESERVE_REFS` flag value changed from `1 << 3` to
  `1 << 2` (filling the slot vacated by `DEEPCLONE_HYDRATE_MANGLED_VARS`).
  Symbolic references via the constant name are unaffected; anyone using
  the raw integer value `4` now gets `PRESERVE_REFS` instead of the old
  `MANGLED_VARS` — in practice both are the flags real callers pass, so
  the arithmetic happens to line up.

### Fixed

- `deepclone_hydrate()` rejects the SPL-internal-state `"\0"` key on
  objects that don't support it (anything other than `SplObjectStorage`,
  `ArrayObject`, `ArrayIterator`) with a `ValueError`. Previously the
  value silently landed in `obj->properties` as a NUL-named dynamic
  property.
- `deepclone_hydrate()` rejects malformed SPL `"\0"` payloads: a
  non-even-count pair stream for `SplObjectStorage` and a payload with
  more than 3 ctor args for `ArrayObject` / `ArrayIterator`. Both were
  previously tolerated silently (odd tail dropped; excess args truncated).
- `deepclone_hydrate()` no longer direct-writes `IS_PROP_UNINIT` to a
  lazy object's slot via the `null` → uninitialized shortcut. The
  shortcut is now gated on `zend_lazy_object_initialized(obj)`, so
  `DEEPCLONE_HYDRATE_NO_LAZY_INIT` + lazy objects fall through to the
  Reflection-based path instead of bypassing the lazy-props bookkeeping.
- `deepclone_from_array()` cross-validates `objectMeta` wakeup flags
  against `states` entries: each state entry must match the sign
  advertised in `objectMeta[id][1]` (positive → `__wakeup`, negative →
  `__unserialize`), and any id flagged for state replay without a
  matching entry is rejected. Closes a validation hole where payloads
  with impossible meta like `[0, 999]` or `[0, -123]` were accepted.
- `deepclone_from_array()` routes writes to undeclared property names
  on non-stdClass objects through `zend_update_property_ex()` instead
  of `zend_std_write_property()`, respecting overridden `write_property`
  handlers on internal classes and extensions. Matches the
  `deepclone_hydrate()` path.
- `deepclone_from_array()` throws `ValueError` on out-of-range object
  ids in `"properties"` entries (previously silently skipped).

### Changed

- `deepclone_from_array()` object-creation loop drops the pointer-scan
  over `class_names[]` that recovered the class id per object. A
  per-object `uint32_t class_id` is stored directly from the
  `objectMeta` parse, turning an O(N × K) step into O(N) on payloads
  with many objects across many classes.
- `deepclone_hydrate()` caches the `offsetSet` method lookup across
  iterations on `SplObjectStorage` `"\0"` payloads (was re-resolved
  by name on every entry).

## [0.4.0] - 2026-04-15

### BC Break

- `deepclone_hydrate()` no longer preserves PHP `&` references from `$vars`
  onto the target property slots by default. Incoming reference zvals are
  dereferenced on write (`ZVAL_DEREF`), so property slots hold plain values
  instead of ref links. Pass the new `DEEPCLONE_HYDRATE_PRESERVE_REFS` flag
  in `$flags` to opt back into the old behavior. Motivation: the ref-preserving
  path requires a per-call probe of the input array, which dominated cost for
  typical DTO hydration; making it opt-in brings the polyfill in line with
  Reflection-based hydrators on ref-less input. Callers that intentionally
  share a value slot between two properties (or between a property and a
  caller-side variable) need to add the flag.

### Added

- `DEEPCLONE_HYDRATE_PRESERVE_REFS` constant — see BC break above. Composes
  with `DEEPCLONE_HYDRATE_MANGLED_VARS`, `DEEPCLONE_HYDRATE_CALL_HOOKS`, and
  `DEEPCLONE_HYDRATE_NO_LAZY_INIT`.

### Changed

- `deepclone_hydrate()` scoped-mode property-name validation now matches
  `unserialize()` permissiveness: integer keys coerce to strings on dynamic
  property access; NUL-in-middle names are stored as raw dynamic properties
  (same as `unserialize()` on an `O:…` payload with a NUL-containing key);
  NUL-prefix names surface the engine's native `Error: Cannot access property
  starting with "\0"`. The pre-v0.4.0 `ValueError` was stricter than
  `unserialize()` and cost a per-prop validation in the hot path; dropping it
  aligns the semantics and saves hot-path work. `DEEPCLONE_HYDRATE_MANGLED_VARS`
  mode still parses and validates mangled keys.

## [0.3.1] - 2026-04-15

### Fixed

- `deepclone_hydrate()` error messages for NUL-containing property names
  in scoped mode referenced the pre-v0.3.0 `$scoped_vars`/`$mangled_vars`
  parameters. Updated to point at `DEEPCLONE_HYDRATE_MANGLED_VARS` and
  the new `$flags` argument.

## [0.3.0] - 2026-04-15

### BC Break

- `deepclone_hydrate()` now takes a single `$vars` array instead of
  separate `$scoped_vars` and `$mangled_vars`. The default interpretation
  is the scoped per-class shape; pass the new `DEEPCLONE_HYDRATE_MANGLED_VARS`
  flag in `$flags` to interpret `$vars` as a flat mangled-key array (the
  shape `(array) $object` produces). Old positional callers
  (`deepclone_hydrate($obj, [], $mangled)`) need to be updated to
  `deepclone_hydrate($obj, $mangled, DEEPCLONE_HYDRATE_MANGLED_VARS)`.
  As a footgun guard, passing a NUL-prefixed key in scoped mode raises
  a `ValueError` pointing at the missing flag.

### Added

- `DEEPCLONE_HYDRATE_MANGLED_VARS` constant — see BC break above.

### Changed

- `deepclone_hydrate()` silently skips readonly writes when the target
  slot already holds an identical value (`===`). Avoids "Cannot modify
  readonly property" on idempotent rehydration. Writes to uninitialized
  readonly and to different-valued readonly still obey engine semantics.
- `deepclone_hydrate()` writes `null` into a non-nullable typed property
  as `unset()` (restoring the uninitialized state) instead of raising
  `TypeError`. Nullable/mixed types keep their existing semantics.
  Hooked properties are exempt (no backing slot to "unset"; the set
  hook may handle `null` itself).
- `deepclone_hydrate()` casts scalar values to the matching backed-enum
  case when the target is a single-type (possibly nullable) backed-enum
  property and the value matches the enum's backing type (`int` ↔ int-
  backed, `string` ↔ string-backed). Unknown backing values raise the
  standard `ValueError` from `Enum::from()`. Decision rests on the
  property type only — `DEEPCLONE_HYDRATE_CALL_HOOKS` and hook presence
  don't change it. Set hooks on enum-typed properties accordingly
  receive the enum case, not the raw scalar.

### Added

- `deepclone_hydrate(..., int $flags = 0)` — new optional parameter to
  choose the write semantics for declared-property assignments:
  - `DEEPCLONE_HYDRATE_CALL_HOOKS` — `ReflectionProperty::setValue`
    semantics: invoke user-defined set hooks on hooked properties.
  - `DEEPCLONE_HYDRATE_NO_LAZY_INIT` —
    `ReflectionProperty::setRawValueWithoutLazyInitialization` semantics:
    skip the lazy initializer for each written property; realize the
    object when the last lazy property is set. Delegated to the
    Reflection API because the engine helpers the method relies on
    (`zend_lazy_object_decr_lazy_props`, `zend_lazy_object_realize`) are
    not exported as `ZEND_API`.
  - Default (0) — `setRawValue` semantics (bypass set hooks, type-check).
  - The two flags are mutually exclusive; unknown bits are rejected with
    `ValueError`.
- `deepclone_from_array()` always uses the default setRawValue semantics
  (same policy as `unserialize()` — payload-driven).

## [0.2.0] - 2026-04-14

### Added

- `deepclone_hydrate(object|string $object_or_class, array $scoped_vars = [], array $mangled_vars = []): object` —
  instantiates a class (or takes an existing object) and sets its properties,
  including private, protected, and readonly ones. Handles mangled key formats
  (`"\0ClassName\0prop"`, `"\0*\0prop"`), SPL special cases (ArrayObject,
  ArrayIterator, SplObjectStorage via `"\0"` key), and preserves PHP `&`
  references with correct type source tracking for typed properties.
- Instantiability validation for `deepclone_hydrate`: rejects the same classes
  as `deepclone_from_array` (abstract, interface, trait, enum, anonymous,
  Reflector subclasses, internal classes without serialization API). Results
  are cached per class for zero-cost repeated calls.
- `ValueError` on invalid input: integer keys in `$mangled_vars`, non-array
  values in `$scoped_vars`, mangled keys inside `$scoped_vars`, property names
  containing NUL bytes, and scopes that aren't a parent of the object's class.
- Strict scope validation in `deepclone_from_array()`: rejects unloaded
  scope-class names, scopes that aren't a parent of the target object's
  class, stdClass-scoped writes targeting non-public declared properties,
  and non-stdClass scopes referencing property names not declared on the
  scope class. Blocks scope-confusion payloads that could otherwise reach
  private slots on unrelated classes that happen to share a property name.
- Mangled-key validation in `deepclone_hydrate()`: rejects keys with a
  missing second NUL separator (e.g. `"\0broken"`) or an empty class name
  (e.g. `"\0\0prop"`) with a `ValueError` instead of silently skipping.

### Changed

- All function parameters now use snake_case to follow PHP conventions:
  `$allowed_classes`, `$object_or_class`, `$scoped_vars`, `$mangled_vars`.
- `deepclone_from_array()` now writes declared properties via direct
  `OBJ_PROP` slot access (same fast path as `deepclone_hydrate`), including
  correct `zend_reference` type-source tracking for typed properties. On a
  50-node graph this is ~25% faster and also covers a latent assertion on
  references flowing through typed user-class properties.
- Non-virtual hooked properties (PHP 8.4+) are now written via direct slot
  access, bypassing the `set` hook. Matches `ReflectionProperty::setRawValue`
  semantics: hydration restores stored state rather than re-running
  transformation logic. Virtual properties still go through the engine
  write path (they have no backing slot).
- `deepclone_to_array()` scalar fast path in the transpose loop — ~10%
  faster on graphs dominated by scalar leaves.
- Scope-class resolution in `deepclone_from_array()` uses
  `zend_lookup_class_ex(..., ZEND_FETCH_CLASS_NO_AUTOLOAD)` — leverages the
  per-`zend_string` CE cache for O(1) repeat lookups and never triggers
  autoload for scope names (scope classes must already be loaded as parents
  of validated objects).

### Fixed

- `deepclone_to_array()` no longer warns about `__sleep()`-listed typed
  properties that are uninitialized — matching native `serialize()` behavior.
- `deepclone_from_array()` rejects ref-id values equal to `ZEND_LONG_MIN` or
  non-negative — prevents signed-integer negation UB on malformed payloads.
- ZTS thread-safety: the per-class instantiability cache used by
  `deepclone_hydrate()` is now per-thread via module globals (previously a
  function-level static, racy under concurrent ZTS init).

## [0.1.1] - 2026-04-10

### Fixed

- Memory leaks on objects with `__unserialize`: spurious `GC_TRY_ADDREF` on
  arrays transferred (not shared) into the states output.
- Assertion failure in debug builds: `dc_mask_cleanup` called
  `zend_hash_apply` on a shared (refcount > 1) mask array. Fixed with
  `SEPARATE_ARRAY` before iterating.

### Changed

- Replaced `class_list`, `ce_cache`, and `objects` HashTables in
  `deepclone_from_array()` with flat C arrays for lower overhead.
- Use `zend_hash_find_known_hash()` for all interned key lookups.
- Use `DC_MASK_IS_NAMED_CLOSURE()` consistently in `dc_mask_has_closure`.
- Added Serializable code path test (`deepclone_serializable.phpt`).
- CI: added PHP debug build job for Zend MM leak detection; enabled
  ASAN LeakSanitizer (`detect_leaks=1`).

## [0.1.0] - 2026-04-10

### Added

- `deepclone_to_array(mixed $value, ?array $allowedClasses = null): array` —
  walks a PHP value graph and produces a pure-array payload (only scalars and
  nested arrays). Compatible with the wire format used by
  `Symfony\Component\VarExporter\DeepCloner`.
- `deepclone_from_array(array $data, ?array $allowedClasses = null): mixed` —
  reconstructs a value graph from a payload produced by `deepclone_to_array()`.
- `$allowedClasses` parameter on both functions, matching `unserialize()`'s
  `allowed_classes` option: `null` = allow all, `[]` = allow none,
  case-insensitive. Closures require `"Closure"` in the list.
- Two typed exceptions under the `DeepClone\` namespace, both extending
  `\InvalidArgumentException`:
  - `DeepClone\NotInstantiableException` — thrown by `deepclone_to_array()`
    when the input contains a resource or a non-instantiable class.
  - `DeepClone\ClassNotFoundException` — thrown by `deepclone_from_array()`
    when the payload references a class that no longer exists.
- Human-friendly exception messages:
  `'Type "X" is not instantiable.'`, `'Class "X" not found.'`
- Rejects internal classes that hold hidden C-level state (custom
  `create_object` handler) and declare no serialization API. Final internal
  classes are probed via `object_init_ex()` — stateless ones (e.g.
  `MongoDB\BSON\MinKey`) pass; others are rejected.
- Preserves copy-on-write for strings and scalar arrays across clones.
- Preserves object identity, PHP `&` hard references, cycles, private/protected
  properties, `__serialize`/`__unserialize`/`__sleep`/`__wakeup` semantics,
  named closures (first-class callables), and enum values.
- Fuzz tests: 500-iteration seeded round-trip + 200-iteration malformed-input
  decoder test, both 32-bit safe.
- Compatible with PHP 8.2–8.5, NTS and ZTS, on x86_64 and i386 Linux,
  macOS, and Windows.

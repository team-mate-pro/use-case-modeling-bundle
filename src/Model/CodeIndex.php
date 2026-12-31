<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Model;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\UnionType;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use Composer\InstalledVersions;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/**
 * Co robią metody: jakie obiekty tworzą, co wołają, czym odmawiają i jakich typów używają. Czyta tekst plików, nie ładuje klas.
 *
 * ponytail: typ odbiorcy wywołania znamy dla pól, parametrów, wywołań statycznych i zmiennych przypisanych z `new` albo
 * z metody z zadeklarowanym typem. Dla reszty (np. element pętli) liczy się sama nazwa metody. Gdy to zacznie mylić, dać typy z PHPStan.
 *
 * Typ to nazwa klasy albo `Klasa::metoda`, czyli typ, który ta metoda zwraca.
 *
 * @phpstan-type Call array{method: string, receiver: list<string>}
 * @phpstan-type Message array{type: string, text: ?string, caught: list<string>}
 * @phpstan-type Facts array{creates: list<string>, calls: list<Call>, own: list<string>, parameters: list<string>, first: list<string>, returns: list<string>, uses: list<string>, constants: list<string>, limiters: list<string>, rejects: list<Message>, throws: list<Message>}
 */
final class CodeIndex
{
    /** Odmowa to `Result::create(ResultType::…, 'powód')` z typem innym niż `SUCCESS…` i `ACCEPTED`. */
    private const string RESULT_TYPE = 'ResultType';
    private const string LIMITER_TYPE = 'Symfony\Component\RateLimiter\RateLimiterFactoryInterface';
    /** Metody repozytorium, których parametr mówi, jaką encję zapisują. */
    private const array WRITERS = ['store', 'save', 'add', 'remove', 'delete'];

    /** @var array<string, array<string, Facts>> klasa => metoda => fakty */
    private array $classes = [];

    /** @var array<string, list<string>> metoda => klasy, które ją mają */
    private array $owners = [];

    /** @var array<string, list<array{string, string}>> wołane metody, liczone raz na metodę */
    private array $callees = [];

    /**
     * Fakty zależą tylko od treści pliku, więc plik bez zmian bierzemy z cache i nie parsujemy go drugi raz.
     *
     * @param list<string> $paths
     * @param string|null  $cacheFile bez pliku każdy indeks parsuje wszystko od nowa
     */
    public function __construct(array $paths, ?string $cacheFile = null)
    {
        $parser = (new ParserFactory())->createForHostVersion();
        $resolver = new NodeTraverser(new NameResolver());
        $finder = new NodeFinder();
        $cached = self::readCache($cacheFile);
        $files = [];

        foreach ((new Finder())->files()->in($paths)->name('*.php')->sortByName() as $file) {
            $code = $file->getContents();
            $hash = hash('xxh128', $code);
            $files[$hash] ??= $cached[$hash] ?? self::readFile($code, $parser, $resolver, $finder);

            foreach ($files[$hash] as $name => $methods) {
                $this->classes[$name] = $methods;
                foreach (array_keys($methods) as $method) {
                    $this->owners[$method][] = $name;
                }
            }
        }

        // Zapisujemy tylko bieżące pliki, więc cache nie rośnie od starych wersji.
        if ($cacheFile !== null && (array_diff_key($files, $cached) !== [] || array_diff_key($cached, $files) !== [])) {
            (new Filesystem())->dumpFile($cacheFile, serialize(['key' => self::cacheKey(), 'files' => $files]));
        }
    }

    /** @return array<string, array<string, Facts>> klasa => metoda => fakty */
    private static function readFile(string $code, Parser $parser, NodeTraverser $resolver, NodeFinder $finder): array
    {
        $classes = [];
        foreach ($finder->findInstanceOf($resolver->traverse($parser->parse($code) ?? []), ClassLike::class) as $class) {
            if ($class->namespacedName !== null) {
                $name = $class->namespacedName->toString();
                $classes[$name] = self::readClass($name, $class, $finder);
            }
        }

        return $classes;
    }

    /** @return array<string, array<string, array<string, Facts>>> skrót treści pliku => klasa => metoda => fakty */
    private static function readCache(?string $cacheFile): array
    {
        if ($cacheFile === null || !is_file($cacheFile)) {
            return [];
        }

        // Uszkodzony plik albo inna wersja parsera: budujemy indeks od nowa.
        $cache = @unserialize((string) file_get_contents($cacheFile), ['allowed_classes' => false]);

        if (!is_array($cache) || ($cache['key'] ?? null) !== self::cacheKey()) {
            return [];
        }

        return $cache['files'];
    }

    /** Zmiana tej klasy, PHP albo php-parsera może zmienić fakty, więc unieważnia cały cache. */
    private static function cacheKey(): string
    {
        return implode('|', [hash_file('xxh128', __FILE__), PHP_VERSION, InstalledVersions::getReference('nikic/php-parser')]);
    }

    /** @return list<string> */
    public function classes(): array
    {
        return array_keys($this->classes);
    }

    public function hasMethod(string $class, string $method): bool
    {
        return isset($this->classes[$class][$method]);
    }

    /** Use case: `__invoke()`, które zwraca `Result`. */
    public function isUseCase(string $class): bool
    {
        return array_any($this->classes[$class]['__invoke']['returns'] ?? [], static fn (string $type): bool => str_ends_with($type, '\Result'));
    }

    /** @return list<string> klasy tworzone przez `new` w klasie albo w jednej metodzie */
    public function creates(string $class, ?string $method = null): array
    {
        return $this->collect($class, $method, 'creates');
    }

    /** @return list<string> typy parametrów metody */
    public function parameters(string $class, string $method): array
    {
        return $this->classes[$class][$method]['parameters'] ?? [];
    }

    /** @return list<string> typy pierwszego parametru `__invoke()`: wiadomość, którą obsługuje handler */
    public function handles(string $class): array
    {
        return $this->classes[$class]['__invoke']['first'] ?? [];
    }

    /** @return list<string> typy parametrów i użytych pól; bez metody: wszystkie w klasie, razem z konstruktorem */
    public function dependencies(string $class, ?string $method = null): array
    {
        $parameters = $this->collect($class, null, 'parameters');

        if ($method !== null) {
            $parameters = $this->parameters($class, $method);
        }

        return array_values(array_unique([...$parameters, ...$this->collect($class, $method, 'uses')]));
    }

    /** @return list<string> nazwy limiterów z `framework.rate_limiter` użytych w klasie albo metodzie */
    public function limiters(string $class, ?string $method = null): array
    {
        return array_values(array_unique($this->collect($class, $method, 'limiters')));
    }

    /** Czy klasa (albo jedna jej metoda) woła `$targetClass::$targetMethod`. */
    public function calls(string $class, ?string $method, string $targetClass, string $targetMethod): bool
    {
        return array_any(
            $this->collect($class, $method, 'calls'),
            fn (array $call): bool => $call['method'] === $targetMethod && $this->accepts($call, $targetClass),
        );
    }

    /** @return list<array{string, string}> znane metody, które klasa albo metoda woła: [klasa, metoda] */
    public function callees(string $class, ?string $method): array
    {
        $key = $class . '::' . $method;

        if (isset($this->callees[$key])) {
            return $this->callees[$key];
        }

        $callees = [];
        foreach ($this->collect($class, $method, 'calls') as $call) {
            foreach ($this->owners[$call['method']] ?? [] as $owner) {
                if ($this->accepts($call, $owner)) {
                    $callees[$owner . '::' . $call['method']] = [$owner, $call['method']];
                }
            }
        }

        return $this->callees[$key] = array_values($callees);
    }

    /**
     * Czy klasa wysyła zdarzenia nagrane w encji: samo nagranie jeszcze nic nie uruchamia,
     * a `publishEvent()` wysyła tylko podane zdarzenie, nie te z encji.
     */
    public function publishes(string $class, ?string $method = null): bool
    {
        return array_any(
            $this->collect($class, $method, 'calls'),
            static fn (array $call): bool => (str_starts_with($call['method'], 'publish') && $call['method'] !== 'publishEvent') || str_starts_with($call['method'], 'dispatch'),
        );
    }

    /** @return list<string> komunikaty odmów, także z wyjątków złapanych w use case'ie i rzucanych przez wołane metody */
    public function rejections(string $class, ?string $method = null): array
    {
        $visited = [];

        return array_values(array_unique($this->messages($this->collect($class, $method, 'rejects'), $class, $method, $visited)));
    }

    /** @return list<string> encje, które klasa zapisuje przez repozytorium, razem z wpisami, które tworzą te encje */
    public function writes(string $class, ?string $method = null): array
    {
        $entities = [];
        foreach ($this->callees($class, $method) as [$owner, $called]) {
            if (in_array($called, self::WRITERS, true)) {
                array_push($entities, ...array_filter($this->parameters($owner, $called), $this->isEntity(...)));
            }
        }

        foreach ($entities as $entity) {
            array_push($entities, ...array_filter($this->creates($entity), $this->isEntity(...)));
        }

        return array_values(array_unique($entities));
    }

    /** @return list<string> encje, które czyta widok: przez repozytoria i wskazane jako `Encja::class`, także w implementacji interfejsu */
    public function reads(string $class): array
    {
        // CRUD EasyAdmina czyta jedną encję, choć jego formularze znają też inne.
        if ($this->hasMethod($class, 'getEntityFqcn')) {
            return array_values(array_filter($this->collect($class, 'getEntityFqcn', 'constants'), $this->isEntity(...)));
        }

        $readers = [$class];

        if (interface_exists($class)) {
            $readers = array_filter($this->classes(), static fn (string $candidate): bool => is_a($candidate, $class, true));
        }

        $entities = [];
        foreach ($readers as $reader) {
            array_push($entities, ...$this->collect($reader, null, 'constants'));
            foreach ($this->dependencies($reader) as $dependency) {
                foreach (self::WRITERS as $writer) {
                    array_push($entities, ...$this->parameters($dependency, $writer));
                }
            }
        }

        return array_values(array_unique(array_filter($entities, $this->isEntity(...))));
    }

    private function isEntity(string $class): bool
    {
        return class_exists($class) && (new \ReflectionClass($class))->getAttributes('Doctrine\ORM\Mapping\Entity') !== [];
    }

    /**
     * @param list<Message>       $messages
     * @param array<string, true> $visited
     *
     * @return list<string>
     */
    private function messages(array $messages, string $class, ?string $method, array &$visited): array
    {
        $texts = [];
        foreach ($messages as $message) {
            if ($message['text'] !== null) {
                $texts[] = $message['text'];
            }

            foreach ($message['caught'] as $exception) {
                array_push($texts, ...$this->thrown($class, $method, $exception, $visited));
            }
        }

        return $texts;
    }

    /**
     * @param array<string, true> $visited
     *
     * @return list<string> komunikaty wyjątku, który może dotrzeć do tej metody z metod przez nią wołanych
     */
    private function thrown(string $class, ?string $method, string $exception, array &$visited): array
    {
        $texts = [];
        $queue = [[$class, $method]];

        // Lista rośnie w trakcie pętli: wyjątek może lecieć przez kilka metod.
        for ($i = 0; $i < count($queue); $i++) {
            [$caller, $calling] = $queue[$i];
            $key = implode(' ', [$caller, $calling, $exception]);

            if (isset($visited[$key])) {
                continue;
            }

            $visited[$key] = true;
            foreach ($this->callees($caller, $calling) as [$owner, $called]) {
                $throws = array_values(array_filter(
                    $this->collect($owner, $called, 'throws'),
                    static fn (array $throw): bool => is_a($throw['type'], $exception, true),
                ));

                if ($throws !== []) {
                    array_push($texts, ...$this->messages($throws, $owner, $called, $visited));
                }

                $queue[] = [$owner, $called];
            }
        }

        return $texts;
    }

    /**
     * Czy wywołanie może trafić w metodę klasy. Nieznany typ odbiorcy pasuje tylko, gdy metodę o tej nazwie ma jedna
     * klasa (z interfejsem i rodzicami). Dopasowanie po samej nazwie dopisywało zdarzenia i reguły obcych klas.
     *
     * @param Call $call
     */
    private function accepts(array $call, string $class): bool
    {
        $types = $this->resolve($call['receiver']);

        if ($types === []) {
            return array_all($this->owners[$call['method']] ?? [], static fn (string $owner): bool => self::related($owner, $class));
        }

        return array_any($types, static fn (string $type): bool => self::related($type, $class));
    }

    private static function related(string $first, string $second): bool
    {
        return $first === $second || is_a($first, $second, true) || is_a($second, $first, true);
    }

    /**
     * @param list<string> $types
     *
     * @return list<string> same nazwy klas
     */
    private function resolve(array $types, int $depth = 0): array
    {
        $resolved = [];
        foreach ($types as $type) {
            $parts = explode('::', $type);

            if (!isset($parts[1])) {
                $resolved[] = $type;
                continue;
            }

            if ($depth < 5) {
                array_push($resolved, ...$this->resolve($this->classes[$parts[0]][$parts[1]]['returns'] ?? [], $depth + 1));
            }
        }

        return $resolved;
    }

    /**
     * Fakty całej klasy albo metody razem z metodami tej samej klasy, które woła.
     *
     * @param key-of<Facts> $fact
     *
     * @return list<mixed>
     */
    private function collect(string $class, ?string $method, string $fact): array
    {
        $methods = $this->classes[$class] ?? [];

        if ($method === null) {
            return array_merge([], ...array_column($methods, $fact));
        }

        $names = [$method];
        // Lista rośnie w trakcie pętli: metoda pomocnicza może wołać następną.
        for ($i = 0; $i < count($names); $i++) {
            $names = array_values(array_unique([...$names, ...$methods[$names[$i]]['own'] ?? []]));
        }

        return array_merge([], ...array_map(static fn (string $name): array => $methods[$name][$fact] ?? [], $names));
    }

    /** @return array<string, Facts> */
    private static function readClass(string $className, ClassLike $class, NodeFinder $finder): array
    {
        $properties = [];
        foreach ($class->getProperties() as $property) {
            foreach ($property->props as $item) {
                $properties[$item->name->toString()] = self::types($property->type, $className);
            }
        }
        foreach ($class->getMethod('__construct')->params ?? [] as $parameter) {
            if ($parameter->isPromoted() && $parameter->var instanceof Variable) {
                $properties[(string) $parameter->var->name] = self::types($parameter->type, $className);
            }
        }

        $methods = [];
        foreach ($class->getMethods() as $method) {
            $variables = self::parameterTypes($method, $className);
            $facts = [
                'creates' => [],
                'calls' => [],
                'own' => [],
                'parameters' => array_merge([], ...array_values($variables)),
                'first' => array_values($variables)[0] ?? [],
                'returns' => self::types($method->returnType, $className),
                'uses' => [],
                'constants' => [],
                'limiters' => self::limiterNames($variables),
                'rejects' => [],
                'throws' => [],
            ];
            $body = $method->stmts ?? [];
            // Domknięcia mają własne parametry; po metodzie, żeby jej parametr miał pierwszeństwo.
            foreach ($finder->findInstanceOf($body, FunctionLike::class) as $closure) {
                $variables += self::parameterTypes($closure, $className);
            }
            foreach ($finder->findInstanceOf($body, Assign::class) as $assign) {
                if ($assign->var instanceof Variable && is_string($assign->var->name)) {
                    $variables[$assign->var->name] = array_values(array_unique([...$variables[$assign->var->name] ?? [], ...self::typeOf($assign->expr, $variables, $properties)]));
                }
            }

            foreach ($finder->find($body, static fn (): bool => true) as $node) {
                if ($node instanceof New_ && $node->class instanceof Name) {
                    $facts['creates'][] = $node->class->toString();
                    $facts['calls'][] = ['method' => '__construct', 'receiver' => [self::className($node->class, $className)]];
                } elseif ($node instanceof PropertyFetch && self::isThis($node->var) && $node->name instanceof Identifier) {
                    $property = $node->name->toString();
                    array_push($facts['uses'], ...$properties[$property] ?? []);
                    array_push($facts['limiters'], ...self::limiterNames([$property => $properties[$property] ?? []]));
                } elseif ($node instanceof ClassConstFetch && $node->class instanceof Name && $node->name instanceof Identifier && $node->name->toString() === 'class') {
                    $facts['constants'][] = self::className($node->class, $className);
                } elseif (($node instanceof MethodCall || $node instanceof NullsafeMethodCall) && $node->name instanceof Identifier) {
                    if (self::isThis($node->var)) {
                        $facts['own'][] = $node->name->toString();
                    } else {
                        $facts['calls'][] = ['method' => $node->name->toString(), 'receiver' => self::typeOf($node->var, $variables, $properties)];
                    }
                } elseif ($node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier) {
                    if ($node->class->isSpecialClassName()) {
                        $facts['own'][] = $node->name->toString();
                    } else {
                        $facts['calls'][] = ['method' => $node->name->toString(), 'receiver' => [$node->class->toString()]];
                    }
                }
            }

            $facts['rejects'] = self::readMessages($body, $finder, self::rejection(...));
            $facts['throws'] = self::readMessages($body, $finder, self::exception(...));
            $methods[$method->name->toString()] = $facts;
        }

        return $methods;
    }

    /**
     * Komunikaty podane wprost i przekazane z wyjątku: `catch (X $e) { … $e->getMessage() }`.
     *
     * @param array<Node>                                 $body
     * @param callable(Node): (array{string, ?Expr}|null) $match typ i wyrażenie z komunikatem
     *
     * @return list<Message>
     */
    private static function readMessages(array $body, NodeFinder $finder, callable $match): array
    {
        $catches = [];
        foreach ($finder->findInstanceOf($body, Catch_::class) as $catch) {
            foreach ($finder->find($catch->stmts, static fn (): bool => true) as $node) {
                $catches[spl_object_id($node)] = $catch;
            }
        }

        $messages = [];
        foreach ($finder->find($body, static fn (): bool => true) as $node) {
            $found = $match($node);

            if ($found === null || $found[1] === null) {
                continue;
            }

            [$type, $expression] = $found;
            $catch = $catches[spl_object_id($node)] ?? null;
            $text = self::text($expression);
            $caught = [];

            if ($text === null && $catch !== null && $expression instanceof MethodCall && $expression->name instanceof Identifier && $expression->name->toString() === 'getMessage') {
                $caught = array_map(static fn (Name $name): string => $name->toString(), array_values($catch->types));
            }

            $messages[] = ['type' => $type, 'text' => $text, 'caught' => $caught];
        }

        return $messages;
    }

    /** @return array{string, ?Expr}|null */
    private static function rejection(Node $node): ?array
    {
        if (!$node instanceof StaticCall || !$node->name instanceof Identifier || $node->name->toString() !== 'create' || $node->isFirstClassCallable()) {
            return null;
        }

        $type = ($node->getArgs()[0] ?? null)?->value;

        if (
            !$type instanceof ClassConstFetch || !$type->class instanceof Name || $type->class->getLast() !== self::RESULT_TYPE
            || !$type->name instanceof Identifier || $type->name->toString() === 'ACCEPTED'
            || str_starts_with($type->name->toString(), 'SUCCESS')
        ) {
            return null;
        }

        return [$type->name->toString(), ($node->getArgs()[1] ?? null)?->value];
    }

    /** @return array{string, ?Expr}|null */
    private static function exception(Node $node): ?array
    {
        if (!$node instanceof Throw_ || !$node->expr instanceof New_ || !$node->expr->class instanceof Name) {
            return null;
        }

        return [$node->expr->class->toString(), ($node->expr->getArgs()[0] ?? null)?->value];
    }

    /** Tekst wpisany wprost albo wzór z `sprintf()`. */
    private static function text(Expr $expression): ?string
    {
        if ($expression instanceof FuncCall && $expression->name instanceof Name && $expression->name->getLast() === 'sprintf') {
            $expression = ($expression->getArgs()[0] ?? null)?->value;
        }

        if ($expression instanceof String_) {
            return $expression->value;
        }

        return null;
    }

    /**
     * @param array<string, list<string>> $variables
     * @param array<string, list<string>> $properties
     *
     * @return list<string>
     */
    private static function typeOf(Node $node, array $variables, array $properties): array
    {
        if ($node instanceof Variable && is_string($node->name)) {
            return $variables[$node->name] ?? [];
        }

        if ($node instanceof PropertyFetch && self::isThis($node->var) && $node->name instanceof Identifier) {
            return $properties[$node->name->toString()] ?? [];
        }

        if ($node instanceof New_ && $node->class instanceof Name && !$node->class->isSpecialClassName()) {
            return [$node->class->toString()];
        }

        if ($node instanceof StaticCall && $node->class instanceof Name && !$node->class->isSpecialClassName() && $node->name instanceof Identifier) {
            return [$node->class->toString() . '::' . $node->name->toString()];
        }

        if (($node instanceof MethodCall || $node instanceof NullsafeMethodCall) && $node->name instanceof Identifier) {
            $method = $node->name->toString();
            $types = array_filter(self::typeOf($node->var, $variables, $properties), static fn (string $type): bool => !str_contains($type, '::'));

            return array_map(static fn (string $type): string => $type . '::' . $method, array_values($types));
        }

        return [];
    }

    /** @return array<string, list<string>> */
    private static function parameterTypes(FunctionLike $function, string $className): array
    {
        $types = [];
        foreach ($function->getParams() as $parameter) {
            if ($parameter->var instanceof Variable && is_string($parameter->var->name)) {
                $types[$parameter->var->name] = self::types($parameter->type, $className);
            }
        }

        return $types;
    }

    /** @return list<string> nazwy klas z typu, także nullable i union */
    private static function types(mixed $type, string $className): array
    {
        return match (true) {
            $type instanceof Name => [self::className($type, $className)],
            $type instanceof NullableType => self::types($type->type, $className),
            $type instanceof UnionType => array_merge([], ...array_map(static fn (mixed $part): array => self::types($part, $className), array_values($type->types))),
            default => [],
        };
    }

    private static function className(Name $name, string $className): string
    {
        if ($name->isSpecialClassName()) {
            return $className;
        }

        return $name->toString();
    }

    /**
     * Symfony wiąże limiter po nazwie: `$passwordResetLimiter` to `password_reset`.
     *
     * @param array<string, list<string>> $variables
     *
     * @return list<string>
     */
    private static function limiterNames(array $variables): array
    {
        $names = [];
        foreach ($variables as $name => $types) {
            if (in_array(self::LIMITER_TYPE, $types, true)) {
                $names[] = strtolower((string) preg_replace('/(?<=[a-z0-9])[A-Z]/', '_$0', (string) preg_replace('/Limiter$/', '', $name)));
            }
        }

        return $names;
    }

    private static function isThis(mixed $node): bool
    {
        return $node instanceof Variable && $node->name === 'this';
    }
}

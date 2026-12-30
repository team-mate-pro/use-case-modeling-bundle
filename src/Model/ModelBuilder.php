<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Model;

use TeamMatePro\UseCaseModelingBundle\Attribute\Automation;
use TeamMatePro\UseCaseModelingBundle\Attribute\Command;
use TeamMatePro\UseCaseModelingBundle\Attribute\Event;
use TeamMatePro\UseCaseModelingBundle\Attribute\Policy as PolicyAttribute;
use TeamMatePro\UseCaseModelingBundle\Attribute\Screen;
use TeamMatePro\UseCaseModelingBundle\Attribute\SliceElementInterface;
use TeamMatePro\UseCaseModelingBundle\Attribute\Toggle;
use TeamMatePro\UseCaseModelingBundle\Attribute\View;
use InvalidArgumentException;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Skanuje kod po atrybutach i składa z nich model, niezależny od formatu rysunku.
 * Atrybut daje nazwę i miejsce na rysunku. Zdarzenia, polityki, endpointy i połączenia bierze z kodu (CodeIndex, router).
 *
 * ponytail: jedna klasa na plik (PSR-4), krótka nazwa klasy unikalna w slajsie.
 *
 * @phpstan-type Found array{element: Automation|Command|Screen|View, class: string, method: ?string, diagram: string, slice: string, code: list<string>}
 */
final class ModelBuilder
{
    /** @var list<string> */
    private array $warnings = [];

    private CodeIndex $code;

    /** @var array<string, true> klasy zdarzeń: z atrybutem Event albo uruchamiające automat */
    private array $events = [];

    /** @var array<string, PolicyAttribute|Toggle> `Klasa` albo `Klasa::metoda` => atrybut */
    private array $policyAttributes = [];

    /** Początek id zdarzenia, które powstaje w innym diagramie. */
    private const string EXTERNAL = 'external';

    /** @var array<string, Policy> polityki użyte w diagramach */
    private array $policies = [];

    /** @var array<string, string> `id` z atrybutu => element, który go ma */
    private array $ids = [];

    /** @var list<Gap> */
    private array $gaps = [];

    /** @var array<string, list<string>> use case => limity z kontrolerów, które go wołają */
    private array $limitersByUseCase = [];

    /**
     * @param list<string>                                                                                                      $paths
     * @param array<string, string>                                                                                             $actors
     * @param array<string, array{title: ?string, slices: array<string, string>, elements?: list<array<string, mixed>>}>        $diagrams
     * @param array{no_class: string, rejection: string, queue: string, limiter: string, external: string, toggle_on: string, toggle_off: string}                                         $labels
     * @param array<string, array{name: string, description: string}>                                                          $sharedPolicies polityki opisane w konfiguracji
     * @param array<string, string>                                                                                             $messages       komunikat z kodu => tekst na rysunku, gdy nie ma go w tłumaczeniach
     * @param list<string>                                                                                                      $handlers       klasy handlerów Messengera
     * @param array<string, list<string>>                                                                                       $queues         wiadomość => kolejki
     * @param array<string, array{limit: int, interval: string}>                                                                $limiters
     * @param string|null                                                                                                       $cacheFile      fakty z kodu między renderami
     */
    public function __construct(
        private readonly RouterInterface $router,
        private readonly array $paths,
        private readonly array $actors,
        private readonly array $diagrams,
        private readonly array $labels,
        private readonly array $sharedPolicies = [],
        private readonly array $messages = [],
        private readonly ?TranslatorInterface $translator = null,
        private readonly array $handlers = [],
        private readonly array $queues = [],
        private readonly array $limiters = [],
        private readonly ?string $cacheFile = null,
    ) {
    }

    public function build(): Model
    {
        $this->warnings = [];
        $this->events = [];
        $this->policyAttributes = array_map(static fn (array $policy): PolicyAttribute => new PolicyAttribute($policy['name'], $policy['description']), $this->sharedPolicies);
        $this->policies = [];
        $this->gaps = [];
        $this->ids = [];
        $this->limitersByUseCase = [];
        $this->code = new CodeIndex($this->paths, $this->cacheFile);
        $byDiagram = array_fill_keys(array_keys($this->diagrams), []);
        $modeled = [];

        foreach ([...$this->scan(), ...$this->configured()] as $found) {
            $byDiagram[$found['diagram']][] = $found;
            $modeled[$found['class']] = true;
            $this->registerId($found['element']->id, implode('::', array_filter([$found['class'], $found['method']])));

            if ($found['element'] instanceof Automation) {
                $this->events += array_fill_keys(array_filter($this->triggers($found['element'], $found['class']), class_exists(...)), true);
            }
        }

        $endpoints = $this->endpointsByUseCase();
        $diagrams = [];
        foreach (array_filter($byDiagram) as $id => $elements) {
            $diagrams[] = $this->buildDiagram((string) $id, $elements, $endpoints);
        }

        $this->warnAboutGaps($modeled, $endpoints, $diagrams);

        return new Model($diagrams, $this->warnings, array_values($this->policies), $this->gaps);
    }

    /**
     * Kod, którego nie ma na rysunku: use case z endpointem, handler zdarzenia, zdarzenie i polityka bez komendy.
     *
     * @param array<string, true>         $modeled
     * @param array<string, list<string>> $endpoints
     * @param list<Diagram>               $diagrams
     */
    private function warnAboutGaps(array $modeled, array $endpoints, array $diagrams): void
    {
        $drawn = [];
        foreach ($diagrams as $diagram) {
            foreach ($diagram->nodes as $node) {
                if (!str_starts_with($node->id, self::EXTERNAL)) {
                    $drawn[(string) $node->class] = true;
                }
            }
        }

        foreach ($this->code->classes() as $class) {
            if (isset($modeled[$class])) {
                continue;
            }

            if (in_array($class, $this->handlers, true) || array_intersect($this->code->handles($class), array_keys($this->events)) !== []) {
                $this->warnings[] = sprintf('%s handles an event, but has no Automation attribute.', $class);
                $this->gaps[] = new Gap($class, NodeKind::Automation);
            } elseif ($this->code->isUseCase($class) || (isset($endpoints[$class]) && $this->code->hasMethod($class, '__invoke'))) {
                $this->warnings[] = sprintf('%s is a use case, but has no model attribute.', $class);
                $this->gaps[] = new Gap($class, NodeKind::Command);
            }
        }

        foreach (array_keys(array_diff_key($this->events, $drawn)) as $event) {
            $this->warnings[] = sprintf('Event %s is not emitted by any command.', $event);
        }

        foreach (array_diff_key($this->policyAttributes, $this->policies) as $policy => $attribute) {
            $type = 'Policy';

            if ($attribute instanceof Toggle) {
                $type = 'Toggle';
            }

            $this->warnings[] = sprintf('%s %s is not used by any command.', $type, $policy);
        }
    }

    private function registerId(?string $id, string $owner): void
    {
        if ($id === null) {
            return;
        }

        if (isset($this->ids[$id])) {
            $this->warnings[] = sprintf('Id "%s" is used more than once: %s and %s.', $id, $this->ids[$id], $owner);
        }

        $this->ids[$id] ??= $owner;
    }

    /** @return iterable<Found> */
    private function scan(): iterable
    {
        // Filtr po treści: nie ładujemy klas, które na pewno nie mają atrybutów modelu.
        $files = (new Finder())->files()->in($this->paths)->name('*.php')->contains('ModelingBundle\Attribute')->sortByName();

        foreach ($files as $file) {
            if (preg_match('/^namespace ([^;]+);/m', $file->getContents(), $match) !== 1) {
                continue;
            }

            $class = $match[1] . '\\' . $file->getBasename('.php');

            if (!class_exists($class) && !interface_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->getAttributes(Event::class) !== []) {
                $this->events[$class] = true;
                $this->registerId(self::attribute($class, Event::class)?->id, $class);
            }

            foreach ([$reflection, ...$reflection->getMethods()] as $target) {
                $method = null;

                if ($target instanceof ReflectionMethod) {
                    $method = $target->getName();
                }

                foreach ([...$target->getAttributes(PolicyAttribute::class), ...$target->getAttributes(Toggle::class)] as $attribute) {
                    $ref = implode('::', array_filter([$class, $method]));
                    $this->policyAttributes[$ref] = $attribute->newInstance();
                    $this->registerId($this->policyAttributes[$ref]->id, $ref);
                }

                foreach ($target->getAttributes(SliceElementInterface::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                    /** @var Automation|Command|Screen|View $element */
                    $element = $attribute->newInstance();
                    $parts = explode('.', $element->slice);

                    if (count($parts) !== 2) {
                        throw new InvalidArgumentException(sprintf('%s: slice "%s" must look like "diagram.slice".', $class, $element->slice));
                    }

                    yield ['element' => $element, 'class' => $class, 'method' => $method, 'diagram' => $parts[0], 'slice' => $parts[1], 'code' => []];
                }
            }
        }
    }

    /**
     * Scenariusze z konfiguracji (`diagrams.*.elements`): te same elementy co w atrybutach, dla przepływów bez klasy w kodzie.
     * Zamiast klasy mają klucz `key`, domyślnie nazwę. Wskazują nim siebie nawzajem i klasy z atrybutami.
     *
     * @return iterable<Found>
     */
    private function configured(): iterable
    {
        foreach ($this->diagrams as $diagram => $config) {
            foreach ($config['elements'] ?? [] as $element) {
                $slice = $diagram . '.' . $element['slice'];
                $name = $element['name'];
                yield [
                    'element' => match ($element['type']) {
                        'command' => new Command($slice, $name, $element['emits'], $element['rejections'], $element['policies'], id: $element['id']),
                        'view' => new View($slice, $name, $element['from'], $element['id']),
                        'automation' => new Automation($slice, $name, $element['todo'], $element['on'], $element['calls'], $element['id']),
                        'screen' => new Screen($slice, $name, $element['actor'] ?? 'user', $element['calls'], $element['reads'], $element['route'], $element['id']),
                        default => throw new InvalidArgumentException(sprintf('Unknown element type "%s".', $element['type'])),
                    },
                    'class' => $element['key'] ?? $name,
                    'method' => null,
                    'diagram' => $diagram,
                    'slice' => $element['slice'],
                    'code' => $element['code'],
                ];
            }
        }
    }

    /**
     * @param list<Found>                 $elements
     * @param array<string, list<string>> $endpoints
     */
    private function buildDiagram(string $id, array $elements, array $endpoints): Diagram
    {
        $slices = $this->diagrams[$id]['slices'] ?? [];
        $nodes = [];
        $edges = [];
        // Klasa (albo nazwa zdarzenia bez klasy) => identyfikatory elementów na rysunku.
        $commands = [];
        $views = [];
        $events = [];
        // Odwołania rozwiązujemy po zebraniu wszystkich elementów: [indeks odwołań, odwołanie, gotowy koniec, czy odwołanie jest początkiem].
        $references = [];
        $discovered = [];
        // Widoki bez `from` zasilają komendy, które zapisują czytaną encję.
        $projections = [];
        $written = [];

        foreach ($elements as ['element' => $element, 'class' => $class, 'method' => $method, 'slice' => $slice, 'code' => $extraCode]) {
            if (!isset($slices[$slice])) {
                $this->warnings[] = sprintf('Slice "%s" is not configured, appended at the end.', $element->slice);
                $slices[$slice] = $slice;
            }

            $short = self::shortName($class);
            $key = $class;

            // Metoda kontrolera zamiast use case'u: operację wykonuje framework.
            if ($method !== null && !$element instanceof Screen) {
                $short .= '::' . $method;
                $key .= '::' . $method;
            }

            $prefix = sprintf('%s/%s', $element->slice, $short);
            $code = [...$endpoints[$key] ?? [], ...$extraCode];
            $inCode = class_exists($class) || interface_exists($class);
            $nodeClass = null;

            if ($inCode) {
                $nodeClass = $class;
            }

            if ($element->name !== null && $inCode) {
                array_unshift($code, $short);
            }

            $label = $element->name ?? $short;

            if ($element instanceof Command) {
                $commandId = $prefix . '#command';
                $commands[$key][] = $commandId;
                $policies = array_map($this->describePolicy(...), $this->policiesOf($element, $class, $method));
                $conditions = $this->conditionsOf($element, $commandId);
                $nodes[] = new Node($commandId, NodeKind::Command, $slice, $label, $code, $nodeClass, policies: $policies, ref: $element->id);

                foreach ($this->eventsOf($element, $class, $method) as $ref) {
                    $event = $this->eventNode($commandId, $slice, $ref, $conditions[$ref] ?? []);
                    unset($conditions[$ref]);
                    $nodes[] = $event;
                    $edges[] = new Edge($commandId, $event->id);
                    $events[$ref][] = $event->id;

                    if ($event->kind === NodeKind::DomainEvent) {
                        $events[$key][] = $event->id;
                    }
                }

                $written[$key] = [$class, $method];
                $reasons = array_map($this->translate(...), $this->code->rejections($class, $method));
                $rejections = $element->rejections;

                if ($rejections === [] && $reasons !== []) {
                    $rejections = [$this->labels['rejection']];
                }

                foreach ($rejections as $rejection) {
                    $nodes[] = new Node($commandId . '>' . $rejection, NodeKind::Rejection, $slice, $rejection, $reasons, conditions: $conditions[$rejection] ?? []);
                    unset($conditions[$rejection]);
                    // Powody z kodu stoją przy pierwszej odmowie: kod nie mówi, do której należą.
                    $reasons = [];
                    $edges[] = new Edge($commandId, $commandId . '>' . $rejection);
                    $events[$rejection][] = $commandId . '>' . $rejection;
                }

                foreach (array_keys($conditions) as $ref) {
                    $this->warnings[] = sprintf('%s: "%s" from "paths" is neither an event nor a rejection of this command.', $commandId, $ref);
                }
            }

            if ($element instanceof View) {
                $viewId = $prefix . '#view';
                $views[$class][] = $viewId;
                $toggles = array_values(array_filter($this->detectedPolicies($class, $method), fn (string $ref): bool => $this->policyAttributes[$ref] instanceof Toggle));
                $nodes[] = new Node($viewId, NodeKind::View, $slice, $label, $code, $nodeClass, policies: array_map($this->describePolicy(...), $toggles), ref: $element->id);
                foreach ($element->from as $ref) {
                    $references[] = ['events', $ref, $viewId, true];
                }

                if ($element->from === []) {
                    $projections[$viewId] = $class;
                }
            }

            if ($element instanceof Automation) {
                $on = $this->triggers($element, $class);
                $todoId = $prefix . '#todo';
                $automationId = $prefix . '#automation';
                $nodes[] = new Node($todoId, NodeKind::View, $slice, $element->todo, [...array_map(self::shortName(...), $on), ...$this->queuesOf($on)]);
                $nodes[] = new Node($automationId, NodeKind::Automation, $slice, $label, $code, $nodeClass, ref: $element->id);
                $edges[] = new Edge($todoId, $automationId);
                foreach ($on as $ref) {
                    $references[] = ['events', $ref, $todoId, true];
                }

                $calls = $element->calls;

                if ($calls === []) {
                    $calls = [$class];
                }

                foreach ($calls as $ref) {
                    $references[] = ['commands', $ref, $automationId, false];
                }
            }

            if ($element instanceof Screen) {
                $actor = $element->actor ?? self::grantedRole($class, $method);

                if (!isset($this->actors[$actor])) {
                    $this->warnings[] = sprintf('Actor "%s" is not configured (%s).', $actor, $class);
                }

                $screenId = sprintf('%s::%s#screen', $prefix, $method);
                $nodes[] = new Node($screenId, NodeKind::Screen, $slice, $label, [...$this->screenCode($element, $class, $method), ...$extraCode], $nodeClass, $actor, ref: $element->id);
                foreach ($element->calls as $ref) {
                    $references[] = ['commands', $ref, $screenId, false];
                }
                foreach ($element->reads as $ref) {
                    $references[] = ['views', $ref, $screenId, true];
                }

                // Odkryte użycia łączymy tylko, gdy element jest w tym diagramie: bez ostrzeżeń.
                // Ekran na klasie nie zna swojej metody, więc liczy się tylko konstruktor.
                $used = [$class, ...$this->code->parameters($class, '__construct')];

                if ($method !== null) {
                    $used = [$class . '::' . $method, ...$this->code->dependencies($class, $method)];
                }

                if ($method !== null) {
                    array_push($used, ...array_map(static fn (array $callee): string => implode('::', $callee), $this->code->callees($class, $method)));
                }

                foreach (array_diff($used, $element->calls) as $ref) {
                    $discovered[] = ['commands', $ref, $screenId, false];
                }
                foreach (array_diff($used, $element->reads) as $ref) {
                    $discovered[] = ['views', $ref, $screenId, true];
                }
            }
        }

        foreach ($projections as $viewId => $class) {
            $entities = $this->code->reads($class);
            $sources = array_filter($written, fn (array $command): bool => array_intersect($entities, $this->code->writes(...$command)) !== []);

            foreach (array_keys($sources) as $ref) {
                $discovered[] = ['events', $ref, $viewId, true];
            }

            if ($sources === []) {
                $this->warnings[] = sprintf('%s: no command of diagram "%s" writes what this view reads, set "from".', $viewId, $id);
            }
        }

        $index = ['commands' => $commands, 'views' => $views, 'events' => $events];
        $discovered = array_filter($discovered, static fn (array $reference): bool => isset($index[$reference[0]][$reference[1]]));
        foreach ([...$references, ...$discovered] as [$type, $ref, $nodeId, $refIsStart]) {
            // Zdarzenie z innego diagramu rysujemy jako wejście, z dopiskiem.
            if ($type === 'events' && !isset($index['events'][$ref]) && isset($this->events[$ref])) {
                $external = $this->externalEvent($id, $nodeId, $ref, $nodes);
                $nodes[] = $external;
                $index['events'][$ref] = [$external->id];
            }

            if (!isset($index[$type][$ref])) {
                $this->warnings[] = sprintf('%s: no "%s" among %s of diagram "%s".', $nodeId, $ref, $type, $id);
            }

            foreach ($index[$type][$ref] ?? [] as $target) {
                $edge = new Edge($nodeId, $target);

                if ($refIsStart) {
                    $edge = new Edge($target, $nodeId);
                }

                $edges[] = $edge;
            }
        }

        $used = array_flip(array_filter(array_map(static fn (Node $node): ?string => $node->actor, $nodes)));
        $actors = array_intersect_key($this->actors, $used);
        foreach (array_keys(array_diff_key($used, $actors)) as $actor) {
            $actors[$actor] = (string) $actor;
        }

        return new Diagram($id, $this->diagrams[$id]['title'] ?? $id, $slices, $actors, $nodes, $edges);
    }

    /** @param list<Node> $nodes */
    private function externalEvent(string $diagram, string $nodeId, string $ref, array $nodes): Node
    {
        $slice = array_find($nodes, static fn (Node $node): bool => $node->id === $nodeId)->slice ?? '';
        $event = $this->eventNode(self::EXTERNAL . '/' . $diagram, $slice, $ref);

        return new Node($event->id, $event->kind, $slice, $event->label, [...$event->code, $this->labels['external']], $ref, ref: $event->ref);
    }

    /** @param list<array{label: string, id: string, on: bool}> $conditions */
    private function eventNode(string $commandId, string $slice, string $ref, array $conditions = []): Node
    {
        $id = $commandId . '>' . str_replace('\\', '/', $ref);

        if (!class_exists($ref)) {
            return new Node($id, NodeKind::DomainEvent, $slice, $ref, [$this->labels['no_class']], conditions: $conditions);
        }

        $event = self::attribute($ref, Event::class) ?? new Event();
        $kind = NodeKind::DomainEvent;

        if (!$event->domain) {
            $kind = NodeKind::TechnicalEvent;
        }

        $code = [];

        if ($event->name !== null) {
            $code = [self::shortName($ref)];
        }

        return new Node($id, $kind, $slice, $event->name ?? self::shortName($ref), $code, $ref, conditions: $conditions, ref: $event->id);
    }

    /** @return list<string> zdarzenia wskazane w atrybucie, potem odkryte w kodzie */
    private function eventsOf(Command $command, string $class, ?string $method): array
    {
        $events = $command->emits;

        foreach ($this->code->creates($class, $method) as $created) {
            if (isset($this->events[$created])) {
                $events[] = $created;
            }
        }

        if ($this->code->publishes($class, $method)) {
            array_push($events, ...$this->recordedEvents($class, $method));
        }

        return array_values(array_unique($events));
    }

    /** @return list<string> zdarzenia, które nagrywają metody innych klas (encji) wołane przez komendę */
    private function recordedEvents(string $class, ?string $method): array
    {
        $events = [];
        foreach ($this->code->callees($class, $method) as [$owner, $recorder]) {
            if ($owner !== $class) {
                array_push($events, ...array_filter($this->code->creates($owner, $recorder), fn (string $created): bool => isset($this->events[$created])));
            }
        }

        return $events;
    }

    /** @return list<string> polityki wskazane w atrybucie, potem wstrzyknięte klasy i wołane metody z atrybutem Policy */
    private function policiesOf(Command $command, string $class, ?string $method): array
    {
        $policies = [...$command->policies, ...array_keys($command->paths), ...$this->detectedPolicies($class, $method)];

        $key = implode('::', array_filter([$class, $method]));
        foreach ([...$this->code->limiters($class, $method), ...$this->limitersByUseCase[$key] ?? []] as $limiter) {
            $policies[] = 'limiter:' . $limiter;
        }

        return array_values(array_unique($policies));
    }

    /** @return list<string> wstrzyknięte klasy i wołane metody z atrybutem Policy albo Toggle */
    private function detectedPolicies(string $class, ?string $method): array
    {
        $dependencies = $this->code->dependencies($class, $method);

        return array_values(array_filter(array_keys($this->policyAttributes), function (string $ref) use ($dependencies, $class, $method): bool {
            $parts = explode('::', $ref);

            return in_array($ref, $dependencies, true) || (isset($parts[1]) && $this->code->calls($class, $method, $parts[0], $parts[1]));
        }));
    }

    /** @return array<string, list<array{label: string, id: string, on: bool}>> zdarzenie albo odmowa => stany przełączników, w których zachodzi */
    private function conditionsOf(Command $command, string $commandId): array
    {
        $conditions = [];
        foreach ($command->paths as $ref => $path) {
            $toggle = $this->policyAttributes[$ref] ?? null;

            if (!$toggle instanceof Toggle) {
                $this->warnings[] = sprintf('%s: "%s" from "paths" has no Toggle attribute.', $commandId, $ref);
                continue;
            }

            foreach (['on' => true, 'off' => false] as $state => $on) {
                foreach ($path[$state] ?? [] as $outcome) {
                    $conditions[$outcome][] = ['label' => $toggle->name . ': ' . $this->labels['toggle_' . $state], 'id' => $ref, 'on' => $on];
                }
            }
        }

        return $conditions;
    }

    /** @return list<string> zdarzenia, które uruchamiają automat */
    private function triggers(Automation $automation, string $class): array
    {
        if ($automation->on !== []) {
            return $automation->on;
        }

        return $this->code->handles($class);
    }

    /** @return array{label: string, id: ?string, toggle?: true} odwołanie; opis trafia raz do `$this->policies` */
    private function describePolicy(string $ref): array
    {
        $attribute = $this->policyAttributes[$ref] ?? null;

        if ($attribute instanceof Toggle) {
            $description = [
                $this->labels['toggle_on'] . ': ' . $attribute->on,
                $this->labels['toggle_off'] . ': ' . $attribute->off,
            ];

            if ($attribute->scope !== null) {
                array_unshift($description, $attribute->scope);
            }

            $this->policies[$ref] ??= new Policy($ref, $attribute->name, implode("\n", $description), self::shortName($ref), true, $attribute->id);

            return ['label' => $attribute->name, 'id' => $ref, 'toggle' => true];
        }

        if (str_starts_with($ref, 'limiter:')) {
            return $this->describeLimiter($ref, $attribute);
        }

        if (isset($this->sharedPolicies[$ref])) {
            $this->policies[$ref] ??= new Policy($ref, $this->sharedPolicies[$ref]['name'], $this->sharedPolicies[$ref]['description'], '');

            return ['label' => $this->sharedPolicies[$ref]['name'], 'id' => $ref];
        }

        if ($attribute === null) {
            // Zwykły tekst. Odwołanie do klasy bez atrybutu to pomyłka albo brakujący opis.
            $class = explode('::', $ref)[0];

            if (!class_exists($class) && !interface_exists($class)) {
                return ['label' => $ref, 'id' => null];
            }

            $this->warnings[] = sprintf('Policy %s has no Policy attribute.', $ref);

            return ['label' => self::shortName($ref), 'id' => null];
        }

        $label = $attribute->name ?? self::shortName($ref);
        $this->policies[$ref] ??= new Policy($ref, $label, $attribute->description ?? self::docblock($ref), self::shortName($ref), ref: $attribute->id);

        return ['label' => $label, 'id' => $ref];
    }

    /**
     * Limit z `framework.rate_limiter`. Liczby bierze z konfiguracji: `{limit}` i `{minutes}` w opisie.
     *
     * @return array{label: string, id: ?string}
     */
    private function describeLimiter(string $ref, ?PolicyAttribute $attribute): array
    {
        $name = substr($ref, strlen('limiter:'));
        $config = $this->limiters[$name] ?? null;

        if ($config === null) {
            $this->warnings[] = sprintf('Rate limiter "%s" does not exist.', $name);
            $config = ['limit' => 0, 'interval' => '0 minutes'];
        }

        $values = ['{limit}' => $config['limit'], '{minutes}' => (int) round((strtotime('@0 +' . $config['interval']) ?: 0) / 60)];
        $label = $attribute->name ?? $name;
        $this->policies[$ref] ??= new Policy($ref, $label, strtr($attribute->description ?? $this->labels['limiter'], $values), 'rate_limiter: ' . $name);

        return ['label' => $label, 'id' => $ref];
    }

    /** Komunikat z kodu w języku aplikacji, bez miejsc na wartości. */
    private function translate(string $message): string
    {
        $text = $this->messages[$message] ?? $this->translator?->trans($message) ?? $message;

        return (string) preg_replace('/%[sd]/', '…', $text);
    }

    /**
     * @param list<string> $messages
     *
     * @return list<string>
     */
    private function queuesOf(array $messages): array
    {
        $queues = array_merge([], ...array_map(fn (string $message): array => $this->queues[$message] ?? [], $messages));

        return array_map(fn (string $queue): string => $this->labels['queue'] . ': ' . $queue, array_values(array_unique($queues)));
    }

    /** Pierwszy akapit docblocka, bez znaczników i odwołań do zadań i ADR w nawiasach. */
    private static function docblock(string $ref): string
    {
        $parts = explode('::', $ref);
        $target = new ReflectionClass($parts[0]);

        if (isset($parts[1])) {
            $target = $target->getMethod($parts[1]);
        }

        $text = preg_replace(['~^\s*/\*\*~', '~\*/\s*$~', '~^[ \t]*\*[ \t]?~m'], '', (string) $target->getDocComment());
        $text = preg_split('~\n\s*(\n|@)~', trim((string) $text))[0] ?? '';
        $text = preg_replace(['~\s*\((?=[^)]*\b[A-Z]{2,}-\d)[^)]*\)~', '~\{@see ([^}]+)\}~', '~`~', '~\s+~'], ['', '$1', '', ' '], $text);

        return trim((string) $text);
    }

    /** Rola z `#[IsGranted]` metody albo klasy jest kluczem aktora. */
    private static function grantedRole(string $class, ?string $method): string
    {
        if (!class_exists($class)) {
            return 'user';
        }

        $reflection = new ReflectionClass($class);
        $attributes = $reflection->getAttributes('Symfony\Component\Security\Http\Attribute\IsGranted');

        if ($method !== null) {
            $attributes = [...$reflection->getMethod($method)->getAttributes('Symfony\Component\Security\Http\Attribute\IsGranted'), ...$attributes];
        }

        $arguments = ($attributes[0] ?? null)?->getArguments() ?? [];
        $role = $arguments[0] ?? $arguments['attribute'] ?? 'user';

        if (!is_string($role)) {
            return 'user';
        }

        return $role;
    }

    /** @return list<string> */
    private function screenCode(Screen $screen, string $class, ?string $method): array
    {
        $routes = $this->router->getRouteCollection();

        if ($screen->route !== null) {
            $route = $routes->get($screen->route);

            if ($route === null) {
                $this->warnings[] = sprintf('Route "%s" does not exist (%s).', $screen->route, $class);

                return [];
            }

            return [self::describeRoute($route)];
        }

        if ($method === null && class_exists($class) && ($command = self::attribute($class, AsCommand::class)) !== null) {
            return ['bin/console ' . $command->name];
        }

        // Metoda, która sama wywołuje use case: adres jest już przy komendzie albo widoku.
        if ($method === null || $this->invokables($class, $method) !== []) {
            return [];
        }

        $code = [];
        foreach ($routes as $route) {
            if ($route->getDefault('_controller') === $class . '::' . $method) {
                $code[] = self::describeRoute($route);
            }
        }

        return array_values(array_unique($code));
    }

    /** @return array<string, list<string>> klasa use case'u => endpointy, które mają ją w parametrze akcji */
    private function endpointsByUseCase(): array
    {
        $endpoints = [];
        foreach ($this->router->getRouteCollection() as $route) {
            $controller = $route->getDefault('_controller');

            if (!is_string($controller)) {
                continue;
            }

            $parts = explode('::', $controller);
            $method = $parts[1] ?? '__invoke';
            foreach ($this->invokables($parts[0], $method) as $class) {
                $endpoints[$class][] = self::describeRoute($route);
                $this->limitersByUseCase[$class] = [...$this->limitersByUseCase[$class] ?? [], ...$this->code->limiters($parts[0], $method)];
            }
        }

        return $endpoints;
    }

    /** @return list<string> use case'y, które metoda dostaje w parametrze albo ma w polu kontrolera */
    private function invokables(string $class, string $method): array
    {
        $types = [...self::parameterClasses($class, $method), ...$this->code->dependencies($class, $method)];

        return array_values(array_unique(array_filter($types, fn (string $type): bool => $this->code->hasMethod($type, '__invoke'))));
    }

    /** @return list<string> */
    private static function parameterClasses(string $class, string $method): array
    {
        if (!method_exists($class, $method)) {
            return [];
        }

        $classes = [];
        foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $classes[] = $type->getName();
            }
        }

        return $classes;
    }

    private static function describeRoute(Route $route): string
    {
        return trim(implode('|', $route->getMethods()) . ' ' . $route->getPath());
    }

    /**
     * @template T of object
     *
     * @param class-string    $class
     * @param class-string<T> $attribute
     *
     * @return T|null
     */
    private static function attribute(string $class, string $attribute): ?object
    {
        return ((new ReflectionClass($class))->getAttributes($attribute)[0] ?? null)?->newInstance();
    }

    private static function shortName(string $class): string
    {
        return basename(str_replace('\\', '/', $class));
    }
}

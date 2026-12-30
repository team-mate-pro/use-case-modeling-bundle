<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Renderer;

use TeamMatePro\UseCaseModelingBundle\Model\Diagram;
use TeamMatePro\UseCaseModelingBundle\Model\Edge;
use TeamMatePro\UseCaseModelingBundle\Model\Model;
use TeamMatePro\UseCaseModelingBundle\Model\Node;
use TeamMatePro\UseCaseModelingBundle\Model\NodeKind;
use TeamMatePro\UseCaseModelingBundle\Model\Policy;

/**
 * Układ Event Modeling: slajsy w kolumnach, aktorzy, system, komendy z widokami i zdarzenia w pasach.
 * Renderer konkretnego formatu (Excalidraw, drawio) dostarcza tylko prymitywy rysunku.
 */
abstract class AbstractGridRenderer implements ModelRendererInterface
{
    protected const string COG_FILE = __DIR__ . '/../../resources/cog.svg';
    protected const string INK = '#1e1e1e';
    protected const string MUTED = '#495057';
    private const int BOX_WIDTH = 330;
    private const int BOX_HEIGHT = 115;
    private const int POLICY_WIDTH = 230;
    private const array POLICY_COLORS = ['#eebefa', '#862e9c'];
    private const array TOGGLE_COLORS = ['#ffd8a8', '#e8590c'];
    /** Warunek pod zdarzeniem kończy się przed znakiem odmowy w rogu ramki. */
    private const int CONDITION_WIDTH = 285;
    /** Odstęp po każdej stronie elementu; tędy biegną pionowe odcinki strzałek. */
    private const int GUTTER = 75;
    /** Karta z opisem polityki w legendzie: szerokość i liczba znaków w wierszu. */
    private const int CARD_WIDTH = 490;
    private const int CARD_LINE = 56;
    private const int LANE_LABEL_WIDTH = 190;
    private const int HEADER_HEIGHT = 70;
    /** Poziome odcinki strzałek biegną w tym marginesie nad i pod komendami. */
    private const int CHANNEL = 135;

    /** @param array{system: string, commands: string, events: string, policies: string} $labels */
    public function __construct(private readonly array $labels)
    {
    }

    abstract protected function begin(): void;

    abstract protected function finish(): string;

    /**
     * @param list<string>          $label
     * @param list<string>          $code
     * @param bool                  $plain cienka, równa ramka bez efektu odręcznego
     * @param array<string, string> $data  dane o elemencie zapisywane w pliku, jeśli format na to pozwala
     */
    abstract protected function box(string $id, float $x, float $y, float $width, float $height, string $fill, string $stroke, array $label, array $code = [], bool $dashed = false, int $fontSize = 20, bool $plain = false, array $data = []): void;

    /** @param non-empty-list<array{float, float}> $points */
    abstract protected function arrow(string $id, string $from, string $to, array $points): void;

    abstract protected function separator(string $id, float $x1, float $y1, float $x2, float $y2): void;

    abstract protected function text(string $id, float $centerX, float $y, string $text): void;

    abstract protected function actor(string $id, float $centerX, float $y): void;

    /** Zębatka z `resources/cog.svg`: pas automatów. */
    abstract protected function cog(string $id, float $centerX, float $y): void;

    /** Czerwone koło z X w prawym dolnym rogu elementu: odmowa. */
    abstract protected function rejectionBadge(string $boxId, float $x, float $y): void;

    final public function render(Model $model): string
    {
        $this->begin();
        $this->drawPolicies($model->policies);
        $top = 0.0;
        foreach ($model->diagrams as $diagram) {
            $top = $this->drawDiagram($diagram, $top) + 200;
        }

        return $this->finish();
    }

    /**
     * Legenda z lewej strony diagramów: pełne opisy, do których komendy odwołują się nazwą.
     *
     * @param list<Policy> $policies
     */
    private function drawPolicies(array $policies): void
    {
        if ($policies === []) {
            return;
        }

        $left = -1710.0;
        $this->box('policies#title', $left, 0, 1510, self::HEADER_HEIGHT, '#e9ecef', self::INK, [$this->labels['policies']], fontSize: 24, plain: true);
        $bottoms = array_fill(0, 3, self::HEADER_HEIGHT + 30.0);

        foreach ($policies as $policy) {
            $column = (int) array_search(min($bottoms), $bottoms, true);
            $label = self::wrap($policy->label, 36);
            $description = array_merge([], ...array_map(static fn (string $line): array => self::wrap($line, self::CARD_LINE), explode("\n", $policy->description)));
            [$fill, $stroke] = self::policyColors($policy->toggle);
            $code = [...$description, '', ...mb_str_split(trim($policy->ref . ' ' . $policy->code), self::CARD_LINE)];
            $height = 40.0 + 25 * count($label) + 16.25 * count($code);
            $this->box('policy:' . $policy->id, $left + $column * (self::CARD_WIDTH + 20), $bottoms[$column], self::CARD_WIDTH, $height, $fill, $stroke, $label, $code, data: ['kind' => 'policy', 'class' => $policy->id]);
            $bottoms[$column] += $height + 20;
        }
    }

    private function drawDiagram(Diagram $diagram, float $top): float
    {
        $nodes = array_column($diagram->nodes, null, 'id');
        [$columns, $sliceColumns] = $this->assignColumns($diagram, $nodes);

        // Kolumny: szerokość rośnie, gdy przy komendzie stoją polityki.
        $extra = [];
        foreach ($nodes as $id => $node) {
            $width = 0;

            if ($node->policies !== []) {
                $width = self::POLICY_WIDTH + 10;
            }

            $extra[$columns[$id]] = max($extra[$columns[$id]] ?? 0, $width);
        }

        $columnX = [];
        $sliceX = [];
        $x = (float) self::LANE_LABEL_WIDTH;
        foreach ($sliceColumns as $slice => $list) {
            $start = $x;
            foreach ($list as $column) {
                $columnX[$column] = $x + self::GUTTER;
                $x += self::BOX_WIDTH + 2 * self::GUTTER + ($extra[$column] ?? 0);
            }
            $sliceX[$slice] = [$start, $x];
        }
        $right = $x;

        // Pasy: wysokość z najwyższego stosu elementów w kolumnie.
        $lanes = [];
        foreach (array_keys($diagram->actors) as $actor) {
            $lanes['actor:' . $actor] = ['label' => $diagram->actors[$actor], 'margin' => 35];
        }
        if (array_any($nodes, static fn (Node $node): bool => $node->kind === NodeKind::Automation)) {
            $lanes['system'] = ['label' => $this->labels['system'], 'margin' => 35];
        }
        $lanes['main'] = ['label' => $this->labels['commands'], 'margin' => self::CHANNEL];
        $lanes['events'] = ['label' => $this->labels['events'], 'margin' => 35];

        $stacks = [];
        foreach ($nodes as $id => $node) {
            $stacks[self::laneOf($node)][$columns[$id]][] = $id;
        }

        $boxes = [];
        $laneY = [];
        $y = $top + self::HEADER_HEIGHT + 65;
        foreach ($lanes as $lane => ['margin' => $margin]) {
            $laneY[$lane] = $y;
            $height = 100.0;
            foreach ($stacks[$lane] ?? [] as $column => $ids) {
                $offset = 0.0;
                foreach ($ids as $id) {
                    $boxHeight = $this->nodeHeight($nodes[$id]);
                    $boxes[$id] = ['x' => $columnX[$column], 'y' => $y + $margin + $offset, 'w' => (float) self::BOX_WIDTH, 'h' => $boxHeight];
                    $offset += max($boxHeight + self::conditionsHeight($nodes[$id]), $this->policiesHeight($nodes[$id])) + 40;
                }
                $height = max($height, $offset - 40);
            }
            $y += $height + 2 * $margin;
        }
        $bottom = $y;

        // Siatka i podpisy. Pasek tytułowy ma co najmniej 1510 px, po nim skrypty zewnętrzne rozpoznają diagram.
        $this->box($diagram->id . '#title', 0, $top, max($right, 1510), self::HEADER_HEIGHT, '#e9ecef', self::INK, [$diagram->title], fontSize: 24, plain: true);
        foreach ($sliceX as $slice => [$from, $to]) {
            $this->separator($diagram->id . '#slice:' . $slice, $from, $top + self::HEADER_HEIGHT + 10, $from, $bottom);
            $this->text($diagram->id . '#slice-title:' . $slice, ($from + $to) / 2, $top + self::HEADER_HEIGHT + 22, $diagram->slices[$slice]);
        }
        $this->separator($diagram->id . '#end', $right, $top + self::HEADER_HEIGHT + 10, $right, $bottom);
        foreach ($lanes as $lane => ['label' => $label]) {
            $this->separator($diagram->id . '#lane:' . $lane, 0, $laneY[$lane], $right, $laneY[$lane]);
            $labelY = $laneY[$lane] + 40;

            if (str_starts_with($lane, 'actor:')) {
                $this->actor($diagram->id . '#actor:' . $lane, self::LANE_LABEL_WIDTH / 2, $laneY[$lane] + 25);
                $labelY = $laneY[$lane] + 105;
            }

            if ($lane === 'system') {
                $this->cog($diagram->id . '#cog', self::LANE_LABEL_WIDTH / 2, $laneY[$lane] + 15);
                $labelY = $laneY[$lane] + 105;
            }

            $this->text($diagram->id . '#lane-title:' . $lane, self::LANE_LABEL_WIDTH / 2, $labelY, implode("\n", self::wrap($label, 16)));
        }

        foreach ($nodes as $id => $node) {
            $this->drawNode($node, $boxes[$id]);
        }
        $this->drawEdges($diagram, $nodes, $columns, $boxes, $laneY);

        return $bottom;
    }

    /**
     * Komenda, widok i automat dostają własną kolumnę, zdarzenia stoją pod swoją komendą, ekran nad elementem,
     * którego używa, o ile nie stoi tam już inny ekran.
     *
     * @param array<string, Node> $nodes
     *
     * @return array{array<string, int>, array<string, list<int>>} kolumna elementu, kolumny slajsa
     */
    private function assignColumns(Diagram $diagram, array $nodes): array
    {
        $columns = [];
        $sliceColumns = [];
        $next = 0;

        foreach (array_keys($diagram->slices) as $slice) {
            $inSlice = array_filter($nodes, static fn (Node $node): bool => $node->slice === $slice);
            $free = [];
            $list = [];
            foreach ($inSlice as $id => $node) {
                if ($node->kind === NodeKind::Screen || $node->kind->isEvent()) {
                    continue;
                }

                $columns[$id] = $next;
                $list[] = $next;

                if ($node->kind !== NodeKind::Automation) {
                    $free[$next] = true;
                }

                $next++;
            }

            foreach ($diagram->edges as $edge) {
                if (isset($inSlice[$edge->to]) && $inSlice[$edge->to]->kind->isEvent()) {
                    $columns[$edge->to] = $columns[$edge->from];
                }
            }

            // Zdarzenie z innego diagramu nie ma tu komendy: stoi pod widokiem, który zasila.
            foreach ($diagram->edges as $edge) {
                if (isset($inSlice[$edge->from]) && $inSlice[$edge->from]->kind->isEvent()) {
                    $columns[$edge->from] ??= $columns[$edge->to];
                }
            }

            foreach ($inSlice as $id => $node) {
                if ($node->kind !== NodeKind::Screen) {
                    continue;
                }

                $wanted = array_key_first($free);
                foreach ($diagram->edges as $edge) {
                    $other = match ($id) {
                        $edge->from => $edge->to,
                        $edge->to => $edge->from,
                        default => null,
                    };

                    if ($other !== null && isset($columns[$other], $free[$columns[$other]])) {
                        $wanted = $columns[$other];
                        break;
                    }
                }

                if ($wanted === null) {
                    $wanted = $next++;
                    $list[] = $wanted;
                }

                $columns[$id] = $wanted;
                unset($free[$wanted]);
            }

            if ($list === []) {
                $list = [$next++];
            }

            $sliceColumns[$slice] = $list;
        }

        return [$columns, $sliceColumns];
    }

    /** @param array{x: float, y: float, w: float, h: float} $box */
    private function drawNode(Node $node, array $box): void
    {
        [$fill, $stroke] = match ($node->kind) {
            NodeKind::Screen, NodeKind::Automation => ['#e9ecef', self::INK],
            NodeKind::Command => ['#a5d8ff', self::INK],
            NodeKind::View => ['#b2f2bb', '#2f9e44'],
            NodeKind::DomainEvent, NodeKind::Rejection => ['#ffec99', self::INK],
            NodeKind::TechnicalEvent => ['#fff9db', '#868e96'],
        };

        $this->box(
            $node->id,
            $box['x'],
            $box['y'],
            $box['w'],
            $box['h'],
            $fill,
            $stroke,
            self::wrap($node->label, 28),
            self::nodeCode($node),
            $node->kind === NodeKind::TechnicalEvent,
            data: array_filter(['kind' => $node->kind->value, 'class' => $node->class]),
        );

        if ($node->kind === NodeKind::Rejection) {
            $this->rejectionBadge($node->id, $box['x'] + $box['w'] - 37, $box['y'] + $box['h'] - 31);
        }

        $y = $box['y'];
        foreach ($node->policies as $index => $policy) {
            $height = self::policyHeight($policy);
            [$fill, $stroke] = self::policyColors($policy['toggle'] ?? false);
            $this->box($node->id . '#policy' . $index, $box['x'] + $box['w'] + 8, $y, self::POLICY_WIDTH, $height, $fill, $stroke, self::wrap($policy['label'], 24), fontSize: 16, data: array_filter(['kind' => 'policy', 'class' => $policy['id']]));
            $y += $height + 8;
        }

        [$fill, $stroke] = self::TOGGLE_COLORS;
        $y = $box['y'] + $box['h'] + 4;
        foreach ($node->conditions as $index => $condition) {
            $height = self::conditionHeight($condition);
            $this->box($node->id . '#condition' . $index, $box['x'], $y, self::CONDITION_WIDTH, $height, $fill, $stroke, self::wrap($condition['label'], 28), fontSize: 16, data: ['kind' => 'condition', 'class' => $condition['id']]);
            $y += $height + 4;
        }
    }

    /**
     * @param array<string, Node>                                           $nodes
     * @param array<string, int>                                            $columns
     * @param array<string, array{x: float, y: float, w: float, h: float}> $boxes
     * @param array<string, float>                                          $laneY
     */
    private function drawEdges(Diagram $diagram, array $nodes, array $columns, array $boxes, array $laneY): void
    {
        $ports = [];
        // Kolejne strzałki na tym samym boku rozchodzą się od środka: 0, 40, -40, 80…
        $port = static function (string $id, string $side) use (&$ports, $boxes): float {
            $n = $ports[$id . $side] = ($ports[$id . $side] ?? -1) + 1;
            $offset = 40.0 * intdiv($n + 1, 2);

            if ($n % 2 === 0) {
                $offset = -$offset;
            }

            return $boxes[$id]['x'] + $boxes[$id]['w'] / 2 + $offset;
        };
        $emitted = array_count_values(array_map(static fn (Edge $edge): string => $edge->from, array_filter($diagram->edges, static fn (Edge $edge): bool => $nodes[$edge->to]->kind->isEvent())));
        $emittedIndex = [];
        $eventTracks = [];
        $eventTracksInColumn = [];
        $upperTracks = 0;

        foreach ($diagram->edges as $index => $edge) {
            $from = $boxes[$edge->from];
            $to = $boxes[$edge->to];
            $source = $nodes[$edge->from];
            $target = $nodes[$edge->to];

            if ($target->kind->isEvent()) {
                // Komenda -> zdarzenie: pierwsze prosto w dół, kolejne lewą stroną, najniższe najdalej od ramki.
                $n = $emittedIndex[$edge->from] = ($emittedIndex[$edge->from] ?? -1) + 1;
                $centerX = $port($edge->to, 'top');
                $points = [[$centerX, $from['y'] + $from['h'] + 4], [$centerX, $to['y'] - 4]];

                if ($n > 0) {
                    $trackX = $from['x'] - (self::GUTTER - 5) * $n / $emitted[$edge->from];
                    $startY = $from['y'] + $from['h'] / 2 - 14 * $n;
                    $endY = $to['y'] + $to['h'] / 2;
                    $points = [[$from['x'] - 4, $startY], [$trackX, $startY], [$trackX, $endY], [$to['x'] - 4, $endY]];
                }
            } elseif ($source->kind->isEvent()) {
                // Zdarzenie -> widok: prawą stroną w górę do kanału pod komendami. Jedno zdarzenie ma jeden tor.
                $column = $columns[$edge->from];

                if (!isset($eventTracks[$edge->from])) {
                    $inColumn = $eventTracksInColumn[$column] = ($eventTracksInColumn[$column] ?? -1) + 1;
                    $eventTracks[$edge->from] = [
                        $from['x'] + $from['w'] + 14 + 16 * ($inColumn % 4),
                        $laneY['events'] - 15 - 20 * (count($eventTracks) % 6),
                    ];
                }

                [$trackX, $trackY] = $eventTracks[$edge->from];
                $startY = $from['y'] + $from['h'] / 2;
                $endX = $port($edge->to, 'bottom');
                $points = [[$from['x'] + $from['w'] + 4, $startY], [$trackX, $startY], [$trackX, $trackY], [$endX, $trackY], [$endX, $to['y'] + $to['h'] + 4]];
            } elseif ($target->kind === NodeKind::Automation) {
                $startX = $port($edge->from, 'top');
                $endY = $to['y'] + $to['h'] / 2;
                $points = [[$startX, $from['y'] - 4], [$startX, $endY], [$to['x'] - 4, $endY]];
            } elseif ($source->kind === NodeKind::Automation && $columns[$edge->to] === $columns[$edge->from] + 1) {
                $endX = $port($edge->to, 'top');
                $startY = $from['y'] + $from['h'] / 2;
                $points = [[$from['x'] + $from['w'] + 4, $startY], [$endX, $startY], [$endX, $to['y'] - 4]];
            } else {
                // Ekran albo dalszy automat -> komenda (w dół), widok -> ekran (w górę), kanałem nad komendami.
                $down = $target->kind === NodeKind::Command;
                $upperId = $edge->to;
                $lowerId = $edge->from;

                if ($down) {
                    [$upperId, $lowerId] = [$lowerId, $upperId];
                }

                $upper = $boxes[$upperId];
                $upperX = $port($upperId, 'bottom');
                $lowerX = $port($lowerId, 'top');
                $trackY = $laneY['main'] + 20 + 20 * ($upperTracks % 5);
                $points = [[$upperX, $upper['y'] + $upper['h'] + 4], [$upperX, $trackY], [$lowerX, $trackY], [$lowerX, $boxes[$lowerId]['y'] - 4]];

                if ($upperX === $lowerX) {
                    $points = [$points[0], $points[3]];
                } else {
                    $upperTracks++;
                }

                if (!$down) {
                    $points = array_reverse($points);
                }
            }

            $this->arrow(sprintf('%s#edge%d', $diagram->id, $index), $edge->from, $edge->to, $points);
        }
    }

    private static function laneOf(Node $node): string
    {
        return match (true) {
            $node->kind === NodeKind::Screen => 'actor:' . $node->actor,
            $node->kind === NodeKind::Automation => 'system',
            $node->kind->isEvent() => 'events',
            default => 'main',
        };
    }

    private function nodeHeight(Node $node): float
    {
        return max(self::BOX_HEIGHT, 40 + 25 * count(self::wrap($node->label, 28)) + 17 * count(self::nodeCode($node)));
    }

    private function policiesHeight(Node $node): float
    {
        return array_sum(array_map(static fn (array $policy): float => self::policyHeight($policy) + 8, $node->policies));
    }

    /** @return array{string, string} wypełnienie i obrys */
    private static function policyColors(bool $toggle): array
    {
        if ($toggle) {
            return self::TOGGLE_COLORS;
        }

        return self::POLICY_COLORS;
    }

    private static function conditionsHeight(Node $node): float
    {
        return array_sum(array_map(static fn (array $condition): float => self::conditionHeight($condition) + 4, $node->conditions));
    }

    /** @param array{label: string, id: string, on: bool} $condition */
    private static function conditionHeight(array $condition): float
    {
        return 12 + 20 * count(self::wrap($condition['label'], 28));
    }

    /** @param array{label: string, id: ?string, toggle?: true} $policy */
    private static function policyHeight(array $policy): float
    {
        return 24 + 20 * count(self::wrap($policy['label'], 24));
    }

    /** @return list<string> stały kod elementu, pod nim wiersze techniczne */
    private static function nodeCode(Node $node): array
    {
        $code = array_values(array_filter([$node->ref, ...$node->code], static fn (?string $line): bool => $line !== null));

        return array_merge([], ...array_map(static fn (string $line): array => mb_str_split($line, 40), array_merge([], ...array_map(static fn (string $line): array => self::wrap($line, 40), $code))));
    }

    /** @return list<string> */
    private static function wrap(string $text, int $length): array
    {
        $lines = [''];
        foreach (explode(' ', $text) as $word) {
            $last = array_key_last($lines);
            $candidate = trim($lines[$last] . ' ' . $word);

            if (mb_strlen($candidate) <= $length || $lines[$last] === '') {
                $lines[$last] = $candidate;
            } else {
                $lines[] = $word;
            }
        }

        return $lines;
    }
}

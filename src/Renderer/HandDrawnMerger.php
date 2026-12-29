<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Renderer;

/**
 * Przenosi do nowego rysunku to, co użytkownik dorysował w poprzednim pliku Excalidraw.
 *
 * Wygenerowany element ma w `customData.generated` własne `id`. Excalidraw nadaje kopii nowe `id`, więc skopiowana
 * ramka liczy się jako dorysowana. Dorysowane elementy idą za najbliższą ramką, a strzałki za ramkami, do których są przypięte.
 *
 * ponytail: dorysowany element zachowuje rozmiar, więc obwódka wokół kilku ramek nie rośnie razem z nimi.
 *
 * @phpstan-type Element array<string, mixed>
 * @phpstan-type Box array{float, float, float, float}
 * @phpstan-type Shift array{float, float}
 */
final class HandDrawnMerger
{
    private const int JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /** @var array<string, Element> wygenerowane elementy z poprzedniego pliku */
    private array $old = [];

    /** @var array<string, Element> wygenerowane elementy z nowego rysunku */
    private array $new = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @return array{string, list<string>} plik z dorysowanymi elementami i ostrzeżenia o tych, które straciły swoją ramkę */
    public function merge(string $rendered, string $previous): array
    {
        $scene = json_decode($rendered, true, flags: JSON_THROW_ON_ERROR);
        $before = json_decode($previous, true, flags: JSON_THROW_ON_ERROR);
        $this->new = array_column($scene['elements'], null, 'id');
        $this->old = [];
        $this->warnings = [];
        $manual = [];
        $behind = [];

        foreach ($before['elements'] ?? [] as $element) {
            if ($element['isDeleted'] ?? false) {
                continue;
            }

            $id = $element['id'];

            // Drugi warunek: plik sprzed znacznika.
            if (($element['customData']['generated'] ?? null) === $id || isset($this->new[$id])) {
                $this->old[$id] = $element;
                continue;
            }

            // Kolejność trzyma tablica. Stary `index` kłóciłby się z nowymi elementami, które go nie mają.
            unset($element['index']);
            $manual[$id] = $element;
            $behind[$id] = $this->old === [];
        }

        if ($manual === []) {
            return [$rendered, []];
        }

        $manual = $this->detach($this->move($manual));

        foreach ($this->old as $id => $element) {
            foreach ($element['boundElements'] ?? [] as $bound) {
                if (isset($manual[$bound['id']], $this->new[$id])) {
                    $this->new[$id]['boundElements'][] = $bound;
                }
            }
        }

        $scene['elements'] = array_values([
            ...array_intersect_key($manual, array_filter($behind)),
            ...$this->new,
            ...array_diff_key($manual, array_filter($behind)),
        ]);
        $used = array_flip(array_filter(array_column($manual, 'fileId')));
        $scene['files'] = (object) ($scene['files'] + array_intersect_key($before['files'] ?? [], $used));

        return [json_encode($scene, self::JSON_FLAGS), array_values(array_unique($this->warnings))];
    }

    /**
     * @param array<string, Element> $manual
     *
     * @return array<string, Element>
     */
    private function move(array $manual): array
    {
        // Przypięta strzałka idzie za ramkami na jej końcach, a jej podpis za nią. Reszta grupami.
        $arrows = array_filter($manual, static fn (array $element): bool => isset($element['startBinding']) || isset($element['endBinding']));
        $shifts = [];

        foreach (self::units(array_diff_key($manual, $arrows)) as $ids) {
            $unit = array_intersect_key($manual, array_flip($ids));
            $container = array_find(array_column($unit, 'containerId'), fn (?string $id): bool => isset($this->old[$id ?? '']) || isset($arrows[$id ?? '']));

            // Podpis dorysowanej strzałki: niżej, gdy znamy jej przesunięcie.
            if (isset($arrows[$container ?? ''])) {
                continue;
            }

            $shifts += array_fill_keys($ids, $this->unitShift($unit, $container));
        }

        foreach ($arrows as $id => $arrow) {
            $points = array_map(static fn (array $point): array => [$arrow['x'] + $point[0], $arrow['y'] + $point[1]], $arrow['points']);
            $start = $this->endShift($arrow['startBinding']['elementId'] ?? null, $points[0], $shifts);
            $end = $this->endShift($arrow['endBinding']['elementId'] ?? null, $points[array_key_last($points)], $shifts);
            $start ??= $end ?? $this->unitShift([$arrow], null);
            $end ??= $start;
            $manual[$id] = self::stretch($arrow, $points, $start, $end);

            foreach ($manual as $textId => $text) {
                if (($text['containerId'] ?? null) === $id) {
                    $shifts[$textId] = [($start[0] + $end[0]) / 2, ($start[1] + $end[1]) / 2];
                }
            }
        }

        foreach ($shifts as $id => [$x, $y]) {
            $manual[$id]['x'] += $x;
            $manual[$id]['y'] += $y;
        }

        return $manual;
    }

    /**
     * @param array<Element> $unit
     *
     * @return Shift
     */
    private function unitShift(array $unit, ?string $container): array
    {
        $boxes = array_map(self::bounds(...), array_values($unit));
        $box = [min(array_column($boxes, 0)), min(array_column($boxes, 1)), max(array_column($boxes, 2)), max(array_column($boxes, 3))];
        $anchor = $container ?? $this->nearest($box);

        if ($anchor === null) {
            return [0.0, 0.0];
        }

        if (!isset($this->new[$anchor])) {
            $this->warnings[] = sprintf('Hand-drawn %s stays in place: %s is gone.', self::describe($unit), $this->labelOf($anchor));

            return [0.0, 0.0];
        }

        return $this->follow($anchor, self::center($box));
    }

    /**
     * @param array{float, float}  $point
     * @param array<string, Shift> $shifts przesunięcia dorysowanych elementów
     *
     * @return Shift|null
     */
    private function endShift(?string $target, array $point, array $shifts): ?array
    {
        if (isset($this->old[$target ?? ''], $this->new[$target ?? ''])) {
            return $this->follow((string) $target, $point);
        }

        return $shifts[$target ?? ''] ?? null;
    }

    /**
     * Przesunięcie punktu przy ramce. Punkt za jej prawą albo dolną krawędzią trzyma się tej krawędzi, bo ramka mogła urosnąć.
     *
     * @param array{float, float} $point
     *
     * @return Shift
     */
    private function follow(string $id, array $point): array
    {
        $from = self::bounds($this->old[$id]);
        $to = self::bounds($this->new[$id]);
        $shift = [];
        foreach ([0, 1] as $axis) {
            $size = max($from[$axis + 2] - $from[$axis], 1);
            $part = min(max(($point[$axis] - $from[$axis]) / $size, 0), 1);
            $shift[] = ($to[$axis] - $from[$axis]) * (1 - $part) + ($to[$axis + 2] - $from[$axis + 2]) * $part;
        }

        return $shift;
    }

    /**
     * @param Box $box
     *
     * @return string|null najbliższa ramka z poprzedniego rysunku, przy remisie ta z bliższym środkiem
     */
    private function nearest(array $box): ?string
    {
        $best = null;
        $bestDistance = [INF, INF];
        foreach ($this->old as $id => $element) {
            if ($element['type'] !== 'rectangle') {
                continue;
            }

            $other = self::bounds($element);
            $distance = [
                hypot(max($other[0] - $box[2], $box[0] - $other[2], 0), max($other[1] - $box[3], $box[1] - $other[3], 0)),
                hypot(self::center($box)[0] - self::center($other)[0], self::center($box)[1] - self::center($other)[1]),
            ];

            if ($distance < $bestDistance) {
                $best = $id;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    /**
     * Usuwa powiązania z elementami, których już nie ma.
     *
     * @param array<string, Element> $manual
     *
     * @return array<string, Element>
     */
    private function detach(array $manual): array
    {
        $exists = fn (?string $id): bool => isset($manual[$id ?? '']) || isset($this->new[$id ?? '']);

        foreach ($manual as $id => $element) {
            foreach (['startBinding', 'endBinding'] as $end) {
                if (isset($element[$end]) && !$exists($element[$end]['elementId'])) {
                    $manual[$id][$end] = null;
                    $this->warnings[] = sprintf('Hand-drawn %s lost its end: %s is gone.', self::describe([$element]), $this->labelOf($element[$end]['elementId']));
                }
            }

            foreach (['containerId', 'frameId'] as $parent) {
                if (isset($element[$parent]) && !$exists($element[$parent])) {
                    $manual[$id][$parent] = null;
                }
            }

            $manual[$id]['boundElements'] = array_values(array_filter($element['boundElements'] ?? [], static fn (array $bound): bool => isset($manual[$bound['id']])));
        }

        return $manual;
    }

    /**
     * Elementy, które przesuwają się razem: ta sama grupa, ramka z podpisem albo `frame` z zawartością.
     *
     * @param array<string, Element> $elements
     *
     * @return list<list<string>>
     */
    private static function units(array $elements): array
    {
        $units = [];
        foreach ($elements as $id => $element) {
            $keys = [$id, ...$element['groupIds'] ?? [], ...array_filter([$element['containerId'] ?? null, $element['frameId'] ?? null])];
            $merged = ['ids' => [$id], 'keys' => $keys];
            foreach ($units as $index => $unit) {
                if (array_intersect($unit['keys'], $keys) !== []) {
                    $merged = ['ids' => [...$unit['ids'], ...$merged['ids']], 'keys' => [...$unit['keys'], ...$merged['keys']]];
                    unset($units[$index]);
                }
            }
            $units[] = $merged;
        }

        return array_column($units, 'ids');
    }

    /**
     * Końce strzałki idą każdy za swoją ramką, punkty pośrednie proporcjonalnie. W łamanej strzałce punkty na jednej
     * linii dostają to samo przesunięcie, żeby odcinki zostały poziome i pionowe.
     *
     * @param Element                   $arrow
     * @param list<array{float, float}> $points
     * @param Shift                     $start
     * @param Shift                     $end
     *
     * @return Element
     */
    private static function stretch(array $arrow, array $points, array $start, array $end): array
    {
        $last = count($points) - 1;
        $moved = $points;
        foreach ([0, 1] as $axis) {
            foreach ($points as $index => $point) {
                $part = $index / max($last, 1);

                if (($arrow['elbowed'] ?? false) && $index > 0 && $index < $last) {
                    $part = match (true) {
                        abs($point[$axis] - $points[0][$axis]) < 0.5 => 0,
                        abs($point[$axis] - $points[$last][$axis]) < 0.5 => 1,
                        default => 0.5,
                    };
                }

                $moved[$index][$axis] += $start[$axis] * (1 - $part) + $end[$axis] * $part;
            }
        }

        [$arrow['x'], $arrow['y']] = $moved[0];
        $arrow['points'] = array_map(static fn (array $point): array => [$point[0] - $moved[0][0], $point[1] - $moved[0][1]], $moved);
        $arrow['width'] = max(array_column($moved, 0)) - min(array_column($moved, 0));
        $arrow['height'] = max(array_column($moved, 1)) - min(array_column($moved, 1));

        return $arrow;
    }

    /**
     * @param Element $element
     *
     * @return Box lewa, górna, prawa i dolna krawędź
     */
    private static function bounds(array $element): array
    {
        $points = $element['points'] ?? [[0, 0], [$element['width'], $element['height']]];
        $xs = array_column($points, 0);
        $ys = array_column($points, 1);

        return [$element['x'] + min($xs), $element['y'] + min($ys), $element['x'] + max($xs), $element['y'] + max($ys)];
    }

    /**
     * @param Box $box
     *
     * @return array{float, float}
     */
    private static function center(array $box): array
    {
        return [($box[0] + $box[2]) / 2, ($box[1] + $box[3]) / 2];
    }

    /** @param array<Element> $elements */
    private static function describe(array $elements): string
    {
        foreach ($elements as $element) {
            if (($element['text'] ?? '') !== '') {
                return sprintf('"%s"', mb_strimwidth(str_replace("\n", ' ', $element['text']), 0, 40, '…'));
            }
        }

        return array_first($elements)['type'] ?? 'element';
    }

    private function labelOf(string $id): string
    {
        foreach ($this->old as $element) {
            if (($element['containerId'] ?? null) === $id) {
                return self::describe([$element]);
            }
        }

        return 'its element';
    }
}

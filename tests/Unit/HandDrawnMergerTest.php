<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit;

use TeamMatePro\UseCaseModelingBundle\Renderer\HandDrawnMerger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/** Bundle jest poza `src/`, więc nie liczy się do pokrycia. */
#[CoversNothing]
final class HandDrawnMergerTest extends TestCase
{
    public function testGeneratedElementsAreReplacedAndHandDrawnOnesStay(): void
    {
        $old = [self::background(), self::box('a', 0, 0), self::box('gone', 900, 0)];
        // Kopia ramki ma znacznik oryginału, ale własne id.
        $copy = ['id' => 'copy'] + self::box('a', 0, 200);
        [$elements, $warnings] = self::merge([self::box('a', 0, 0), self::box('b', 500, 0)], [...$old, $copy]);

        self::assertSame(['background', 'a', 'b', 'copy'], array_keys($elements));
        self::assertSame([], $warnings);
    }

    public function testNoteFollowsTheNearestBoxAndItsGrowingEdge(): void
    {
        $note = self::element('note', 'text', 10, 120, ['text' => 'Uwaga', 'width' => 50, 'height' => 20]);
        [$elements] = self::merge([['height' => 160] + self::box('a', 300, 50)], [self::box('a', 0, 0), $note]);

        self::assertEquals([310, 230], [$elements['note']['x'], $elements['note']['y']]);
    }

    public function testBoundArrowKeepsBothEndsAndTheBoxKnowsIt(): void
    {
        $bound = ['boundElements' => [['id' => 'arrow', 'type' => 'arrow']]];
        $arrow = self::element('arrow', 'arrow', 100, 50, [
            'points' => [[0, 0], [400, 0]],
            'startBinding' => ['elementId' => 'a'],
            'endBinding' => ['elementId' => 'b'],
        ]);
        $label = self::element('label', 'text', 280, 40, ['text' => 'bo tak', 'containerId' => 'arrow', 'width' => 40, 'height' => 20]);
        [$elements] = self::merge(
            [self::box('a', 0, 0), self::box('b', 700, 100)],
            [$bound + self::box('a', 0, 0), $bound + self::box('b', 500, 0), $arrow, $label],
        );

        self::assertEquals([[0, 0], [600, 100]], $elements['arrow']['points']);
        self::assertEquals([380, 90], [$elements['label']['x'], $elements['label']['y']]);
        self::assertSame('arrow', $elements['b']['boundElements'][0]['id']);
    }

    public function testRemovedBoxLeavesTheNoteInPlaceWithWarning(): void
    {
        $note = self::element('note', 'text', 910, 120, ['text' => 'Do decyzji', 'width' => 50, 'height' => 20]);
        $arrow = self::element('arrow', 'arrow', 100, 50, ['points' => [[0, 0], [800, 0]], 'startBinding' => ['elementId' => 'a'], 'endBinding' => ['elementId' => 'gone']]);
        [$elements, $warnings] = self::merge([self::box('a', 0, 0)], [self::box('a', 0, 0), self::box('gone', 900, 0), $note, $arrow]);

        self::assertEquals([910, 120], [$elements['note']['x'], $elements['note']['y']]);
        self::assertNull($elements['arrow']['endBinding']);
        self::assertSame(['Hand-drawn "Do decyzji" stays in place: its element is gone.', 'Hand-drawn arrow lost its end: its element is gone.'], $warnings);
    }

    /**
     * @param list<array<string, mixed>> $new
     * @param list<array<string, mixed>> $previous
     *
     * @return array{array<string, array<string, mixed>>, list<string>}
     */
    private static function merge(array $new, array $previous): array
    {
        [$json, $warnings] = (new HandDrawnMerger())->merge(
            json_encode(['elements' => $new, 'files' => []], JSON_THROW_ON_ERROR),
            json_encode(['elements' => $previous], JSON_THROW_ON_ERROR),
        );
        /** @var array{elements: list<array<string, mixed>>} $scene */
        $scene = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        /** @var array<string, array<string, mixed>> $elements */
        $elements = array_column($scene['elements'], null, 'id');

        return [$elements, $warnings];
    }

    /** @return array<string, mixed> */
    private static function box(string $id, int $x, int $y): array
    {
        return self::element($id, 'rectangle', $x, $y, ['customData' => ['generated' => $id]]);
    }

    /** @return array<string, mixed> */
    private static function background(): array
    {
        return self::element('background', 'rectangle', -10, -10, []);
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private static function element(string $id, string $type, int $x, int $y, array $extra): array
    {
        return $extra + ['id' => $id, 'type' => $type, 'x' => $x, 'y' => $y, 'width' => 100, 'height' => 100];
    }
}

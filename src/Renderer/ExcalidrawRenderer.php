<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Renderer;

use Symfony\Component\Filesystem\Filesystem;

final class ExcalidrawRenderer extends AbstractGridRenderer
{
    private const int FONT_HAND = 5;
    private const int FONT_CODE = 3;
    /** Najniższe „sloppiness” i najcieńsza kreska: gęste linie się nie zlewają. */
    private const array PLAIN_LINE = ['roughness' => 0, 'strokeWidth' => 1];

    /** @var array<string, array<string, mixed>> */
    private array $elements = [];

    /** @var array<string, array<string, mixed>> obrazy osadzone w pliku */
    private array $files = [];

    public function getFormat(): string
    {
        return 'excalidraw';
    }

    protected function begin(): void
    {
        $this->elements = [];
        $this->files = [];
    }

    protected function finish(): string
    {
        return json_encode([
            'type' => 'excalidraw',
            'version' => 2,
            'source' => 'modeling-bundle',
            'elements' => array_values($this->elements),
            'appState' => ['viewBackgroundColor' => '#ffffff', 'gridSize' => 20],
            'files' => (object) $this->files,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    protected function box(string $id, float $x, float $y, float $width, float $height, string $fill, string $stroke, array $label, array $code = [], bool $dashed = false, int $fontSize = 20, bool $plain = false, array $data = []): void
    {
        $strokeStyle = 'solid';

        if ($dashed) {
            $strokeStyle = 'dashed';
        }

        $line = [];

        if ($plain) {
            $line = self::PLAIN_LINE;
        }

        $group = [self::id($id . '#group')];
        $textColor = self::INK;

        if ($stroke === '#2f9e44') {
            $textColor = $stroke;
        }

        $this->add($id, 'rectangle', $x, $y, $width, $height, $line + [
            'backgroundColor' => $fill,
            'strokeColor' => $stroke,
            'strokeStyle' => $strokeStyle,
            'roundness' => ['type' => 3],
            'groupIds' => $group,
            'boundElements' => [['id' => self::id($id . '#label'), 'type' => 'text']],
            'customData' => $data + ['modelId' => $id],
        ]);

        // Nazwa jest tekstem ramki (edycja dwuklikiem), wiersze techniczne osobnym tekstem w tej samej grupie.
        $codeHeight = 16.25 * count($code);
        $labelHeight = $fontSize * 1.25 * count($label);
        $labelY = $y + ($height - $labelHeight) / 2;
        $verticalAlign = 'middle';

        if ($code !== []) {
            $labelY = $y + max(5, ($height - $labelHeight - $codeHeight - 8) / 2);
            $verticalAlign = 'top';
        }

        $this->addText($id . '#label', $x + $width / 2, $labelY, implode("\n", $label), $fontSize, self::FONT_HAND, $textColor, [
            'containerId' => self::id($id),
            'verticalAlign' => $verticalAlign,
            'groupIds' => $group,
        ]);

        if ($code !== []) {
            $this->addText($id . '#code', $x + $width / 2, $labelY + $labelHeight + 8, implode("\n", $code), 13, self::FONT_CODE, self::MUTED, ['groupIds' => $group]);
        }
    }

    protected function arrow(string $id, string $from, string $to, array $points): void
    {
        [$x, $y] = $points[0];
        $relative = array_map(static fn (array $point): array => [$point[0] - $x, $point[1] - $y], $points);
        $xs = array_column($relative, 0);
        $ys = array_column($relative, 1);
        $this->add($id, 'arrow', $x, $y, max($xs) - min($xs), max($ys) - min($ys), self::PLAIN_LINE + [
            'points' => $relative,
            'startArrowhead' => null,
            'endArrowhead' => 'arrow',
            // Wiązanie: po przesunięciu ramki strzałka idzie za nią.
            'startBinding' => ['elementId' => self::id($from), 'focus' => 0, 'gap' => 4],
            'endBinding' => ['elementId' => self::id($to), 'focus' => 0, 'gap' => 4],
            'elbowed' => false,
        ]);
        foreach ([$from, $to] as $node) {
            $this->elements[$node]['boundElements'] = [...(array) $this->elements[$node]['boundElements'], ['id' => self::id($id), 'type' => 'arrow']];
        }
    }

    protected function separator(string $id, float $x1, float $y1, float $x2, float $y2): void
    {
        $this->add($id, 'line', $x1, $y1, abs($x2 - $x1), abs($y2 - $y1), [
            'points' => [[0, 0], [$x2 - $x1, $y2 - $y1]],
            'strokeStyle' => 'dashed',
            'opacity' => 25,
            'roughness' => 0,
        ]);
    }

    protected function text(string $id, float $centerX, float $y, string $text): void
    {
        $this->addText($id, $centerX, $y, $text, 20, self::FONT_HAND, self::INK);
    }

    protected function actor(string $id, float $centerX, float $y): void
    {
        $style = ['backgroundColor' => '#ced4da', 'roughness' => 0, 'groupIds' => [self::id($id . '#group')]];
        $this->add($id . '#body', 'line', $centerX - 25, $y + 66, 49, 44, $style + [
            'points' => [[0, 0], [5.5, -29], [23.6, -44], [41.8, -32], [49.3, -3], [0, 0]],
            'roundness' => ['type' => 2],
        ]);
        $this->add($id . '#head', 'ellipse', $centerX - 13, $y, 25, 22, $style);
    }

    protected function cog(string $id, float $centerX, float $y): void
    {
        $fileId = self::id('cog.svg');
        $this->files[$fileId] = [
            'id' => $fileId,
            'mimeType' => 'image/svg+xml',
            'dataURL' => 'data:image/svg+xml;base64,' . base64_encode((new Filesystem())->readFile(self::COG_FILE)),
            'created' => 1,
        ];
        $this->add($id, 'image', $centerX - 43, $y, 86, 86, ['fileId' => $fileId, 'status' => 'saved', 'scale' => [1, 1], 'strokeColor' => 'transparent']);
    }

    /** Kształt przeniesiony z ręcznego diagramu w `_modeling/`. */
    protected function rejectionBadge(string $boxId, float $x, float $y): void
    {
        $style = ['strokeColor' => '#000000', 'strokeWidth' => 1, 'groupIds' => [self::id($boxId . '#group')]];
        $this->add($boxId . '#badge', 'ellipse', $x, $y, 60, 60, $style + ['backgroundColor' => '#fa5252', 'fillStyle' => 'hachure']);
        $this->add($boxId . '#badge-x', 'line', $x + 23.44, $y + 23.26, 39, 39, $style + [
            'backgroundColor' => '#ffffff',
            'angle' => 5.494329,
            'points' => [[0, 0], [0, -13], [13, -13], [13, 0], [26, 0], [26, 13], [13, 13], [13, 26], [0, 26], [0, 13], [-13, 13], [-13, 0], [0, 0]],
        ]);
    }

    /** @param array<string, mixed> $extra */
    private function addText(string $id, float $centerX, float $y, string $text, int $fontSize, int $font, string $color, array $extra = []): void
    {
        $lines = explode("\n", $text);
        $width = max(array_map(mb_strlen(...), $lines)) * $fontSize * 0.6;
        $this->add($id, 'text', $centerX - $width / 2, $y, $width, count($lines) * $fontSize * 1.25, $extra + [
            'text' => $text,
            'originalText' => $text,
            'fontSize' => $fontSize,
            'fontFamily' => $font,
            'textAlign' => 'center',
            'verticalAlign' => 'top',
            'containerId' => null,
            'lineHeight' => 1.25,
            'autoResize' => true,
            'strokeColor' => $color,
        ]);
    }

    /** @param array<string, mixed> $extra */
    private function add(string $id, string $type, float $x, float $y, float $width, float $height, array $extra): void
    {
        // Po znaczniku `generated` kolejny render odróżnia te elementy od dorysowanych (`HandDrawnMerger`).
        $extra['customData'] = ($extra['customData'] ?? []) + ['generated' => self::id($id)];
        // Stałe id i seed: ten sam kod daje ten sam plik.
        $this->elements[$id] = $extra + [
            'id' => self::id($id),
            'type' => $type,
            'x' => $x,
            'y' => $y,
            'width' => $width,
            'height' => $height,
            'angle' => 0,
            'strokeColor' => self::INK,
            'backgroundColor' => 'transparent',
            'fillStyle' => 'solid',
            'strokeWidth' => 2,
            'strokeStyle' => 'solid',
            'roughness' => 1,
            'opacity' => 100,
            'groupIds' => [],
            'frameId' => null,
            'roundness' => null,
            'seed' => crc32($id),
            'version' => 1,
            'versionNonce' => crc32($id),
            'isDeleted' => false,
            'boundElements' => [],
            'updated' => 1,
            'link' => null,
            'locked' => false,
        ];
    }

    private static function id(string $id): string
    {
        return substr(sha1($id), 0, 20);
    }
}

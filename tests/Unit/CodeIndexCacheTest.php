<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit;

use TeamMatePro\UseCaseModelingBundle\Model\CodeIndex;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[CoversNothing]
final class CodeIndexCacheTest extends TestCase
{
    private string $directory;
    private string $cacheFile;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/code-index-' . bin2hex(random_bytes(6));
        $this->cacheFile = $this->directory . '/cache/code-index';
        $this->write('One', 'first');
        $this->write('Two', 'second');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testCachedIndexEqualsFreshOne(): void
    {
        $paths = [__DIR__ . '/Fixtures'];
        new CodeIndex($paths, $this->cacheFile);

        self::assertFileExists($this->cacheFile);
        self::assertEquals(new CodeIndex($paths), new CodeIndex($paths, $this->cacheFile));
    }

    public function testUnchangedFileIsTakenFromCache(): void
    {
        $this->index();
        // Podmieniony wpis widać w indeksie tylko wtedy, gdy plik nie był parsowany ponownie.
        $cache = (string) file_get_contents($this->cacheFile);
        file_put_contents($this->cacheFile, str_replace('s:5:"first"', 's:5:"other"', $cache));

        self::assertTrue($this->index()->hasMethod('App\One', 'other'));
    }

    public function testChangedAndRemovedFilesAreNotTakenFromCache(): void
    {
        $this->index();
        $this->write('One', 'renamed');
        unlink($this->directory . '/src/Two.php');
        $index = $this->index();

        self::assertTrue($index->hasMethod('App\One', 'renamed'));
        self::assertFalse($index->hasMethod('App\One', 'first'));
        self::assertSame(['App\One'], $index->classes());
        self::assertStringNotContainsString('App\Two', (string) file_get_contents($this->cacheFile));
    }

    public function testBrokenOrForeignCacheIsRebuilt(): void
    {
        foreach (['broken', serialize(['key' => 'old version', 'files' => []])] as $content) {
            (new Filesystem())->dumpFile($this->cacheFile, $content);

            self::assertTrue($this->index()->hasMethod('App\One', 'first'));
            self::assertStringContainsString('App\One', (string) file_get_contents($this->cacheFile));
        }
    }

    private function index(): CodeIndex
    {
        return new CodeIndex([$this->directory . '/src'], $this->cacheFile);
    }

    private function write(string $class, string $method): void
    {
        (new Filesystem())->dumpFile(
            $this->directory . '/src/' . $class . '.php',
            sprintf('<?php namespace App; class %s { public function %s(): void {} }', $class, $method),
        );
    }
}

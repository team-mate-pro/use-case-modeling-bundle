<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Tests\Unit;

use TeamMatePro\UseCaseModelingBundle\Model\CodeIndex;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[CoversNothing]
final class CodeIndexCallsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/code-calls-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testKnownReceiverMatchesOnlyItsOwnClass(): void
    {
        $index = $this->index('public function __invoke(Game $game) { $game->cancel(); }');

        self::assertSame([['Calls\Game', 'cancel']], $index->callees('Calls\UseCase', '__invoke'));
    }

    public function testUnknownReceiverDoesNotMatchANameSharedByUnrelatedClasses(): void
    {
        $index = $this->index('public function __invoke($game) { $game->cancel(); }');

        self::assertSame([], $index->callees('Calls\UseCase', '__invoke'));
        self::assertFalse($index->calls('Calls\UseCase', '__invoke', 'Calls\Training', 'cancel'));
    }

    public function testUnknownReceiverMatchesANameUsedByOneClass(): void
    {
        $index = $this->index('public function __invoke($game) { $game->postpone(); }');

        self::assertSame([['Calls\Game', 'postpone']], $index->callees('Calls\UseCase', '__invoke'));
        self::assertTrue($index->calls('Calls\UseCase', '__invoke', 'Calls\Game', 'postpone'));
    }

    public function testReasonIsFoundThroughMethodsCallingEachOther(): void
    {
        $index = $this->index(<<<'PHP'
            public function __invoke(Loop $loop) {
                try { $loop->first(); } catch (\DomainException $e) { return Result::create(ResultType::FAILURE, $e->getMessage()); }
            }
            PHP);

        self::assertSame(['Deep reason.'], $index->rejections('Calls\UseCase', '__invoke'));
    }

    private function index(string $useCase): CodeIndex
    {
        (new Filesystem())->dumpFile($this->directory . '/calls.php', <<<PHP
            <?php
            namespace Calls;
            use TeamMatePro\Contracts\Collection\Result;
            use TeamMatePro\Contracts\Collection\ResultType;
            final class UseCase { {$useCase} }
            final class Game { public function cancel() {} public function postpone() {} }
            final class Training { public function cancel() {} }
            final class Loop {
                public function first() { (new Second())->back(); }
                public function again() { (new Second())->back(); throw new \DomainException('Deep reason.'); }
            }
            final class Second { public function back() { (new Loop())->again(); } }
            PHP);

        return new CodeIndex([$this->directory]);
    }
}

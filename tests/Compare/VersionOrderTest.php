<?php

namespace Hgabka\NodeBundle\Tests\Compare;

use DateTimeImmutable;
use Hgabka\NodeBundle\Compare\VersionOrder;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class VersionOrderTest extends TestCase
{
    public function testTheCurrentVersionIsTheOneChangedLast(): void
    {
        $old = $this->version('2026-01-01');
        $new = $this->version('2026-02-01');

        $this->assertSame($new, VersionOrder::current($this->translation($old, $new)));
        $this->assertSame($new, VersionOrder::current($this->translation($new, $old)));
        $this->assertSame($old, VersionOrder::current($this->translation(null, $old)));
        $this->assertSame($old, VersionOrder::current($this->translation($old, null)));
        $this->assertNull(VersionOrder::current($this->translation(null, null)));
    }

    public function testTheOlderVersionComesFirst(): void
    {
        $old = $this->version('2026-01-01');
        $new = $this->version('2026-02-01');

        $this->assertSame([$old, $new], VersionOrder::chronological($new, $old));
        $this->assertSame([$old, $new], VersionOrder::chronological($old, $new));
    }

    private function version(string $updated): NodeVersion
    {
        return new NodeVersion()->setUpdated(new DateTimeImmutable($updated));
    }

    private function translation(?NodeVersion $draft, ?NodeVersion $public): NodeTranslation
    {
        $translation = $this->createStub(NodeTranslation::class);
        $translation->method('getDraftNodeVersion')->willReturn($draft);
        $translation->method('getPublicNodeVersion')->willReturn($public);

        return $translation;
    }
}

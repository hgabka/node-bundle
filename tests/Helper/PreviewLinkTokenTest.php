<?php

namespace Hgabka\NodeBundle\Tests\Helper;

use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Helper\PreviewLink;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(PreviewLink::class)]
class PreviewLinkTokenTest extends TestCase
{
    public function testTheTokenRoundTrips(): void
    {
        $link = $this->link();
        $translation = $this->translation(12);

        $this->assertSame(['translation' => 12, 'version' => null], $link->parseToken($link->generateToken($translation, 60)));
        $this->assertSame(['translation' => 12, 'version' => 99], $link->parseToken($link->generateToken($translation, 60, 99)));
    }

    public function testExpiredForgedAndMalformedTokensAreRejected(): void
    {
        $link = $this->link();
        $token = $link->generateToken($this->translation(12), 60, 99);
        [$id, $version, $expires, $signature] = explode('-', $token);

        $this->assertNull($link->parseToken($link->generateToken($this->translation(12), -1)));
        // somebody else's page, version or expiry with the old signature
        $this->assertNull($link->parseToken('13-' . $version . '-' . $expires . '-' . $signature));
        $this->assertNull($link->parseToken($id . '-100-' . $expires . '-' . $signature));
        $this->assertNull($link->parseToken($id . '-' . $version . '-' . ($expires + 3600) . '-' . $signature));
        // signed with another secret
        $this->assertNull($this->link('other')->parseToken($token));
        foreach (['', 'junk', '1-2-3', '1-2-3-4-5', 'a-b-c-d', '-1--1-x'] as $malformed) {
            $this->assertNull($link->parseToken($malformed), $malformed);
        }
    }

    public function testNoTokenWithoutTheSecret(): void
    {
        $this->expectException(LogicException::class);

        $this->link(null)->generateToken($this->translation(1), 60);
    }

    public function testFrontendUrlFillsTheTemplate(): void
    {
        $link = $this->link();
        $translation = $this->translation(12)->setLang('hu')->setUrl('projektek/első projekt');
        $url = $link->generateFrontendUrl('https://front.example/preview/{locale}/{slug}?token={token}', $translation, 60, 5);

        $this->assertMatchesRegularExpression('#^https://front\.example/preview/hu/projektek/els%C5%91%20projekt\?token=12-5-\d+-[0-9a-f]{64}$#', $url);
    }

    public function testFrontendUrlOfTheHomepageHasAnEmptySlug(): void
    {
        $translation = $this->translation(1)->setLang('en')->setUrl('');

        $this->assertStringStartsWith('https://f.example/en/?', $this->link()->generateFrontendUrl('https://f.example/{locale}/{slug}?token={token}', $translation, 60));
    }

    private function link(?string $secret = 'secret'): PreviewLink
    {
        return new PreviewLink(new UriSigner('s'), $this->createStub(UrlGeneratorInterface::class), $this->createStub(HgabkaUtils::class), $secret);
    }

    private function translation(int $id): NodeTranslation
    {
        $translation = new NodeTranslation();
        $translation->setId($id);

        return $translation;
    }
}

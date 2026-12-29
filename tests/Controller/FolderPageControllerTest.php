<?php

namespace Hgabka\NodeBundle\Tests\Controller;

use Hgabka\NodeBundle\Controller\FolderPageController;
use Hgabka\NodeBundle\Entity\AbstractFolderPage;
use Hgabka\NodeBundle\Helper\URLHelper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @coversNothing
 */
class FolderPageControllerTest extends TestCase
{
    public function testAFolderPageRedirectsToItsRemoteUrl(): void
    {
        $urlHelper = $this->createStub(URLHelper::class);
        $urlHelper->method('replaceUrl')->willReturn('https://example.com/target');

        $response = new FolderPageController($urlHelper)->service($this->request('[url]'));

        $this->assertSame('https://example.com/target', $response->getTargetUrl());
    }

    public function testAFolderPageWithoutARemoteUrlIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        new FolderPageController($this->createStub(URLHelper::class))->service($this->request(null));
    }

    private function request(?string $remoteUrl): Request
    {
        $page = $this->createStub(AbstractFolderPage::class);
        $page->method('getRemoteUrl')->willReturn($remoteUrl);

        return new Request(attributes: ['_entity' => $page]);
    }
}

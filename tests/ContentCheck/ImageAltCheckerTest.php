<?php

namespace Hgabka\NodeBundle\Tests\ContentCheck;

use Hgabka\NodeBundle\ContentCheck\ImageAltChecker;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class ImageAltCheckerTest extends TestCase
{
    public function testTheImagesWithoutAlternativeText(): void
    {
        $html = '<img src="/uploads/a%20b.jpg?x=1"><img src=\'/c.png\' alt=""><img alt="  " src="/d.png"><img src="/ok.png" alt="A cat"><img data-alt="x" src="/e.png">';

        $this->assertSame(['a b.jpg', 'c.png', 'd.png', 'e.png'], new ImageAltChecker()->findInHtml($html));
        $this->assertSame([], new ImageAltChecker()->findInHtml('<p>no image</p>'));
    }
}

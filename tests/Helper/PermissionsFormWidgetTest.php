<?php

namespace Hgabka\NodeBundle\Tests\Helper;

use Hgabka\NodeBundle\Helper\FormWidgets\PermissionsFormWidget;
use Hgabka\UtilsBundle\Helper\FormWidgets\FormWidget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The property is typed in the parent (utils-bundle): a child that redeclares it must have the same type, or the class
 * does not even compile.
 */
#[CoversClass(PermissionsFormWidget::class)]
class PermissionsFormWidgetTest extends TestCase
{
    public function testTheIdentifierHasTheTypeOfTheParent(): void
    {
        $this->assertTrue(is_subclass_of(PermissionsFormWidget::class, FormWidget::class));
        $this->assertSame('mixed', (string) (new ReflectionProperty(PermissionsFormWidget::class, 'identifier'))->getType());
        $this->assertSame('mixed', (string) (new ReflectionProperty(FormWidget::class, 'identifier'))->getType());
    }
}

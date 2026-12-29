<?php

namespace Hgabka\NodeBundle\Tests\Compare;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Hgabka\NodeBundle\Compare\FieldChange;
use Hgabka\NodeBundle\Compare\FieldComparer;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @coversNothing
 */
class FieldComparerTest extends TestCase
{
    public function testOnlyTheChangedFieldsAreListed(): void
    {
        $changes = $this->comparer()->compare(
            $this->page(['id' => 1, 'title' => 'Old', 'liveUrl' => null, 'content' => 'same']),
            $this->page(['id' => 2, 'title' => 'New', 'liveUrl' => '', 'content' => 'same']),
        );

        $this->assertThat($changes, $this->equalTo([new FieldChange('page', 'Title', 'Old', 'New')]));
    }

    public function testHtmlIsShownAsTextUnlessOnlyTheMarkupChanged(): void
    {
        $changes = $this->comparer()->compare(
            $this->page(['title' => '<p>one</p>', 'content' => '<p>same</p>']),
            $this->page(['title' => '<p>two</p>', 'content' => '<h2>same</h2>']),
        );

        $this->assertThat($changes, $this->equalTo([
            new FieldChange('page', 'Title', 'one', 'two'),
            new FieldChange('page', 'Content', '<p>same</p>', '<h2>same</h2>'),
        ]));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function page(array $values): HasNodeInterface
    {
        $page = $this->createStubForIntersectionOfInterfaces([HasNodeInterface::class, ValuesInterface::class]);
        $page->method('values')->willReturn($values);
        $page->method('getDefaultAdminType')->willReturn(stdClass::class);

        return $page;
    }

    private function comparer(): FieldComparer
    {
        $metadata = $this->createStub(ClassMetadata::class);
        $metadata->method('getFieldNames')->willReturn(['id', 'title', 'liveUrl', 'content']);
        $metadata->method('getAssociationNames')->willReturn([]);
        $metadata->method('getFieldValue')->willReturnCallback(
            static fn (ValuesInterface $page, string $name): mixed => $page->values()[$name] ?? null,
        );

        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturn([]);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getClassMetadata')->willReturn($metadata);
        $em->method('getRepository')->willReturn($repository);

        $form = $this->createStub(FormInterface::class);
        $form->method('all')->willReturn([]);
        $forms = $this->createStub(FormFactoryInterface::class);
        $forms->method('create')->willReturn($form);

        return new FieldComparer($em, $forms, $this->createStub(TranslatorInterface::class));
    }
}

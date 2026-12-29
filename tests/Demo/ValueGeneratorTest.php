<?php

namespace Hgabka\NodeBundle\Tests\Demo;

use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\NodeBundle\Demo\Lorem;
use Hgabka\NodeBundle\Demo\ValueGenerator;
use Hgabka\NodeBundle\Tests\Demo\Fixtures\DemoAuthor;
use Hgabka\NodeBundle\Tests\Demo\Fixtures\DemoEntity;
use Hgabka\NodeBundle\Tests\Demo\Fixtures\DemoPage;
use Hgabka\NodeBundle\Tests\Demo\Fixtures\DemoStatus;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class ValueGeneratorTest extends TestCase
{
    public function testTheValuesFollowTheTypeAndTheNameOfTheField(): void
    {
        $entity = $this->filled();

        $this->assertNotEmpty($entity->heading);
        $this->assertMatchesRegularExpression('/^demo\d+@example\.com$/', $entity->contactEmail);
        $this->assertMatchesRegularExpression('#^/[a-z0-9-]+$#', mb_substr($entity->websiteUrl, 0, 12), 'an address (cut to the length of the column)');
        $this->assertLessThanOrEqual(12, mb_strlen($entity->websiteUrl));
        $this->assertMatchesRegularExpression('/^\+36 30 \d{3} \d{4}$/', $entity->phone);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $entity->themeColor);
        $this->assertStringEndsWith('.', $entity->intro, 'an intro is a sentence');
        $this->assertStringStartsWith('<p>', $entity->body, 'a body is html');
        $this->assertStringNotContainsString('<p>', $entity->notes, 'notes are plain text');
        $this->assertGreaterThanOrEqual(2005, $entity->foundedYear);
        $this->assertLessThanOrEqual(2026, $entity->foundedYear);
        $this->assertGreaterThanOrEqual(1, $entity->position);
        $this->assertLessThanOrEqual(100, $entity->position);
        $this->assertIsBool($entity->active);
        $this->assertMatchesRegularExpression('/^\d{1,6}\.\d{2}$/', $entity->price);
        $this->assertIsFloat($entity->ratio);
        $this->assertInstanceOf(DateTimeImmutable::class, $entity->publishedAt);
        $this->assertInstanceOf(DateTimeImmutable::class, $entity->startsOn);
        $this->assertInstanceOf(DateTime::class, $entity->legacyDate, 'a mutable type gets a mutable date');
        $this->assertInstanceOf(DemoStatus::class, $entity->status, 'an enum gets one of its cases');
    }

    public function testWhatIsNotSomethingToMakeUpIsLeftAlone(): void
    {
        $entity = $this->filled(media: static fn (): Media => new Media(), entity: static fn (): DemoAuthor => new DemoAuthor());

        $this->assertNull($entity->id);
        $this->assertSame([], $entity->settings, 'a json field');
        $this->assertCount(0, $entity->editors, 'a collection');
    }

    public function testRelationsGetTheMediaAndTheEntitiesTheCallersGive(): void
    {
        $media = new Media();
        $author = new DemoAuthor();
        $asked = [];

        $entity = $this->filled(static fn (): Media => $media, static function (string $class) use ($author, &$asked): DemoAuthor {
            $asked[] = $class;

            return $author;
        });

        $this->assertSame($media, $entity->image);
        $this->assertSame($author, $entity->author);
        $this->assertSame([DemoAuthor::class], $asked, 'only the relation to another entity asks for one (not the media, not the collection)');
    }

    public function testWithoutCallersTheRelationsStayEmpty(): void
    {
        $entity = $this->filled();

        $this->assertNull($entity->image);
        $this->assertNull($entity->author);
    }

    public function testFieldsCanBeSkipped(): void
    {
        $entity = $this->filled(skip: ['heading', 'image']);

        $this->assertNull($entity->heading);
        $this->assertNotNull($entity->contactEmail);
    }

    public function testItReportsWhatItFilledAndTheSeedRepeatsIt(): void
    {
        $fill = function (int $seed): array {
            $entity = new DemoEntity();
            $filled = new ValueGenerator(new Lorem($seed))->fill($entity, $this->metadata(), 'en');

            return [$filled, [$entity->heading, $entity->body, $entity->price, $entity->count]];
        };

        [$fields, $values] = $fill(9);

        $this->assertContains('heading', $fields);
        $this->assertContains('status', $fields);
        $this->assertNotContains('id', $fields);
        $this->assertNotContains('settings', $fields);
        $this->assertSame([$fields, $values], $fill(9));
        $this->assertNotSame($values, $fill(10)[1]);
    }

    public function testTheFieldsOfTheBaseClassOfAPageAreLeftToTheBuilder(): void
    {
        $metadata = new ClassMetadata(DemoPage::class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        new AttributeDriver([__DIR__ . '/Fixtures'])->loadMetadataForClass(DemoPage::class, $metadata);
        $metadata->wakeupReflection(new RuntimeReflectionService());

        $page = new DemoPage();
        $filled = new ValueGenerator(new Lorem(1))->fill($page, $metadata, 'hu');

        // the mapping does not tell that these are the base class's (declared is empty), the property does
        $this->assertSame(['summary'], $filled);
        $this->assertNull($page->getTitle());
        $this->assertNull($page->getPageTitle());
        $this->assertNotNull($page->summary);
    }

    /**
     * @return ClassMetadata<DemoEntity>
     */
    private function metadata(): ClassMetadata
    {
        $metadata = new ClassMetadata(DemoEntity::class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        new AttributeDriver([__DIR__ . '/Fixtures'])->loadMetadataForClass(DemoEntity::class, $metadata);
        $metadata->wakeupReflection(new RuntimeReflectionService()); // as the metadata factory does, after the driver

        return $metadata;
    }

    private function filled(?callable $media = null, ?callable $entity = null, int $seed = 1, array $skip = []): DemoEntity
    {
        $entityObject = new DemoEntity();
        new ValueGenerator(new Lorem($seed), $media, $entity)->fill($entityObject, $this->metadata(), 'hu', $skip);

        return $entityObject;
    }
}

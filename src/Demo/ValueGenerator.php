<?php

namespace Hgabka\NodeBundle\Demo;

use BackedEnum;
use DateMalformedStringException;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\FieldMapping;
use Hgabka\MediaBundle\Entity\Media;

use function in_array;

/**
 * Fills the fields of an entity (a page or a pagepart) with sample values, by the type and the name of the field
 * as the mapping tells them: the title of a page is a few words, an "email" is an address, a "body" is html.
 *
 * It fills what is mapped on the class itself: the fields of the base classes of the bundles (title, ...) are the
 * business of the builder, collections are left empty, and a relation to another entity gets one that is there
 * already (or none).
 */
final class ValueGenerator
{
    /** the base classes whose fields the builder sets */
    private const array BASES = [
        'Hgabka\NodeBundle\Entity\AbstractPage',
        'Hgabka\NodeBundle\Entity\AbstractFolderPage',
        'Hgabka\NodeBundle\Entity\AbstractControllerAction',
        'Hgabka\PagePartBundle\Entity\AbstractPagePart',
    ];

    /**
     * @param null|callable(): ?Media              $media  gives a media for the fields that point to one
     * @param null|callable(class-string): ?object $entity gives an existing entity for the other relations
     */
    public function __construct(
        private readonly Lorem $lorem,
        private $media = null,
        private $entity = null,
    ) {
    }

    /**
     * @param ClassMetadata<object> $metadata
     * @param list<string>          $skip     fields to leave alone
     *
     * @throws DateMalformedStringException
     *
     * @return list<string> the fields that were filled
     */
    public function fill(object $entity, ClassMetadata $metadata, string $locale, array $skip = []): array
    {
        $filled = [];

        foreach ($metadata->fieldMappings as $name => $mapping) {
            if (in_array($name, $skip, true) || $this->isLeftAlone($mapping, $metadata)) {
                continue;
            }

            $value = $this->valueFor($mapping, $locale);
            if (null !== $value) {
                $metadata->setFieldValue($entity, $name, $value);
                $filled[] = $name;
            }
        }

        foreach ($metadata->associationMappings as $name => $mapping) {
            if (in_array($name, $skip, true) || !$metadata->isSingleValuedAssociation($name) || self::isBase($metadata, $name)) {
                continue;
            }

            $target = $mapping['targetEntity'];
            $value = Media::class === $target || is_subclass_of($target, Media::class)
                ? ($this->media ? ($this->media)() : null)
                : ($this->entity ? ($this->entity)($target) : null);

            if (null !== $value) {
                $metadata->setFieldValue($entity, $name, $value);
                $filled[] = $name;
            }
        }

        return $filled;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function isLeftAlone(FieldMapping $mapping, ClassMetadata $metadata): bool
    {
        return true === $mapping->id
            || $metadata->isIdentifier($mapping->fieldName)
            || true === $mapping->version
            || self::isBase($metadata, $mapping->fieldName);
    }

    /**
     * Whether the field is one of the base classes of the bundles. The mapping does not say (the base classes are not
     * mapped superclasses, so "declared" is empty): the property does, by the class it is declared in.
     *
     * @param ClassMetadata<object> $metadata
     */
    private static function isBase(ClassMetadata $metadata, string $field): bool
    {
        $declaring = $metadata->getReflectionProperty($field)?->getDeclaringClass()->getName();

        return null !== $declaring && in_array($declaring, self::BASES, true);
    }

    /**
     * @throws DateMalformedStringException
     */
    private function valueFor(FieldMapping $mapping, string $locale): mixed
    {
        if (null !== $mapping->enumType && is_subclass_of($mapping->enumType, BackedEnum::class)) {
            $cases = $mapping->enumType::cases();

            return [] === $cases ? null : $this->lorem->pick($cases);
        }

        $name = strtolower($mapping->fieldName);

        return match (true) {
            in_array($mapping->type, ['string', 'ascii_string'], true) => $this->string($name, $locale, $mapping->length ?? 255),
            in_array($mapping->type, ['text'], true) => $this->text($name, $locale),
            in_array($mapping->type, ['integer', 'smallint', 'bigint'], true) => $this->integer($name, $mapping->type),
            'boolean' === $mapping->type => $this->lorem->bool(),
            'float' === $mapping->type => $this->lorem->int(100, 99999) / 100,
            'decimal' === $mapping->type => $this->decimal($mapping),
            str_starts_with($mapping->type, 'date') || str_starts_with($mapping->type, 'time') => $this->date($mapping->type),
            default => null, // json, arrays, blobs, custom types: not something to make up
        };
    }

    private function string(string $name, string $locale, int $length): string
    {
        $value = match (true) {
            str_contains($name, 'email') => 'demo' . $this->lorem->int(1, 999) . '@example.com',
            str_contains($name, 'url') || str_contains($name, 'link') || str_contains($name, 'href') => '/' . Lorem::slug($this->lorem->words(2, $locale)),
            str_contains($name, 'phone') || str_contains($name, 'tel') => '+36 30 ' . $this->lorem->int(100, 999) . ' ' . $this->lorem->int(1000, 9999),
            str_contains($name, 'slug') => Lorem::slug($this->lorem->words(3, $locale)),
            str_contains($name, 'color') || str_contains($name, 'colour') => sprintf('#%06x', $this->lorem->int(0, 0xFFFFFF)),
            str_contains($name, 'icon') => $this->lorem->pick(['star', 'heart', 'bolt', 'globe']),
            str_contains($name, 'description') || str_contains($name, 'summary') || str_contains($name, 'lead') || str_contains($name, 'intro') => $this->lorem->sentence($locale),
            default => $this->lorem->title($locale, 1, 4),
        };

        return mb_substr($value, 0, $length);
    }

    private function text(string $name, string $locale): string
    {
        // the fields that are edited as html get html
        if (1 === preg_match('/html|content|body|richtext|wysiwyg|bio/', $name)) {
            return $this->lorem->html($locale, $this->lorem->int(1, 3));
        }

        return $this->lorem->paragraph($locale);
    }

    private function integer(string $name, string $type): int
    {
        $max = match ($type) {
            'smallint' => 1000,
            default => 100000,
        };

        return match (true) {
            str_contains($name, 'year') => $this->lorem->int(2005, 2026),
            str_contains($name, 'position') || str_contains($name, 'weight') || str_contains($name, 'order') || str_contains($name, 'sort') => $this->lorem->int(1, 100),
            default => $this->lorem->int(1, min($max, 1000)),
        };
    }

    private function decimal(FieldMapping $mapping): string
    {
        $scale = $mapping->scale ?? 2;
        $integerDigits = max(1, ($mapping->precision ?? 10) - $scale);
        $max = min(10 ** min($integerDigits, 6) - 1, 99999);

        return number_format($this->lorem->int(0, $max) + $this->lorem->int(0, 99) / 100, $scale, '.', '');
    }

    /**
     * @throws DateMalformedStringException
     */
    private function date(string $type): DateTimeImmutable|DateTime
    {
        $date = new DateTimeImmutable('-' . $this->lorem->int(1, 700) . ' days 09:00:00');

        return str_ends_with($type, '_immutable') ? $date : DateTime::createFromImmutable($date);
    }
}

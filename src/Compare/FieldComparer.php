<?php

namespace Hgabka\NodeBundle\Compare;

use BackedEnum;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\PagePartBundle\Entity\PagePartRef;
use Hgabka\SeoBundle\Entity\Seo;
use Hgabka\SeoBundle\Form\SeoType;
use Hgabka\SeoBundle\Form\SocialType;
use Hgabka\UtilsBundle\Entity\DeepCloneInterface;
use Hgabka\UtilsBundle\Helper\ClassLookup;
use Hgabka\UtilsBundle\Helper\DateFormats;
use Stringable;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use UnitEnum;

use const ENT_HTML5;
use const ENT_QUOTES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Compares what two page versions store: the fields of the page, its SEO data and the schedule of its pageparts.
 * The rendered comparison cannot show these. The slug and the settings of the node are not versioned.
 */
class FieldComparer
{
    /** they differ in every copy and say nothing about the content */
    private const array IGNORED = ['id', 'created', 'updated', 'createdAt', 'updatedAt', 'refId', 'refEntityName'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly FormFactoryInterface $formFactory,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return list<FieldChange>
     */
    public function compare(HasNodeInterface $from, HasNodeInterface $to): array
    {
        return [
            ...$this->diff($this->pageFields($from), $this->pageFields($to)),
            ...$this->diff($this->seoFields($from), $this->seoFields($to)),
            ...$this->scheduleChanges($this->pageParts($from), $this->pageParts($to)),
        ];
    }

    /**
     * @param array<string, Field> $old
     * @param array<string, Field> $new
     *
     * @return list<FieldChange>
     */
    private function diff(array $old, array $new): array
    {
        $changes = [];
        foreach (array_keys($old + $new) as $name) {
            $a = $old[$name] ?? null;
            $b = $new[$name] ?? null;
            if (($a->value ?? '') === ($b->value ?? '')) {
                continue;
            }

            $field = $b ?? $a;
            $oldText = $a->display ?? '';
            $newText = $b->display ?? '';
            // only the markup changed: the plain texts would look the same
            if ($oldText === $newText) {
                [$oldText, $newText] = [$a->value ?? '', $b->value ?? ''];
            }

            $changes[] = new FieldChange($field->group, $field->label, $oldText, $newText);
        }

        return $changes;
    }

    /**
     * @return array<string, Field>
     */
    private function pageFields(HasNodeInterface $page): array
    {
        return $this->entityFields($page, 'page', $this->formLabels($page->getDefaultAdminType()));
    }

    /**
     * @return array<string, Field>
     */
    private function seoFields(HasNodeInterface $page): array
    {
        $seo = $this->em->getRepository(Seo::class)->findFor($page);

        if (null === $seo) {
            return [];
        }

        $labels = $this->formLabels(SeoType::class);
        // the social fields repeat the names of the SEO ones ("title", "description")
        foreach ($this->formLabels(SocialType::class) as $name => $label) {
            $prefix = match (true) {
                str_starts_with($name, 'og') => 'Open Graph: ',
                str_starts_with($name, 'twitter') => 'Twitter: ',
                default => '',
            };
            $labels[$name] = $prefix . $label;
        }

        return $this->entityFields($seo, 'seo', $labels);
    }

    /**
     * @param array<string, string> $labels
     *
     * @return array<string, Field>
     */
    private function entityFields(object $entity, string $group, array $labels): array
    {
        $metadata = $this->em->getClassMetadata($entity::class);
        $fields = [];
        foreach ([...$metadata->getFieldNames(), ...$metadata->getAssociationNames()] as $name) {
            if (in_array($name, self::IGNORED, true)) {
                continue;
            }

            [$value, $display] = $this->value($metadata, $entity, $name);
            $fields[$name] = new Field($group, $labels[$name] ?? $this->humanize($name), $value, $display);
        }

        return $fields;
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return array{string, string} what is compared and what is shown
     */
    private function value(ClassMetadata $metadata, object $entity, string $name): array
    {
        $value = $metadata->getFieldValue($entity, $name);
        if (!$metadata->hasAssociation($name)) {
            return $this->scalar($value);
        }

        if ($metadata->isSingleValuedAssociation($name)) {
            return is_object($value) ? $this->related($value, false) : ['', ''];
        }

        $owned = !$metadata->isAssociationWithSingleJoinColumn($name) && $metadata->isAssociationInverseSide($name);
        $items = [];
        foreach (is_iterable($value) ? $value : [] as $item) {
            $items[] = $this->related($item, $owned);
        }

        // the order of shared items (tags and the like) is not a change
        if (!$owned) {
            sort($items);
        }

        return [implode("\n", array_column($items, 0)), implode(', ', array_column($items, 1))];
    }

    /**
     * An item which belongs to the page is copied with it, so only its content can be compared. A shared one
     * (an image, a term) is the same record in both versions.
     *
     * @return array{string, string}
     */
    private function related(object $item, bool $owned): array
    {
        $metadata = $this->em->getClassMetadata($item::class);
        $owned = $owned || $item instanceof DeepCloneInterface;

        if ($item instanceof Media) {
            // its name is translated and can be empty, the uploaded file name is always there
            $label = (string) ($item->getName() ?: $item->getOriginalFilename());
        } elseif ($item instanceof Stringable) {
            $label = (string) $item;
        } else {
            $parts = [];
            foreach ($metadata->getFieldNames() as $name) {
                if (!in_array($name, self::IGNORED, true)) {
                    $parts[] = $this->scalar($metadata->getFieldValue($item, $name))[1];
                }
            }
            $label = implode(' / ', array_filter($parts, static fn (string $part): bool => '' !== $part));
        }

        return [$owned ? $label : implode('-', $metadata->getIdentifierValues($item)) . ' ' . $label, $label];
    }

    /**
     * @return array{string, string}
     */
    private function scalar(mixed $value): array
    {
        if (is_bool($value)) {
            $text = $this->translator->trans($value ? 'hg_node.compare.fields.yes' : 'hg_node.compare.fields.no');

            return [$text, $text];
        }

        $text = match (true) {
            null === $value => '',
            $value instanceof DateTimeInterface => DateFormats::format($value, true),
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof UnitEnum => $value->name,
            is_array($value) => [] === $value ? '' : (string) json_encode($value, JSON_UNESCAPED_UNICODE),
            is_scalar($value), $value instanceof Stringable => trim((string) $value),
            default => '',
        };
        $plain = html_entity_decode(strip_tags(str_replace('<', ' <', $text)), ENT_QUOTES | ENT_HTML5);

        return [$text, trim((string) preg_replace('/\s+/u', ' ', $plain))];
    }

    /**
     * The fields are named as in the editor.
     *
     * @return array<string, string>
     */
    private function formLabels(string $type): array
    {
        try {
            $form = $this->formFactory->create($type, null, ['csrf_protection' => false]);
        } catch (Throwable) {
            return [];
        }

        $labels = [];
        foreach ($form->all() as $name => $child) {
            $label = $child->getConfig()->getOption('label');
            $domain = $child->getConfig()->getOption('translation_domain');
            if (is_string($label) && '' !== $label) {
                $labels[(string) $name] = $this->translator->trans($label, [], is_string($domain) ? $domain : null);
            }
        }

        return $labels;
    }

    private function humanize(string $name): string
    {
        return ucfirst(strtolower(trim((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|_/', ' ', $name))));
    }

    /**
     * @return list<array{key: string, content: string, label: string, schedule: array{string, string}}>
     */
    private function pageParts(HasNodeInterface $page): array
    {
        $refs = $this->em->getRepository(PagePartRef::class)->findBy([
            'pageId' => $page->getId(),
            'pageEntityname' => ClassLookup::getClass($page),
        ], ['context' => 'ASC', 'sequencenumber' => 'ASC']);

        $parts = [];
        foreach ($refs as $ref) {
            $part = $ref->getPagePart($this->em);
            if (null === $part) {
                continue;
            }

            $metadata = $this->em->getClassMetadata($part::class);
            $texts = [];
            foreach ($metadata->getFieldNames() as $name) {
                if (!in_array($name, self::IGNORED, true)) {
                    $texts[] = $this->scalar($metadata->getFieldValue($part, $name))[1];
                }
            }
            $content = implode(' ', array_filter($texts, static fn (string $text): bool => '' !== $text));
            $type = substr((string) strrchr('\\' . $part::class, '\\'), 1);
            $type = $this->humanize((string) preg_replace('/PagePart$/', '', $type));

            $parts[] = [
                'key' => $ref->getContext() . '|' . $part::class,
                'content' => $content,
                'label' => '' === $content ? $type : $type . ': ' . mb_strimwidth($content, 0, 60, '…'),
                'schedule' => $this->schedule($ref),
            ];
        }

        return $parts;
    }

    /**
     * @return array{string, string}
     */
    private function schedule(PagePartRef $ref): array
    {
        if (!$ref->hasSchedule()) {
            return ['', ''];
        }

        $text = (null === $ref->getVisibleFrom() ? '…' : DateFormats::format($ref->getVisibleFrom(), true)) . ' – ' . (null === $ref->getVisibleUntil() ? '…' : DateFormats::format($ref->getVisibleUntil(), true));

        return [$text, $text];
    }

    /**
     * The pageparts have new ids in every version: those of the same type and context are paired by their content,
     * the rest (the edited ones) in their order.
     *
     * @param list<array{key: string, content: string, label: string, schedule: array{string, string}}> $old
     * @param list<array{key: string, content: string, label: string, schedule: array{string, string}}> $new
     *
     * @return list<FieldChange>
     */
    private function scheduleChanges(array $old, array $new): array
    {
        $pairs = [];
        foreach ([true, false] as $sameContent) {
            foreach ($new as $n => $part) {
                if (isset($pairs[$n])) {
                    continue;
                }

                foreach ($old as $o => $candidate) {
                    if ($candidate['key'] === $part['key'] && (!$sameContent || $candidate['content'] === $part['content']) && !in_array($o, $pairs, true)) {
                        $pairs[$n] = $o;

                        break;
                    }
                }
            }
        }

        $changes = [];
        foreach ($new as $n => $part) {
            $before = isset($pairs[$n]) ? $old[$pairs[$n]]['schedule'][0] : '';
            if ($before !== $part['schedule'][0]) {
                $changes[] = new FieldChange('schedule', $part['label'], $before, $part['schedule'][0]);
            }
        }
        foreach ($old as $o => $part) {
            if ('' !== $part['schedule'][0] && !in_array($o, $pairs, true)) {
                $changes[] = new FieldChange('schedule', $part['label'], $part['schedule'][0], '');
            }
        }

        return $changes;
    }
}

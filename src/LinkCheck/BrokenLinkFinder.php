<?php

namespace Hgabka\NodeBundle\LinkCheck;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Hgabka\MediaBundle\Usage\MediaUsageFinder;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;

use function in_array;

/**
 * Looks through the content of the database for links which lead nowhere.
 *
 * The internal links are checked on every call. The external ones only by checkExternalLinks() (it takes long), which
 * stores the result in the cache for the later calls.
 */
readonly class BrokenLinkFinder
{
    private const string CACHE_KEY = 'hgabka_node.broken_external_links';

    private const array TEXT_TYPES = ['string', 'text', 'json', 'simple_array'];

    /** class names or namespace prefixes: history, logs and addresses which are not links */
    private const array IGNORED = [
        'Hgabka\LoggerBundle\\',
        'Hgabka\MediaBundle\\',
        'Hgabka\NodeBundle\Entity\NodeVersion',
        'Hgabka\NodeBundle\Entity\NodeTranslation',
        'Hgabka\SettingsBundle\Entity\NotFound',
        'Hgabka\EmailBundle\Entity\EmailLog',
        'Hgabka\EmailBundle\Entity\EmailQueue',
        'Hgabka\EmailBundle\Entity\MessageQueue',
    ];

    /**
     * @param list<string> $ignored further class names or namespace prefixes
     */
    public function __construct(
        private EntityManagerInterface $em,
        private LinkExtractor $extractor,
        private InternalLinkChecker $internal,
        private ExternalLinkChecker $external,
        private MediaUsageFinder $places,
        private CacheItemPoolInterface $cache,
        private array $ignored = [],
    ) {
    }

    /**
     * @throws InvalidArgumentException
     * @throws \InvalidArgumentException
     *
     * @return list<BrokenLink>
     */
    public function find(): array
    {
        $externalProblems = $this->getExternalResult()['problems'];
        $checked = [];
        $broken = [];

        foreach ($this->links() as [$entity, $links]) {
            $places = null;
            foreach ($links as $link) {
                if (!array_key_exists($link, $checked)) {
                    $checked[$link] = $this->isExternal($link) ? ($externalProblems[$link] ?? null) : $this->internal->check($link);
                }
                if (null === $checked[$link]) {
                    continue;
                }

                // only for the entities with a problem; nothing for the old page versions
                $places ??= $this->places->locate([$entity]);
                foreach ($places as $place) {
                    $broken[$place->type . '|' . $place->label . '|' . $place->url . '|' . $link] = new BrokenLink($place, $link, $checked[$link]);
                }
            }
        }

        $broken = array_values($broken);
        usort($broken, static fn (BrokenLink $a, BrokenLink $b) => [$a->place->type, $a->place->label, $a->link] <=> [$b->place->type, $b->place->label, $b->link]);

        return $broken;
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return int the number of the external addresses checked
     */
    public function checkExternalLinks(): int
    {
        $urls = [];
        foreach ($this->links() as [, $links]) {
            foreach ($links as $link) {
                if ($this->isExternal($link)) {
                    $urls[$link] = true;
                }
            }
        }

        $problems = [];
        foreach (array_keys($urls) as $url) {
            $problem = $this->external->check($url);
            if (null !== $problem) {
                $problems[$url] = $problem;
            }
        }

        $item = $this->cache->getItem(self::CACHE_KEY);
        $item->set(['checkedAt' => new DateTimeImmutable(), 'problems' => $problems]);
        $this->cache->save($item);

        return count($urls);
    }

    public function canCheckExternalLinks(): bool
    {
        return $this->external->isAvailable();
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getExternalCheckDate(): ?DateTimeImmutable
    {
        return $this->getExternalResult()['checkedAt'];
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return array{checkedAt: ?DateTimeImmutable, problems: array<string, LinkProblem>}
     */
    private function getExternalResult(): array
    {
        $item = $this->cache->getItem(self::CACHE_KEY);

        return $item->isHit() ? $item->get() : ['checkedAt' => null, 'problems' => []];
    }

    private function isExternal(string $link): bool
    {
        return 1 === preg_match('~^(https?:)?//~i', $link);
    }

    /**
     * @return iterable<array{object, list<string>}> the entities with links
     */
    private function links(): iterable
    {
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass || $this->isIgnored($metadata->getName())) {
                continue;
            }

            foreach ($this->entitiesWithLinks($metadata) as $entity => $fields) {
                $links = [];
                foreach ($fields as $field) {
                    array_push($links, ...$this->extractor->extract($field, $metadata->getFieldValue($entity, $field)));
                }
                if ([] !== $links) {
                    yield [$entity, array_values(array_unique($links))];
                }
            }
        }
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return iterable<object, list<string>> the candidates and their text fields
     */
    private function entitiesWithLinks(ClassMetadata $metadata): iterable
    {
        $fields = [];
        $conditions = [];
        foreach ($metadata->fieldMappings as $field => $mapping) {
            if (null !== $mapping->inherited || !in_array($mapping->type, self::TEXT_TYPES, true)) {
                continue;
            }

            $fields[] = $field;
            foreach (['href', 'src', 'token', 'http', 'path'] as $pattern) {
                $conditions[] = "e.$field LIKE :$pattern";
            }
        }

        if ([] === $fields) {
            return;
        }

        $query = $this->em->createQueryBuilder()
            ->select('e')
            ->from($metadata->getName(), 'e')
            ->where(implode(' OR ', $conditions));
        foreach (['href' => '%href=%', 'src' => '%src=%', 'token' => '%[%', 'http' => '%//%', 'path' => '/%'] as $name => $value) {
            $query->setParameter($name, $value);
        }

        foreach ($query->getQuery()->toIterable() as $entity) {
            yield $entity => $fields;
        }
    }

    private function isIgnored(string $class): bool
    {
        return array_any(
            [...self::IGNORED, ...$this->ignored],
            static fn (string $ignored) => str_ends_with($ignored, '\\') ? str_starts_with($class, $ignored) : $class === $ignored
        );
    }
}

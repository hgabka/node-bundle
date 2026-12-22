<?php

namespace Hgabka\NodeBundle\Demo;

/**
 * What the demo content is made of.
 */
final readonly class DemoOptions
{
    /**
     * @param list<array{class: string, count: int}> $pages    the page types and how many of each
     * @param null|int|string                        $parent   the id or the internal name of the page they go under (null: the "homepage")
     * @param list<string>                           $locales  the languages every page is made in
     * @param int                                    $minParts the number of pageparts in a region, from
     * @param int                                    $maxParts the number of pageparts in a region, to
     * @param string                                 $runId    marks the content of one run: it is in the internal name of every page ("demo-<runId>-<n>")
     *
     * @throws DemoException
     */
    public function __construct(
        public array $pages,
        public array $locales,
        public string $runId,
        public int|string|null $parent = null,
        public int $minParts = 1,
        public int $maxParts = 3,
        public ?int $seed = null,
        public bool $online = true,
        public string $creator = 'admin',
        public bool $ignoreChildTypes = false,
        public bool $media = true,
    ) {
        if ($minParts < 0 || $maxParts < $minParts) {
            throw new DemoException(sprintf('The number of pageparts is %d-%d: it has to be a range from the smaller to the greater.', $minParts, $maxParts));
        }
        if ([] === $pages) {
            throw new DemoException('There is no page to make: name the types, e.g. --pages="App\Entity\Pages\ContentPage:5".');
        }
        if (1 !== preg_match('/^[a-z0-9]{3,12}(-[a-z0-9]{2,12})?$/', $runId)) {
            throw new DemoException(sprintf('"%s" cannot be the name of a run: lowercase letters and digits (and one dash).', $runId));
        }
    }

    /** the start of the internal name of the pages of this run */
    public function prefix(): string
    {
        return self::prefixOf($this->runId);
    }

    public static function prefixOf(?string $runId = null): string
    {
        return null === $runId ? 'demo-' : 'demo-' . $runId . '-';
    }

    /**
     * "App\Entity\Pages\ContentPage:5,App\Entity\Pages\NewsPage:2" (a type without a number is one page).
     *
     * @throws DemoException
     *
     * @return list<array{class: string, count: int}>
     */
    public static function parsePages(string $definition): array
    {
        $pages = [];
        foreach (array_filter(array_map('trim', explode(',', $definition))) as $part) {
            [$class, $count] = array_pad(explode(':', $part, 2), 2, '1');
            if (1 !== preg_match('/^[1-9]\d{0,2}$/', $count)) {
                throw new DemoException(sprintf('"%s" is not a number of pages (1-999) in "%s".', $count, $part));
            }

            $pages[] = ['class' => ltrim(trim($class), '\\'), 'count' => (int) $count];
        }

        return $pages;
    }
}

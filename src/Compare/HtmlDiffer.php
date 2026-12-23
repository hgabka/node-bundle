<?php

namespace Hgabka\NodeBundle\Compare;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use LogicException;

use function count;
use function in_array;

use const LIBXML_NOERROR;
use const PREG_SPLIT_DELIM_CAPTURE;
use const PREG_SPLIT_NO_EMPTY;

/**
 * Compares two renderings of a page and marks the differences in the new one: removed parts are put back as
 * deletions, new ones are marked as insertions. The markup and the classes of the page are kept, so it looks
 * like the page.
 *
 * Block elements are matched first, the text of matching blocks is compared word by word. A word differs if its
 * text or its formatting (including the address of a link) differs.
 */
readonly class HtmlDiffer
{
    public const string CLASS_ADDED = 'hg-diff-add';
    public const string CLASS_REMOVED = 'hg-diff-del';
    public const string CLASS_CHANGED = 'hg-diff-changed';

    public const string STYLES = <<<'CSS'
        ins.hg-diff-add, del.hg-diff-del { color: inherit; }
        ins.hg-diff-add { background: rgba(40, 167, 69, .3) !important; text-decoration: underline; text-decoration-color: #28a745; }
        del.hg-diff-del { background: rgba(220, 53, 69, .3) !important; text-decoration: line-through; text-decoration-color: #dc3545; }
        :not(ins).hg-diff-add { outline: 3px solid #28a745 !important; outline-offset: -3px; background-color: rgba(40, 167, 69, .15) !important; }
        :not(del).hg-diff-del { outline: 3px dashed #dc3545 !important; outline-offset: -3px; background-color: rgba(220, 53, 69, .18) !important; opacity: .75; }
        .hg-diff-changed { outline: 3px dotted #e0a800 !important; outline-offset: -3px; }
        img.hg-diff-add, img.hg-diff-del { outline-width: 6px !important; outline-offset: -6px; }
        CSS;

    /** elements which are part of the text */
    private const array INLINE = ['a', 'abbr', 'acronym', 'b', 'bdi', 'bdo', 'br', 'button', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'font', 'i', 'ins', 'kbd', 'label', 'mark', 'q', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'wbr'];

    /** elements which are compared as a whole */
    private const array ATOMIC = ['audio', 'br', 'canvas', 'embed', 'hr', 'iframe', 'img', 'input', 'object', 'picture', 'select', 'svg', 'textarea', 'video', 'wbr'];

    private const array IGNORED = ['script', 'noscript', 'style', 'template'];

    /** how alike two blocks have to be to be compared inside instead of one removed and one added */
    private const float SIMILARITY = 0.3;

    /** how alike a bare text and a paragraph have to be to count as the same one */
    private const float SAME_TEXT = 0.8;

    /** the size of the word table above which a run of text is shown as removed and added as a whole */
    private const int MAX_CELLS = 2_250_000;

    /**
     * @param string $selector CSS selector of the content of the page; the body if nothing matches it
     *
     * @return DiffResult the new document with the differences marked in the content, without scripts
     */
    public function compare(string $oldHtml, string $newHtml, string $selector = 'main'): DiffResult
    {
        $old = $this->parse($oldHtml);
        $new = $this->parse($newHtml);
        $oldContent = $old->querySelector($selector) ?? $old->body;
        $newContent = $new->querySelector($selector) ?? $new->body;
        if (null === $oldContent || null === $newContent) {
            throw new LogicException('A HTML document has no body.');
        }

        $changes = $this->compareChildren($oldContent, $newContent, $new);

        foreach (iterator_to_array($new->querySelectorAll('script, noscript')) as $script) {
            $script->remove();
        }
        $style = $new->createElement('style');
        $style->textContent = self::STYLES;
        $new->head?->appendChild($style);
        $meta = $new->createElement('meta');
        $meta->setAttribute('name', 'hg-diff-changes');
        $meta->setAttribute('content', (string) $changes);
        $new->head?->appendChild($meta);
        // a link must not navigate the frame of the comparison away
        $base = $new->createElement('base');
        $base->setAttribute('target', '_blank');
        $new->head?->insertBefore($base, $new->head->firstChild);

        return new DiffResult($new->saveHtml(), $changes);
    }

    private function parse(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
    }

    private function compareChildren(Element $old, Element $new, HTMLDocument $document): int
    {
        $oldItems = $this->items($old);
        $newItems = $this->items($new);
        $changes = 0;
        $nodes = [];
        foreach ($this->align($oldItems, $newItems) as [$oldItem, $newItem]) {
            if (null === $newItem) {
                ++$changes;
                array_push($nodes, ...$this->mark($oldItem, self::CLASS_REMOVED, $document));
            } elseif (null === $oldItem) {
                ++$changes;
                array_push($nodes, ...$this->mark($newItem, self::CLASS_ADDED, $document));
            } elseif ($oldItem->signature === $newItem->signature) {
                array_push($nodes, ...$newItem->nodes);
            } elseif ($oldItem->block !== $newItem->block) {
                // the same text got or lost its paragraph: the new form is kept, the words are compared
                [$paragraph, $text] = $newItem->block ? [$newItem, $oldItem] : [$oldItem, $newItem];
                $element = $paragraph->nodes[0];
                assert($element instanceof Element);
                $inner = new DiffItem(false, array_values(iterator_to_array($element->childNodes)), '', $paragraph->words);
                if ($newItem->block) {
                    $element->replaceChildren(...$this->compareText($text, $inner, $document, $changes));
                    $nodes[] = $element;
                } else {
                    array_push($nodes, ...$this->compareText($inner, $text, $document, $changes));
                }
            } elseif ($newItem->block) {
                [$oldElement, $newElement] = [$oldItem->nodes[0], $newItem->nodes[0]];
                assert($oldElement instanceof Element && $newElement instanceof Element);
                if ($this->attributes($oldElement) !== $this->attributes($newElement)) {
                    ++$changes;
                    $newElement->classList->add(self::CLASS_CHANGED);
                }
                $changes += $this->compareChildren($oldElement, $newElement, $document);
                $nodes[] = $newElement;
            } else {
                array_push($nodes, ...$this->compareText($oldItem, $newItem, $document, $changes));
            }
        }

        $new->replaceChildren(...$nodes);

        return $changes;
    }

    /**
     * @return list<DiffItem>
     */
    private function items(Element $element): array
    {
        $items = [];
        /** @var list<Node> $run */
        $run = [];
        $close = function () use (&$items, &$run): void {
            $text = implode('', array_map($this->text(...), $run));
            $hasElement = (bool) array_filter($run, static fn (Node $node): bool => $node instanceof Element);
            if ($hasElement || '' !== trim($text)) {
                $items[] = new DiffItem(false, $run, implode('', array_map($this->signature(...), $run)), $this->words($text));
            }
            $run = [];
        };

        foreach ($element->childNodes as $child) {
            if ($child instanceof Text) {
                $run[] = $child;
            } elseif (!$child instanceof Element || $this->isIgnored($child)) {
                continue;
            } elseif ($this->isInline($child)) {
                $run[] = $child;
            } else {
                $close();
                $items[] = new DiffItem(true, [$child], $this->signature($child), $this->words($this->text($child)));
            }
        }
        $close();

        return $items;
    }

    /**
     * The text of a node; unlike textContent it does not glue the words of neighbouring blocks together.
     */
    private function text(Node $node): string
    {
        if ($node instanceof Text) {
            return $node->data;
        }
        if (!$node instanceof Element || $this->isIgnored($node)) {
            return '';
        }

        $text = '';
        foreach ($node->childNodes as $child) {
            $part = $this->text($child);
            $text .= $child instanceof Element && !$this->isInline($child) ? ' ' . $part . ' ' : $part;
        }

        return $text;
    }

    /**
     * importNode() does not copy a node of the same document.
     */
    private function copy(Node $node, HTMLDocument $document, bool $deep): Node
    {
        return $node->ownerDocument === $document ? $node->cloneNode($deep) : $document->importNode($node, $deep);
    }

    private function isIgnored(Element $element): bool
    {
        // hidden fields hold tokens which differ at every request
        return in_array($element->localName, self::IGNORED, true)
            || ('input' === $element->localName && 'hidden' === $element->getAttribute('type'));
    }

    private function isInline(Element $element): bool
    {
        if (!in_array($element->localName, self::INLINE, true) && !in_array($element->localName, self::ATOMIC, true)) {
            return false;
        }
        if (in_array($element->localName, self::ATOMIC, true)) {
            return 'hr' !== $element->localName;
        }
        // not $element->children: that needs PHP 8.5
        foreach ($element->childNodes as $child) {
            // a link around a whole card is a block
            if ($child instanceof Element && !$this->isIgnored($child) && !$this->isInline($child)) {
                return false;
            }
        }

        return true;
    }

    private function signature(Node $node): string
    {
        if ($node instanceof Text) {
            return preg_replace('/\s+/u', ' ', $node->data) ?? $node->data;
        }
        if (!$node instanceof Element || $this->isIgnored($node)) {
            return '';
        }

        $children = '';
        foreach ($node->childNodes as $child) {
            $children .= $this->signature($child);
        }

        return '<' . $node->localName . ' ' . $this->attributes($node) . '>' . trim($children) . '</' . $node->localName . '>';
    }

    /**
     * The attributes which matter. A version is a copy of the page, so the ids in the markup are others: the
     * numbers of the attributes which refer to them do not count.
     */
    private function attributes(Element $element): string
    {
        $attributes = [];
        foreach ($element->attributes as $attribute) {
            $name = $attribute->name;
            $value = $attribute->value;
            if ('nonce' === $name || str_starts_with($name, 'data-csrf')) {
                continue;
            }
            if (in_array($name, ['id', 'for', 'name'], true) || str_starts_with($name, 'data-') || str_starts_with($name, 'aria-') || str_starts_with($value, '#')) {
                $value = preg_replace('/\d+/', '0', $value) ?? $value;
            } elseif ('class' === $name) {
                $value = implode(' ', array_filter(preg_split('/\s+/', $value) ?: []));
            } else {
                $value = preg_replace('/([?&])version=\d+&?/', '$1', $value) ?? $value;
            }
            $attributes[$name] = $name . '="' . $value . '"';
        }
        ksort($attributes);

        return implode(' ', $attributes);
    }

    /**
     * @return list<string>
     */
    private function words(string $text): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * The same items are matched first (longest common subsequence), then the alike blocks and texts between them.
     *
     * @param list<DiffItem> $old
     * @param list<DiffItem> $new
     *
     * @return list<array{null|DiffItem, null|DiffItem}>
     */
    private function align(array $old, array $new): array
    {
        return $this->matchSequences(
            $old,
            $new,
            static fn (DiffItem $a, DiffItem $b): float => $a->signature === $b->signature ? 1000.0 : self::likeness($a, $b),
        );
    }

    private static function likeness(DiffItem $old, DiffItem $new): float
    {
        if ($old->block !== $new->block) {
            $element = ($old->block ? $old : $new)->nodes[0];
            if (!$element instanceof Element || 'p' !== $element->localName) {
                return 0.0;
            }
        } elseif ($old->block) {
            [$oldElement, $newElement] = [$old->nodes[0], $new->nodes[0]];
            assert($oldElement instanceof Element && $newElement instanceof Element);
            if ($oldElement->localName !== $newElement->localName || in_array($newElement->localName, self::ATOMIC, true)) {
                return 0.0;
            }
            if (!$old->words && !$new->words) {
                return $oldElement->className === $newElement->className ? 0.5 : 0.0;
            }
        }

        $counts = array_count_values($old->words);
        $common = 0;
        foreach ($new->words as $word) {
            if (($counts[$word] ?? 0) > 0) {
                --$counts[$word];
                ++$common;
            }
        }
        $total = count($old->words) + count($new->words);
        $similarity = $total ? 2 * $common / $total : 0.0;

        if ($old->block !== $new->block) {
            return $similarity >= self::SAME_TEXT ? $similarity : 0.0;
        }
        if ($similarity >= self::SIMILARITY) {
            return $similarity;
        }

        // a part which was filled or emptied: everything the shorter one says is in the other, under the same class
        if ($old->block && $common && $common === min(count($old->words), count($new->words))) {
            [$oldElement, $newElement] = [$old->nodes[0], $new->nodes[0]];
            assert($oldElement instanceof Element && $newElement instanceof Element);

            return '' !== $newElement->className && $oldElement->className === $newElement->className ? self::SIMILARITY : 0.0;
        }

        return 0.0;
    }

    /**
     * The order preserving matching with the highest total score. Unmatched elements stand alone, the old ones
     * before the new ones.
     *
     * @template T
     *
     * @param list<T>               $old
     * @param list<T>               $new
     * @param callable(T, T): float $score 0: the two can not be matched
     *
     * @return list<array{null|T, null|T}>
     */
    private function matchSequences(array $old, array $new, callable $score): array
    {
        $n = count($old);
        $m = count($new);
        $best = array_fill(0, $n + 1, array_fill(0, $m + 1, 0.0));
        for ($i = $n - 1; $i >= 0; --$i) {
            for ($j = $m - 1; $j >= 0; --$j) {
                $value = $score($old[$i], $new[$j]);
                $best[$i][$j] = max($best[$i + 1][$j], $best[$i][$j + 1], $value > 0 ? $best[$i + 1][$j + 1] + $value : 0.0);
            }
        }

        $pairs = [];
        for ($i = 0, $j = 0; $i < $n || $j < $m;) {
            // the score is computed again instead of keeping a second table
            $value = $i < $n && $j < $m ? $score($old[$i], $new[$j]) : 0.0;
            if ($value > 0 && $best[$i][$j] === $best[$i + 1][$j + 1] + $value) {
                $pairs[] = [$old[$i++], $new[$j++]];
            } elseif ($i < $n && ($j >= $m || $best[$i][$j] === $best[$i + 1][$j])) {
                $pairs[] = [$old[$i++], null];
            } else {
                $pairs[] = [null, $new[$j++]];
            }
        }

        return $pairs;
    }

    /**
     * @return list<Node>
     */
    private function mark(DiffItem $item, string $class, HTMLDocument $document): array
    {
        $nodes = array_map(static fn (Node $node): Node => $node->ownerDocument === $document ? $node : $document->importNode($node, true), $item->nodes);
        if ($item->block) {
            assert($nodes[0] instanceof Element);
            $nodes[0]->classList->add($class);

            return $nodes;
        }

        $wrapper = $document->createElement(self::CLASS_ADDED === $class ? 'ins' : 'del');
        $wrapper->className = $class;
        $wrapper->append(...$nodes);

        return [$wrapper];
    }

    /**
     * @return list<Node>
     */
    private function compareText(DiffItem $old, DiffItem $new, HTMLDocument $document, int &$changes): array
    {
        $oldTokens = $this->tokens($old->nodes, []);
        $newTokens = $this->tokens($new->nodes, []);
        $key = static fn (array $token): string => $token['key'];

        // the same beginning and end need no table
        $start = 0;
        $limit = min(count($oldTokens), count($newTokens));
        while ($start < $limit && $key($oldTokens[$start]) === $key($newTokens[$start])) {
            ++$start;
        }
        $end = 0;
        while ($end < $limit - $start && $key($oldTokens[count($oldTokens) - 1 - $end]) === $key($newTokens[count($newTokens) - 1 - $end])) {
            ++$end;
        }
        $oldMiddle = array_slice($oldTokens, $start, count($oldTokens) - $start - $end);
        $newMiddle = array_slice($newTokens, $start, count($newTokens) - $start - $end);

        $middle = count($oldMiddle) * count($newMiddle) > self::MAX_CELLS
            ? [...array_map(static fn (array $token): array => [$token, null], $oldMiddle), ...array_map(static fn (array $token): array => [null, $token], $newMiddle)]
            : $this->matchSequences($oldMiddle, $newMiddle, static fn (array $a, array $b): float => $a['key'] === $b['key'] ? 1.0 : 0.0);

        // the removed words of a changed part come together, before the new ones
        $operations = [];
        $removed = $added = [];
        $flush = static function () use (&$operations, &$removed, &$added): void {
            array_push($operations, ...$removed, ...$added);
            $removed = $added = [];
        };
        foreach (array_slice($newTokens, 0, $start) as $token) {
            $operations[] = ['', $token];
        }
        foreach ($middle as [$oldToken, $newToken]) {
            if (null === $newToken) {
                $removed[] = [self::CLASS_REMOVED, $oldToken];
            } elseif (null === $oldToken) {
                $added[] = [self::CLASS_ADDED, $newToken];
            } else {
                $flush();
                $operations[] = ['', $newToken];
            }
        }
        $flush();
        foreach (array_slice($newTokens, count($newTokens) - $end) as $token) {
            $operations[] = ['', $token];
        }

        return $this->build($operations, $document, $changes);
    }

    /**
     * @param iterable<Node>                             $nodes
     * @param list<array{element: Element, key: string}> $wrappers the formatting elements around the nodes
     *
     * @return list<array{key: string, space: string, text: string, node: null|Element, wrappers: list<array{element: Element, key: string}>}>
     */
    private function tokens(iterable $nodes, array $wrappers, string &$space = ''): array
    {
        $tokens = [];
        $context = implode('', array_column($wrappers, 'key'));
        foreach ($nodes as $node) {
            if ($node instanceof Text) {
                foreach (preg_split('/(\s+|\p{P})/u', $node->data, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                    if (preg_match('/^\s+$/u', $part)) {
                        $space .= $part;

                        continue;
                    }
                    $tokens[] = ['key' => $context . "\0" . $part, 'space' => $space, 'text' => $part, 'node' => null, 'wrappers' => $wrappers];
                    $space = '';
                }
            } elseif ($node instanceof Element && !$this->isIgnored($node)) {
                if (in_array($node->localName, self::ATOMIC, true) || !$node->childNodes->length) {
                    $tokens[] = ['key' => $context . "\0" . $this->signature($node), 'space' => $space, 'text' => '', 'node' => $node, 'wrappers' => $wrappers];
                    $space = '';
                } else {
                    $inner = [...$wrappers, ['element' => $node, 'key' => '<' . $node->localName . ' ' . $this->attributes($node) . '>']];
                    array_push($tokens, ...$this->tokens($node->childNodes, $inner, $space));
                }
            }
        }

        return $tokens;
    }

    /**
     * The nodes of a run of text from the words and their operations.
     *
     * @param list<array{string, array{key: string, space: string, text: string, node: null|Element, wrappers: list<array{element: Element, key: string}>}}> $operations
     *
     * @return list<Node>
     */
    private function build(array $operations, HTMLDocument $document, int &$changes): array
    {
        $root = $document->createElement('div');
        $operation = '';
        $container = $root;
        /** @var list<array{Element, Element}> $open the original wrapper and its copy */
        $open = [];

        foreach ($operations as [$class, $token]) {
            $space = $token['space'];
            if ($class !== $operation) {
                $operation = $class;
                $open = [];
                $container = $root;
                if ('' !== $class) {
                    ++$changes;
                    $container = $document->createElement(self::CLASS_ADDED === $class ? 'ins' : 'del');
                    $container->className = $class;
                    // the space stays outside of the marked part
                    $root->append($space, $container);
                    $space = '';
                }
            }

            $depth = 0;
            while (isset($open[$depth], $token['wrappers'][$depth]) && $open[$depth][0] === $token['wrappers'][$depth]['element']) {
                ++$depth;
            }
            $open = array_slice($open, 0, $depth);
            $parent = $depth ? $open[$depth - 1][1] : $container;
            foreach (array_slice($token['wrappers'], $depth) as $wrapper) {
                $copy = $this->copy($wrapper['element'], $document, false);
                assert($copy instanceof Element);
                $parent->append($space, $copy);
                $space = '';
                $open[] = [$wrapper['element'], $copy];
                $parent = $copy;
            }

            $node = $token['node'];
            $parent->append($space, null === $node ? $token['text'] : $this->copy($node, $document, true));
        }

        return iterator_to_array($root->childNodes, false);
    }
}

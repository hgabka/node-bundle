<?php

namespace Hgabka\NodeBundle\LinkCheck;

use const ENT_HTML5;
use const ENT_QUOTES;

/**
 * The links in a field of an entity: internal tokens ([NT12], [M12]), the href and src attributes of a HTML text, and
 * a field which holds an address.
 */
readonly class LinkExtractor
{
    /**
     * @return list<string>
     */
    public function extract(string $field, mixed $value): array
    {
        if (is_array($value)) {
            $links = [];
            foreach ($value as $key => $item) {
                array_push($links, ...$this->extract(is_string($key) ? $key : $field, $item));
            }

            return array_values(array_unique($links));
        }

        if (!is_string($value) || '' === trim($value)) {
            return [];
        }

        preg_match_all('/\[(?:[a-z_A-Z]+:)?(?:NT|M)\d+\]/', $value, $tokens);
        $links = $tokens[0];

        preg_match_all('/\b(?:href|src)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $value, $attributes);
        foreach (array_keys($attributes[0]) as $i) {
            $links[] = html_entity_decode($attributes[1][$i] . $attributes[2][$i], ENT_QUOTES | ENT_HTML5);
        }

        // a path is an address only in a field which is meant for one, a full address everywhere
        $trimmed = trim($value);
        if (1 === preg_match('~^(https?://|//)\S+$~i', $trimmed) || (1 === preg_match('~^/\S*$~', $trimmed) && 1 === preg_match('/url|link|href|target/i', $field))) {
            $links[] = $trimmed;
        }

        return array_values(array_unique(array_filter(array_map('trim', $links), $this->isCheckable(...))));
    }

    private function isCheckable(string $link): bool
    {
        // template variables and placeholders are not addresses
        if (str_contains($link, '{') || str_contains($link, '%%')) {
            return false;
        }

        return 1 === preg_match('~^(\[(?:[a-z_A-Z]+:)?(?:NT|M)\d+\]|https?://|//|/)~i', $link);
    }
}

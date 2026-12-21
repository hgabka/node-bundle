<?php

namespace Hgabka\NodeBundle\Demo;

use Random\Engine\Mt19937;
use Random\Randomizer;

use function count;

/**
 * Sample texts and numbers for the demo content. The same seed gives the same content every time, so a demo (and a
 * test made on it) can be repeated.
 */
final class Lorem
{
    private const array WORDS = [
        'en' => ['market', 'design', 'report', 'project', 'team', 'garden', 'window', 'river', 'signal', 'paper', 'coffee', 'light', 'story', 'method', 'planet', 'bridge', 'forest', 'engine', 'harbor', 'letter', 'season', 'journey', 'pattern', 'studio', 'summer', 'network', 'balance', 'compass', 'harvest', 'lantern', 'meadow', 'orchard', 'quality', 'ribbon', 'shelter', 'texture', 'volume', 'whisper', 'anchor', 'beacon'],
        'hu' => ['piac', 'terv', 'jelentés', 'projekt', 'csapat', 'kert', 'ablak', 'folyó', 'jel', 'papír', 'kávé', 'fény', 'történet', 'módszer', 'bolygó', 'híd', 'erdő', 'motor', 'kikötő', 'levél', 'évszak', 'utazás', 'minta', 'műhely', 'nyár', 'hálózat', 'egyensúly', 'iránytű', 'aratás', 'lámpás', 'rét', 'gyümölcsös', 'minőség', 'szalag', 'menedék', 'szerkezet', 'hangerő', 'suttogás', 'horgony', 'jelzőfény'],
    ];

    private readonly Randomizer $random;

    public function __construct(?int $seed = null)
    {
        $this->random = new Randomizer(new Mt19937($seed));
    }

    public function int(int $min, int $max): int
    {
        return $this->random->getInt($min, $max);
    }

    public function bool(int $percentTrue = 50): bool
    {
        return $this->random->getInt(1, 100) <= $percentTrue;
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $items
     *
     * @return T
     */
    public function pick(array $items): mixed
    {
        return $items[$this->random->getInt(0, count($items) - 1)];
    }

    public function words(int $count, string $locale = 'en'): string
    {
        $words = self::WORDS[$locale] ?? self::WORDS['en'];
        $result = [];
        for ($i = 0; $i < $count; ++$i) {
            $result[] = $this->pick($words);
        }

        return implode(' ', $result);
    }

    /** "Market design report" */
    public function title(string $locale = 'en', int $min = 2, int $max = 4): string
    {
        return $this->upperFirst($this->words($this->int($min, $max), $locale));
    }

    public function sentence(string $locale = 'en'): string
    {
        return $this->upperFirst($this->words($this->int(6, 12), $locale)) . '.';
    }

    public function paragraph(string $locale = 'en'): string
    {
        $sentences = [];
        for ($i = $this->int(2, 4); $i > 0; --$i) {
            $sentences[] = $this->sentence($locale);
        }

        return implode(' ', $sentences);
    }

    /** @return string paragraphs as html: "<p>...</p><p>...</p>" */
    public function html(string $locale = 'en', int $paragraphs = 2): string
    {
        $result = '';
        for ($i = 0; $i < $paragraphs; ++$i) {
            $result .= '<p>' . $this->paragraph($locale) . '</p>';
        }

        return $result;
    }

    /** "Első kör" -> "elso-kor": a part of a URL */
    public static function slug(string $text): string
    {
        $text = strtr(mb_strtolower($text), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ő' => 'o', 'ú' => 'u', 'ü' => 'u', 'ű' => 'u', 'ä' => 'a', 'ß' => 'ss']);
        $text = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');

        return '' === $text ? 'demo' : $text;
    }

    private function upperFirst(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }
}

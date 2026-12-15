<?php

namespace Hgabka\NodeBundle\Form\DataTransformer;

use Hgabka\NodeBundle\Form\Type\URLChooserType;
use Hgabka\NodeBundle\Validation\URLValidator;
use Symfony\Component\Form\DataTransformerInterface;

/**
 * @implements DataTransformerInterface<null|string, array<string, mixed>>
 */
class URLChooserToLinkTransformer implements DataTransformerInterface
{
    use URLValidator;

    public function __construct(private readonly bool $improvedUrlChooser = false)
    {
    }

    public function transform(mixed $value): mixed
    {
        if (!$this->improvedUrlChooser) {
            return [
                'link_type' => $this->getLinkType($value),
                'link_url' => $value,
            ];
        }

        if (null === $value) {
            return [
                'link_type' => URLChooserType::INTERNAL,
                'link_url' => null,
            ];
        }

        $linkType = $this->getLinkType($value);

        return array_merge($this->getChoiceOption($linkType, $value), [
            'link_type' => $linkType,
            'link_url' => $value,
        ]);
    }

    public function reverseTransform(mixed $value): mixed
    {
        if (empty($value)) {
            return null;
        }

        if ($this->improvedUrlChooser && !empty($value['link_type'])) {
            switch ($value['link_type']) {
                case URLChooserType::INTERNAL:
                    return $value['link_url'] ?? null;
                case URLChooserType::EXTERNAL:
                    return $value['choice_external'] ?? null;
                case URLChooserType::EMAIL:
                    return $value['choice_email'] ?? null;
                case URLChooserType::PHONE:
                    $number = preg_replace('/[\s().\-]/', '', (string) ($value['choice_phone'] ?? ''));

                    return '' === $number ? null : 'tel:' . $number;
            }
        }

        return $value['link_url'] ?? null;
    }

    private function getLinkType(mixed $value): string
    {
        if ($this->isEmailAddress($value)) {
            return URLChooserType::EMAIL;
        }

        if ($this->improvedUrlChooser && is_string($value) && str_starts_with($value, 'tel:')) {
            return URLChooserType::PHONE;
        }

        if ($this->isInternalLink($value) || $this->isInternalMediaLink($value)) {
            return URLChooserType::INTERNAL;
        }

        return URLChooserType::EXTERNAL;
    }

    /**
     * @return array<string, mixed>
     */
    private function getChoiceOption(string $linkType, string $value): array
    {
        return match ($linkType) {
            URLChooserType::INTERNAL => ['choice_internal' => ['input' => $value]],
            URLChooserType::EXTERNAL => ['choice_external' => $value],
            URLChooserType::EMAIL => ['choice_email' => $value],
            URLChooserType::PHONE => ['choice_phone' => substr($value, 4)],
            default => [],
        };
    }
}

<?php

namespace Hgabka\NodeBundle\Twig;

use Hgabka\NodeBundle\Helper\URLHelper;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class UrlReplaceTwigExtension extends AbstractExtension
{
    public function __construct(private URLHelper $urlHelper)
    {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('replace_url', $this->replaceUrl(...)),
        ];
    }

    public function replaceUrl($text)
    {
        return $this->urlHelper->replaceUrl($text);
    }
}

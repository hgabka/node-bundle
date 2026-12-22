<?php

namespace Hgabka\NodeBundle\Twig;

use Doctrine\DBAL\Exception;
use Hgabka\NodeBundle\Helper\URLHelper;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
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

    /**
     * @throws Exception
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    public function replaceUrl(?string $text): ?string
    {
        return $this->urlHelper->replaceUrl($text);
    }
}

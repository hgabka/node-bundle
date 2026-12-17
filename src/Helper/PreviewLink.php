<?php

namespace Hgabka\NodeBundle\Helper;

use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Router\SlugRouter;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function count;

/**
 * The preview of a page shows unpublished content to whoever has the address, therefore it only opens with
 * a signed address that expires. The signature is the permission: the public site does not see the admin login.
 */
class PreviewLink
{
    public function __construct(
        private readonly UriSigner $uriSigner,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly HgabkaUtils $hgabkaUtils,
    ) {
    }

    /**
     * @param int      $lifetime seconds
     * @param null|int $version  a node version of the translation; null: the public one
     */
    public function generate(NodeTranslation $nodeTranslation, int $lifetime, ?int $version = null): string
    {
        $parameters = ['url' => $nodeTranslation->getUrl()];
        if (count($this->hgabkaUtils->getAvailableLocales()) > 1) {
            $parameters['_locale'] = $nodeTranslation->getLang();
        }
        if (null !== $version) {
            $parameters['version'] = $version;
        }

        $url = $this->urlGenerator->generate(SlugRouter::$SLUG_PREVIEW, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->uriSigner->sign($url, time() + $lifetime);
    }

    public function isValid(Request $request): bool
    {
        return $this->uriSigner->checkRequest($request);
    }
}

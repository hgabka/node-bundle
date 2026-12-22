<?php

namespace Hgabka\NodeBundle\Helper;

use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Router\SlugRouter;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use LogicException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function count;

/**
 * The preview of a page shows unpublished content to whoever has the address, therefore it only opens with
 * a signed address that expires. The signature is the permission: the public site does not see the admin login.
 */
readonly class PreviewLink
{
    public function __construct(
        private UriSigner $uriSigner,
        private UrlGeneratorInterface $urlGenerator,
        private HgabkaUtils $hgabkaUtils,
        private ?string $secret = null,
    ) {
    }

    /**
     * @param int      $lifetime seconds
     * @param null|int $version  a node version of the translation; null: the public one
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws ParameterNotFoundException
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

    /**
     * A token for the headless API ("?preview=<token>" on the page endpoint). Unlike the signed address it does not
     * depend on the host, so a frontend can pass it on to the API from anywhere. It opens one translation of
     * one page: the public version, or the node version it was made for.
     *
     * @param int      $lifetime seconds
     * @param null|int $version  a node version of the translation; null: the public one
     *
     * @throws LogicException
     */
    public function generateToken(NodeTranslation $nodeTranslation, int $lifetime, ?int $version = null): string
    {
        $payload = $nodeTranslation->getId() . '-' . ($version ?? 0) . '-' . (time() + $lifetime);

        return $payload . '-' . $this->sign($payload);
    }

    /**
     * @throws LogicException
     *
     * @return null|array{translation: int, version: null|int} null if the token is malformed, forged or expired
     */
    public function parseToken(string $token): ?array
    {
        $parts = explode('-', $token);
        if (4 !== count($parts) || !ctype_digit($parts[0]) || !ctype_digit($parts[1]) || !ctype_digit($parts[2])) {
            return null;
        }

        [$translation, $version, $expires, $signature] = $parts;
        if (!hash_equals($this->sign($translation . '-' . $version . '-' . $expires), $signature) || (int) $expires < time()) {
            return null;
        }

        return ['translation' => (int) $translation, 'version' => (int) $version ?: null];
    }

    /**
     * The address of a headless frontend that shows the preview. The template may contain {token}, {locale}
     * and {slug} (the path of the page, without a leading slash).
     *
     * @throws LogicException
     */
    public function generateFrontendUrl(string $template, NodeTranslation $nodeTranslation, int $lifetime, ?int $version = null): string
    {
        $slug = implode('/', array_map('rawurlencode', array_filter(explode('/', (string) $nodeTranslation->getUrl()), static fn (string $part): bool => '' !== $part)));

        return strtr($template, [
            '{token}' => $this->generateToken($nodeTranslation, $lifetime, $version),
            '{locale}' => rawurlencode((string) $nodeTranslation->getLang()),
            '{slug}' => $slug,
        ]);
    }

    public function isValid(Request $request): bool
    {
        return $this->uriSigner->checkRequest($request);
    }

    /**
     * @throws LogicException
     */
    private function sign(string $payload): string
    {
        if (null === $this->secret || '' === $this->secret) {
            throw new LogicException('The preview tokens need the secret of the application (kernel.secret).');
        }

        return hash_hmac('sha256', $payload, $this->secret);
    }
}

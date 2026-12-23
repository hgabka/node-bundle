<?php

namespace Hgabka\NodeBundle\Compare;

use Exception;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Helper\PreviewLink;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

use function is_object;

/**
 * The HTML of a version of a page, as its preview shows it: rendered by a sub request.
 */
readonly class VersionRenderer
{
    private const int LIFETIME = 60;

    public function __construct(
        private HttpKernelInterface $kernel,
        private PreviewLink $previewLink,
        private TokenStorageInterface $tokenStorage,
        private ?object $entrypointLookups = null,
    ) {
    }

    /**
     * @param Request $request the current request: the sub request is made with its cookies, server data and session
     *
     * @throws RuntimeException when the version can not be shown
     * @throws Exception        whatever the page throws
     */
    public function render(Request $request, NodeTranslation $translation, NodeVersion $version): string
    {
        $url = $this->previewLink->generate($translation, self::LIFETIME, $version->getId());
        $subRequest = Request::create($url, 'GET', [], $request->cookies->all(), [], $request->server->all());
        if ($request->hasSession()) {
            $subRequest->setSession($request->getSession());
        }

        // the firewall of the public site may set another user for the sub request
        $token = $this->tokenStorage->getToken();
        // Encore renders the tags of an entry only once in a request, the second version needs them too
        $lookup = null !== $this->entrypointLookups && method_exists($this->entrypointLookups, 'getEntrypointLookup')
            ? $this->entrypointLookups->getEntrypointLookup()
            : null;
        if (is_object($lookup) && method_exists($lookup, 'reset')) {
            $lookup->reset();
        }

        try {
            $response = $this->kernel->handle($subRequest, HttpKernelInterface::SUB_REQUEST, false);
        } finally {
            $this->tokenStorage->setToken($token);
        }

        $content = $response->getContent();
        if (!$response->isSuccessful() || false === $content || '' === $content) {
            throw new RuntimeException(sprintf('The version %d of the page can not be shown (HTTP %d).', $version->getId(), $response->getStatusCode()));
        }

        return $content;
    }
}

<?php

namespace Hgabka\NodeBundle\LinkCheck;

use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function in_array;

/**
 * Requests the addresses of other sites. Private network addresses are not requested.
 */
class ExternalLinkChecker
{
    /** the page is there, it only does not let us in */
    private const array ALLOWED = [401, 403, 405, 429, 999];

    private readonly ?HttpClientInterface $client;

    public function __construct(?HttpClientInterface $client = null)
    {
        $this->client = null !== $client && class_exists(NoPrivateNetworkHttpClient::class) ? new NoPrivateNetworkHttpClient($client) : $client;
    }

    public function isAvailable(): bool
    {
        return null !== $this->client;
    }

    public function check(string $url): ?LinkProblem
    {
        if (null === $this->client) {
            return null;
        }

        if (str_starts_with($url, '//')) {
            $url = 'https:' . $url;
        }

        try {
            $status = $this->request('HEAD', $url);
            // some servers do not answer HEAD properly
            if ($status >= 400) {
                $status = $this->request('GET', $url);
            }
        } catch (TransportExceptionInterface) {
            return LinkProblem::Unreachable;
        }

        return $status >= 400 && !in_array($status, self::ALLOWED, true) ? LinkProblem::HttpError : null;
    }

    /**
     * @throws TransportExceptionInterface
     */
    private function request(string $method, string $url): int
    {
        $response = $this->client?->request($method, $url, [
            'timeout' => 10,
            'max_duration' => 20,
            'headers' => ['User-Agent' => 'Mozilla/5.0 (compatible; link checker)'],
        ]);
        $status = $response?->getStatusCode() ?? 0;
        // the body is not needed
        $response?->cancel();

        return $status;
    }
}

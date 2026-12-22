<?php

namespace Hgabka\NodeBundle\Helper;

use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManager;
use Hgabka\NodeBundle\Validation\URLValidator;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\RouterInterface;

use function count;

use const PREG_SET_ORDER;

/**
 * A helper for replacing url's.
 */
class URLHelper
{
    use URLValidator;

    /** @var null|list<array<string, mixed>> */
    private ?array $nodeTranslationMap = null;

    /** @var null|list<array<string, mixed>> */
    private ?array $mediaMap = null;

    public function __construct(
        private EntityManager $em,
        private RouterInterface $router,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Replace a given text, according to the node translation id and the multidomain site id.
     *
     * @throws Exception
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    public function replaceUrl(?string $text): ?string
    {
        if (null === $text) {
            return null;
        }

        if ($this->isEmailAddress($text)) {
            $text = sprintf('%s:%s', 'mailto', $text);
        }

        if ($this->isInternalLink($text)) {
            preg_match_all("/\[(([a-z_A-Z]+):)?NT([0-9]+)\]/", $text, $matches, PREG_SET_ORDER);

            if (count($matches) > 0) {
                $map = $this->getNodeTranslationMap();
                foreach ($matches as $match) {
                    $nodeTranslationFound = false;
                    $fullTag = $match[0];
                    $nodeTranslationId = $match[3];

                    foreach ($map as $nodeTranslation) {
                        if ((int) $nodeTranslation['id'] === (int) $nodeTranslationId) {
                            $urlParams = ['url' => $nodeTranslation['url'], '_locale' => $nodeTranslation['lang']];
                            $nodeTranslationFound = true;
                            // Only add locale if multilingual site

                            $url = $this->router->generate('_slug', $urlParams);

                            $text = str_replace($fullTag, $url, $text);
                        }
                    }

                    if (!$nodeTranslationFound) {
                        $this->logger->error('No NodeTranslation found in the database when replacing url tag ' . $fullTag);
                    }
                }
            }
        }

        if ($this->isInternalMediaLink($text)) {
            preg_match_all("/\[(([a-z_A-Z]+):)?M([0-9]+)\]/", $text, $matches, PREG_SET_ORDER);

            if (count($matches) > 0) {
                $map = $this->getMediaMap();
                foreach ($matches as $match) {
                    $mediaFound = false;
                    $fullTag = $match[0];
                    $mediaId = $match[3];

                    foreach ($map as $mediaItem) {
                        if ((int) $mediaItem['id'] === (int) $mediaId) {
                            $mediaFound = true;
                            $text = str_replace($fullTag, $mediaItem['url'], $text);
                        }
                    }

                    if (!$mediaFound) {
                        $this->logger->error('No Media found in the database when replacing url tag ' . $fullTag);
                    }
                }
            }
        }

        return $text;
    }

    /**
     * Get a map of all node translations. Only called once for caching.
     *
     * @throws Exception
     *
     * @return list<array<string, mixed>>
     */
    private function getNodeTranslationMap(): array
    {
        if (null === $this->nodeTranslationMap) {
            $sql = 'SELECT id, url, lang FROM hg_node_node_translations';
            $stmt = $this->em->getConnection()->prepare($sql);
            $result = $stmt->executeQuery();
            $this->nodeTranslationMap = $result->fetchAllAssociative();
        }

        return $this->nodeTranslationMap;
    }

    /**
     * Get a map of all media items. Only called once for caching.
     *
     * @throws Exception
     *
     * @return list<array<string, mixed>>
     */
    private function getMediaMap(): array
    {
        if (null === $this->mediaMap) {
            $sql = 'SELECT id, url FROM hg_media_media';
            $stmt = $this->em->getConnection()->prepare($sql);
            $result = $stmt->executeQuery();
            $this->mediaMap = $result->fetchAllAssociative();
        }

        return $this->mediaMap;
    }
}

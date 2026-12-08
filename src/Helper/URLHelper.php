<?php

namespace Hgabka\NodeBundle\Helper;

use Doctrine\ORM\EntityManager;
use Hgabka\NodeBundle\Validation\URLValidator;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;

use function count;

use const PREG_SET_ORDER;

/**
 * A helper for replacing url's.
 */
class URLHelper
{
    use URLValidator;

    private ?array $nodeTranslationMap = null;

    private ?array $mediaMap = null;

    public function __construct(
        private EntityManager $em,
        private RouterInterface $router,
        private LoggerInterface $logger,
        private RequestStack $requestStack,
        private HgabkaUtils $hgabkaUtils,
    ) {
    }

    /**
     * Replace a given text, according to the node translation id and the multidomain site id.
     *
     * @param mixed $text
     */
    public function replaceUrl($text)
    {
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
                    $hostId = $match[2];
                    $hostConfig = null;
                    $hostBaseUrl = null;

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
     * @throws \Doctrine\DBAL\DBALException
     *
     * @return null|array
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
     * @throws \Doctrine\DBAL\DBALException
     *
     * @return null|array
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

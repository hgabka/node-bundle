<?php

namespace Hgabka\NodeBundle\DataCollector;

use Hgabka\NodeBundle\Entity\NodeTranslation;
use Symfony\Bundle\FrameworkBundle\DataCollector\AbstractDataCollector;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

use function is_object;

/**
 * Node panel of the Symfony web debug toolbar: the node of the shown page with a link to its edit screen.
 */
class NodeDataCollector extends AbstractDataCollector
{
    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    /**
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    public function collect(Request $request, Response $response, ?Throwable $exception = null): void
    {
        $this->data = [];

        // set by the slug router on the pages served from the node tree
        $nodeTranslation = $request->attributes->get('_nodeTranslation');
        if (!$nodeTranslation instanceof NodeTranslation) {
            return;
        }

        $node = $nodeTranslation->getNode();
        $entity = $request->attributes->get('_entity');
        $this->data = [
            'title' => $nodeTranslation->getTitle(),
            'nodeId' => $node->getId(),
            'translationId' => $nodeTranslation->getId(),
            'lang' => $nodeTranslation->getLang(),
            'online' => $nodeTranslation->isOnline(),
            'internalName' => $node->getInternalName(),
            'class' => is_object($entity) ? $entity::class : $node->getRefEntityName(),
            'editUrl' => $this->urlGenerator->generate('HgabkaNodeBundle_nodes_edit', [
                'id' => $node->getId(),
                'nodeLocale' => $nodeTranslation->getLang(),
            ]),
        ];
    }

    /**
     * @return array<string, mixed> empty when the request did not show a page of the node tree
     */
    public function getNode(): array
    {
        return (array) $this->data;
    }

    public function getName(): string
    {
        return 'hgabka_node';
    }

    public static function getTemplate(): ?string
    {
        return '@HgabkaNode/Toolbar/node.html.twig';
    }
}

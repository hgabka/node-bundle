<?php

namespace Hgabka\NodeBundle\AdminList\FilterType;

use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Search\NodeSearcher;
use Hgabka\UtilsBundle\AdminList\FilterType\ORM\AbstractORMFilterType;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PropertyAccess\Exception\AccessException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;

class NodeSearchFilterType extends AbstractORMFilterType
{
    protected ?NodeSearcher $nodeSearcher = null;

    /**
     * @param string $alias The alias
     */
    public function __construct(NodeSearcher $searcher, $alias = 'b')
    {
        $this->nodeSearcher = $searcher;
        $this->alias = $alias;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws BadRequestException
     */
    public function bindRequest(Request $request, array &$data, string $uniqueId): void
    {
        $data['comparator'] = $request->query->get('filter_comparator_' . $uniqueId);
        $data['value'] = $request->query->get('filter_value_' . $uniqueId);
    }

    /**
     * @param array<string, mixed> $data
     * @param string               $uniqueId The unique identifier
     *
     * @throws AccessException
     * @throws InvalidArgumentException
     * @throws UnexpectedTypeException
     * @throws ServiceCircularReferenceException
     */
    public function apply(array $data, string $uniqueId): void
    {
        if (empty($data['value'])) {
            return;
        }
        $res = $this->nodeSearcher->search(search: $data['value'], lang: false);
        $comparator = $data['comparator'] ?? 'contains';

        if (!empty($res)) {
            $ids = [];
            foreach ($res as $row) {
                $nt = $row['nodeTranslation'] ?? null;
                if ($nt instanceof NodeTranslation) {
                    $ids[] = $nt->getNode()->getId();
                }
            }

            if (!empty($ids)) {
                $ids = array_unique($ids);

                if ('contains' === $comparator) {
                    $this->queryBuilder->andWhere('n.id IN (:ids_' . $uniqueId . ')')->setParameter('ids_' . $uniqueId, $ids);
                } else {
                    $this->queryBuilder->andWhere('n.id NOT IN (:ids_' . $uniqueId . ')')->setParameter('ids_' . $uniqueId, $ids);
                }
            } else {
                if ('contains' === $comparator) {
                    $this->queryBuilder->andWhere('1=0');
                }
            }
        } else {
            if ('contains' === $comparator) {
                $this->queryBuilder->andWhere('1=0');
            }
        }
    }

    public function getTemplate(): string
    {
        return '@HgabkaNode/FilterType/nodeSearchFilter.html.twig';
    }
}

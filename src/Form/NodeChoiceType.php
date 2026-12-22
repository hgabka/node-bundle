<?php

namespace Hgabka\NodeBundle\Form;

use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Helper\NodeManager;
use Hgabka\NodeBundle\Repository\NodeRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

use function call_user_func;
use function is_callable;

class NodeChoiceType extends AbstractType
{
    public function __construct(private readonly RequestStack $requestStack, private readonly NodeManager $nodeManager)
    {
    }

    /**
     * @throws AccessException
     * @throws UndefinedOptionsException
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(
            [
                'page_class' => [],
                'locale' => null,
                'online' => true,
                'class' => Node::class,
                'choice_label' => 'nodeTranslations[0].title',
                'query_builder' => static function (NodeRepository $er) {
                    return $er->createQueryBuilder('n');
                },
                'root_node' => null,
            ]
        );

        $queryBuilderNormalizer = function (Options $options, $queryBuilder) {
            if (is_callable($queryBuilder)) {
                $queryBuilder = call_user_func($queryBuilder, $options['em']->getRepository($options['class']));
            }

            if (!empty($options['page_class'])) {
                $queryBuilder
                    ->select('n, nt')
                    ->innerJoin('n.nodeTranslations', 'nt')
                    ->innerJoin('nt.publicNodeVersion', 'nv')
                    ->andWhere('nt.online = :online')
                    ->andWhere('nt.lang = :lang')
                    ->andWhere('n.deleted != 1')
                    ->andWhere('n.refEntityName IN(:refEntityName)')
                    ->setParameter('lang', $options['locale'] ?: $this->getCurrentLocale())
                    ->setParameter('refEntityName', $options['page_class'])
                    ->setParameter('online', $options['online']);
            }

            if (!empty($options['root_node'])) {
                $node = $options['root_node'] instanceof Node ? $options['root_node'] : $this->nodeManager->getNodeByInternalName($options['root_node']);
                $alias = current($queryBuilder->getRootAliases());

                $queryBuilder
                    ->andWhere($alias . '.lft >= :left')
                    ->andWhere($alias . '.rgt <= :right')
                    ->setParameter('left', $node->getLeft())
                    ->setParameter('right', $node->getRight())
                ;
            }

            return $queryBuilder;
        };

        $resolver->setNormalizer('query_builder', $queryBuilderNormalizer);
        $resolver->setAllowedTypes('query_builder', ['null', 'callable', 'Doctrine\ORM\QueryBuilder']);
        $resolver->setAllowedTypes('root_node', ['null', 'string', Node::class]);
    }

    public function getParent(): string
    {
        return EntityType::class;
    }

    private function getCurrentLocale(): ?string
    {
        return $this->requestStack->getCurrentRequest()?->getLocale();
    }
}

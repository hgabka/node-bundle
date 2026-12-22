<?php

namespace Hgabka\NodeBundle\Form;

use Hgabka\NodeBundle\Entity\AbstractControllerAction;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * ControllerActionAdminType.
 */
class ControllerActionAdminType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('id', HiddenType::class);
        $builder->add('title', null, [
            'label' => 'hg_node.form.controller_action.title.label',
        ]);
    }

    /**
     * @throws AccessException
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AbstractControllerAction::class,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'controller_action';
    }
}

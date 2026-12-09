<?php

namespace Hgabka\NodeBundle\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The internal page selector of the improved URL chooser: the hidden input holds the link, the disabled text field
 * shows it; the page is chosen in the modal opened by the widget's button.
 */
class InternalURLSelectorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('input', HiddenType::class, [
            'label' => false,
        ]);
        $builder->add('url', TextType::class, [
            'label' => false,
            'disabled' => true,
            'mapped' => false,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'internal_url_selector';
    }
}

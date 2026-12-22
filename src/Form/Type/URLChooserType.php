<?php

namespace Hgabka\NodeBundle\Form\Type;

use Hgabka\NodeBundle\Form\DataTransformer\URLChooserToLinkTransformer;
use Hgabka\NodeBundle\Form\EventListener\URLChooserFormSubscriber;
use Hgabka\NodeBundle\Form\EventListener\URLChooserLinkTypeSubscriber;
use Hgabka\NodeBundle\Validator\Constraint\ValidExternalUrl;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Exception\InvalidArgumentException;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Constraints\When;

use function in_array;

/**
 * URLChooserType.
 */
class URLChooserType extends AbstractType
{
    public const string INTERNAL = 'internal';
    public const string EXTERNAL = 'external';
    public const string EMAIL = 'email';
    public const string PHONE = 'phone';
    /** a phone number: an optional leading +, digits, spaces, dots, hyphens and brackets */
    public const string PHONE_PATTERN = '/^\+?[0-9][0-9\s().\-]{2,}$/';

    /**
     * @param bool $improvedUrlChooser the improved chooser has one input per link type (internal, external, e-mail),
     *                                 and validates the external URL and the e-mail address
     */
    public function __construct(private readonly bool $improvedUrlChooser = false)
    {
    }

    /**
     * Builds the form.
     *
     * This method is called for each type in the hierarchy starting form the
     * top most type. Type extensions can further modify the form.
     *
     * @param FormBuilderInterface $builder The form builder
     *
     * @see FormTypeExtensionInterface::buildForm()
     *
     * @throws InvalidArgumentException
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choices = [
            'kuma_admin.pagepart.link.internal' => self::INTERNAL,
            'kuma_admin.pagepart.link.external' => self::EXTERNAL,
            'kuma_admin.pagepart.link.email' => self::EMAIL,
        ];
        if ($this->improvedUrlChooser) {
            // the classic chooser has no input for it
            $choices['hg_node.form.urlchooser_phone'] = self::PHONE;
        }

        if ($types = $options['link_types']) {
            foreach ($choices as $key => $choice) {
                if (!in_array($choice, $types, true)) {
                    unset($choices[$key]);
                }
            }
        }

        $builder->addViewTransformer(new URLChooserToLinkTransformer($this->improvedUrlChooser));

        if (!$this->improvedUrlChooser) {
            $builder->add('link_type', ChoiceType::class, [
                'required' => true,
                'mapped' => false,
                'attr' => [
                    'class' => 'js-change-link-type',
                ],
                'choices' => $choices,
            ]);

            $builder->get('link_type')->addEventSubscriber(new URLChooserLinkTypeSubscriber());

            $builder->addEventSubscriber(new URLChooserFormSubscriber());

            return;
        }

        $builder->add('link_url', HiddenType::class, [
            'required' => false,
        ]);
        $builder->add('link_type', URLTypeType::class, [
            'required' => true,
            'choices' => array_flip($choices),
            'attr' => [
                'class' => 'urlchooser-type',
            ],
        ]);
        $builder->add('choice_external', TextType::class, [
            'required' => false,
            'attr' => ['placeholder' => 'https://'],
            'constraints' => [
                new When($this->getLinkTypeExpression(self::EXTERNAL), [
                    new ValidExternalUrl(),
                ]),
            ],
            'error_bubbling' => true,
        ]);
        $builder->add('choice_email', EmailType::class, [
            'required' => false,
            'constraints' => [
                new When($this->getLinkTypeExpression(self::EMAIL), [
                    new Email(),
                ]),
            ],
            'error_bubbling' => true,
        ]);
        $builder->add('choice_phone', TextType::class, [
            'required' => false,
            'attr' => ['placeholder' => '+36 70 123 4567'],
            'constraints' => [
                new When($this->getLinkTypeExpression(self::PHONE), [
                    new Regex(pattern: self::PHONE_PATTERN, message: 'hg_node.validation.phone'),
                ]),
            ],
            'error_bubbling' => true,
        ]);
        $builder->add('choice_internal', InternalURLSelectorType::class);
    }

    /**
     * Sets the default options for this type.
     *
     * @param OptionsResolver $resolver the resolver for the options
     *
     * @throws AccessException
     * @throws UndefinedOptionsException
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'link_types' => [],
            'node_locale' => null,
            'error_bubbling' => false,
        ]);
        $resolver->setAllowedTypes('node_locale', ['null', 'string']);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['improved_url_chooser'] = $this->improvedUrlChooser;
        $view->vars['node_locale'] = $options['node_locale'];
    }

    public function getBlockPrefix(): string
    {
        return 'urlchooser';
    }

    private function getLinkTypeExpression(string $type): string
    {
        return 'this.getParent().get("link_type").getData() === "' . $type . '"';
    }
}

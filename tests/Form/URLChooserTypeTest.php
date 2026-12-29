<?php

namespace Hgabka\NodeBundle\Tests\Form;

use Hgabka\NodeBundle\Form\Type\InternalURLSelectorType;
use Hgabka\NodeBundle\Form\Type\URLChooserType;
use Hgabka\NodeBundle\Form\Type\URLTypeType;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Validator\Validation;

// the mock event dispatcher of Symfony's TypeTestCase has no expectations by design
/**
 * @coversNothing
 */
#[AllowMockObjectsWithoutExpectations]
class URLChooserTypeTest extends TypeTestCase
{
    public function testImprovedChooserHasAnInputForEveryLinkType(): void
    {
        $form = $this->factory->create(URLChooserType::class);

        $this->assertSame(
            ['link_url', 'link_type', 'choice_external', 'choice_email', 'choice_phone', 'choice_internal'],
            array_keys($form->all()),
        );
        $this->assertSame(URLTypeType::class, $form->get('link_type')->getConfig()->getType()->getInnerType()::class);
        $this->assertSame(InternalURLSelectorType::class, $form->get('choice_internal')->getConfig()->getType()->getInnerType()::class);
        $this->assertTrue($form->createView()->vars['improved_url_chooser']);
    }

    public function testTheLinkTypesAreOfferedAsValueToLabelChoices(): void
    {
        $choices = $this->factory->create(URLChooserType::class)->createView()['link_type']->vars['choices'];

        $this->assertSame([
            'internal' => 'kuma_admin.pagepart.link.internal',
            'external' => 'kuma_admin.pagepart.link.external',
            'email' => 'kuma_admin.pagepart.link.email',
            'phone' => 'hg_node.form.urlchooser_phone',
        ], $choices);
    }

    public function testTheLinkTypesCanBeRestricted(): void
    {
        $choices = $this->factory->create(URLChooserType::class, null, ['link_types' => ['external', 'email']])->createView()['link_type']->vars['choices'];

        $this->assertSame(['external', 'email'], array_keys($choices));
    }

    public function testAnExistingLinkFillsTheInputOfItsType(): void
    {
        $form = $this->factory->create(URLChooserType::class, 'https://example.com');

        $this->assertSame('external', $form->get('link_type')->getData());
        $this->assertSame('https://example.com', $form->get('choice_external')->getData());
    }

    public function testTheValueComesFromTheInputOfTheChosenType(): void
    {
        $form = $this->factory->create(URLChooserType::class);
        $form->submit($this->submission('external', ['choice_external' => 'https://example.com', 'choice_email' => 'ignored@example.com']));

        $this->assertTrue($form->isSynchronized());
        $this->assertTrue($form->isValid());
        $this->assertSame('https://example.com', $form->getData());
    }

    public function testAnInvalidExternalUrlIsReportedOnTheChooser(): void
    {
        $form = $this->factory->create(URLChooserType::class);
        $form->submit($this->submission('external', ['choice_external' => 'not a url']));

        $this->assertFalse($form->isValid());
        $this->assertCount(1, $form->getErrors(true));
    }

    public function testAnInvalidEmailIsReported(): void
    {
        $form = $this->factory->create(URLChooserType::class);
        $form->submit($this->submission('email', ['choice_email' => 'nope']));

        $this->assertFalse($form->isValid());
    }

    public function testTheInputsOfTheOtherTypesAreNotValidated(): void
    {
        $form = $this->factory->create(URLChooserType::class);
        $form->submit($this->submission('internal', ['link_url' => '[NT3]', 'choice_external' => 'garbage', 'choice_email' => 'garbage']));

        $this->assertTrue($form->isValid());
        $this->assertSame('[NT3]', $form->getData());
    }

    public function testAnExistingPhoneLinkFillsThePhoneInput(): void
    {
        $form = $this->factory->create(URLChooserType::class, 'tel:+36702781506');

        $this->assertSame('phone', $form->get('link_type')->getData());
        $this->assertSame('+36702781506', $form->get('choice_phone')->getData());
    }

    public function testThePhoneNumberIsStoredAsACleanTelLink(): void
    {
        $form = $this->factory->create(URLChooserType::class);
        $form->submit($this->submission('phone', ['choice_phone' => '+36 (70) 278-1506', 'choice_external' => 'ignored']));

        $this->assertTrue($form->isValid());
        $this->assertSame('tel:+36702781506', $form->getData());
    }

    public function testAnInvalidPhoneNumberIsReported(): void
    {
        $form = $this->factory->create(URLChooserType::class);
        $form->submit($this->submission('phone', ['choice_phone' => 'call me']));

        $this->assertFalse($form->isValid());
    }

    public function testAnEmptyPhoneInputGivesNoLink(): void
    {
        $form = $this->factory->create(URLChooserType::class);
        $form->submit($this->submission('phone'));

        $this->assertTrue($form->isValid());
        $this->assertNull($form->getData());
    }

    protected function getExtensions(): array
    {
        return [
            new PreloadedExtension([new URLChooserType(true)], []),
            new ValidatorExtension(Validation::createValidator()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function submission(string $type, array $overrides = []): array
    {
        return $overrides + [
            'link_type' => $type,
            'link_url' => '',
            'choice_external' => '',
            'choice_email' => '',
            'choice_phone' => '',
            'choice_internal' => ['input' => ''],
        ];
    }
}

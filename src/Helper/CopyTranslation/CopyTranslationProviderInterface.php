<?php

namespace Hgabka\NodeBundle\Helper\CopyTranslation;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Offers a way to translate the content while a page is copied from another language (e.g. a machine translation).
 * The admin shows every option next to the plain copy; the chosen key goes to the copy actions as the "translate"
 * request parameter, and the one who offered it translates the copy in a listener of the copy events
 * (Events::COPY_PAGE_TRANSLATION and Events::RECOPY_PAGE_TRANSLATION). Implementations are registered by
 * autoconfiguration.
 */
#[AutoconfigureTag('hgabka_node.copy_translation_provider')]
interface CopyTranslationProviderInterface
{
    /**
     * @return array<string, string> the label of the option by its key
     */
    public function getOptions(): array;
}

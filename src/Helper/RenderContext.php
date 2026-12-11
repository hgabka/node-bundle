<?php

namespace Hgabka\NodeBundle\Helper;

use ArrayObject;

/**
 * A context for rendering pages through service methods.
 *
 * @extends ArrayObject<string, mixed>
 */
class RenderContext extends ArrayObject
{
    private ?string $view = null;

    /**
     * Get view.
     */
    public function getView(): ?string
    {
        return $this->view;
    }

    /**
     * Set view.
     */
    public function setView(?string $view): void
    {
        $this->view = $view;
    }
}

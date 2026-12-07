<?php

namespace Hgabka\NodeBundle\Helper;

/**
 * A context for rendering pages through service methods.
 */
class RenderContext extends \ArrayObject
{
    /**
     * @var string
     */
    private $view;

    /**
     * Get view.
     *
     * @return string|null
     */
    public function getView(): ?string
    {
        return $this->view;
    }

    /**
     * Set view.
     *
     * @param string $view
     */
    public function setView(?string $view): void
    {
        $this->view = $view;
    }
}

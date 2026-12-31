<?php

namespace Source\Core;

use MovesCode\View\Engine;
use MovesCode\View\Theme;

/**
 * ERP | Class View
 *
 * @author Djalma Martins da Cunha
 * @package Source\Core
 */
class View
{
    /** @var Engine */
    private $engine;

    /**
     * View constructor.
     * @param string|array $path uma pasta, ou várias, da mais específica para a padrão
     * @param string $ext
     */
    public function __construct(string|array $path = CONF_VIEW_PATH, string $ext = CONF_VIEW_EXT)
    {
        $this->engine = is_array($path) ? Engine::fromTheme(Theme::hierarchy(...$path), $ext) : new Engine($path, $ext);
    }

    /**
     * @param string $name
     * @param string $path
     * @return View
     */
    public function path(string $name, string $path): View
    {
        $this->engine->addFolder($name, $path);
        return $this;
    }

    /**
     * @param string $templateName
     * @param array $data
     * @return string
     */
    public function render(string $templateName, array $data): string
    {
        $this->engine->addData($data);
        return $this->engine->render($templateName);
    }

    /**
     * @return Engine
     */
    public function engine(): Engine
    {
        return $this->engine();
    }
}
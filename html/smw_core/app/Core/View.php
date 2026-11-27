<?php
declare(strict_types=1);

namespace SMW\Core;

use RuntimeException;

final class View
{
    public function __construct(
        private readonly string $viewsPath,
        private readonly Config $config
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], string $layout = 'layouts/main'): string
    {
        $templateFile = $this->resolveViewFile($template);
        $content = $this->evaluateFile($templateFile, array_merge($data, [
            'config' => $this->config,
            'view' => $this,
        ]));

        if ($layout === '') {
            return $content;
        }

        $layoutFile = $this->resolveViewFile($layout);
        return $this->evaluateFile($layoutFile, array_merge($data, [
            'config' => $this->config,
            'view' => $this,
            'content' => $content,
        ]));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function component(string $component, array $data = []): string
    {
        $file = $this->resolveViewFile('components/' . ltrim($component, '/'));
        return $this->evaluateFile($file, array_merge($data, [
            'config' => $this->config,
            'view' => $this,
        ]));
    }

    private function resolveViewFile(string $name): string
    {
        $clean = ltrim(str_replace(['..', '\\'], ['', '/'], $name), '/');
        if (!str_ends_with($clean, '.php')) {
            $clean .= '.php';
        }

        $fullPath = rtrim($this->viewsPath, '/') . '/' . $clean;
        if (!is_file($fullPath)) {
            throw new RuntimeException("No se ha encontrado la plantilla: {$clean}");
        }

        return $fullPath;
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function evaluateFile(string $filePath, array $vars): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            require $filePath;
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            throw $e;
        }
    }
}

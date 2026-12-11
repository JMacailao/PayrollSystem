<?php
declare(strict_types=1);

namespace Payroll;

final class View
{
    private static string $csrfToken = '';
    private static array $shared = [];
    private static ?string $templateDir = null;

    /** Override the template directory (tests); null restores templates/. */
    public static function setTemplateDir(?string $dir): void
    {
        self::$templateDir = $dir;
    }

    /** Render a template without the layout. */
    public static function renderPartial(string $template, array $vars = []): string
    {
        return self::include($template, array_merge(self::$shared, $vars));
    }

    public static function configure(string $csrfToken, array $shared): void
    {
        self::$csrfToken = $csrfToken;
        self::$shared = $shared;
    }

    public static function csrfToken(): string
    {
        return self::$csrfToken;
    }

    /** Render templates/<name>.php inside templates/layout.php. */
    public static function render(string $template, array $vars = []): string
    {
        $vars = array_merge(self::$shared, $vars);
        $content = self::include($template, $vars);

        return self::include('layout', $vars + ['content' => $content]);
    }

    private static function include(string $template, array $vars): string
    {
        $file = (self::$templateDir ?? dirname(__DIR__) . '/templates') . '/' . $template . '.php';
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $t) {
            ob_end_clean();
            throw $t;
        }

        return (string) ob_get_clean();
    }
}

<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit;

use Payroll\View;
use PHPUnit\Framework\TestCase;

final class TemplateStrictTypesTest extends TestCase
{
    public function test_every_template_declares_strict_types_first(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/templates/*.php');
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $this->assertStringStartsWith('<?php declare(strict_types=1);', (string) file_get_contents($file), basename($file));
        }
    }

    public function test_templates_run_in_strict_mode_so_float_money_is_rejected(): void
    {
        View::setTemplateDir(dirname(__DIR__) . '/templates');
        try {
            $this->expectException(\TypeError::class);
            View::renderPartial('float_peso');
        } finally {
            View::setTemplateDir(null);
        }
    }
}

<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use Payroll\Http\NativeSession;
use Payroll\Http\Response;
use Payroll\Tests\AppTestCase;

/** I4: hardening and configuration. */
final class HardeningTest extends AppTestCase
{
    private const SECURITY = [
        'X-Frame-Options' => 'DENY',
        'Content-Security-Policy' => "frame-ancestors 'none'",
        'X-Content-Type-Options' => 'nosniff',
    ];

    private function assertSecurityHeaders(Response $r, string $what): void
    {
        foreach (self::SECURITY as $name => $value) {
            $this->assertSame($value, $r->headers[$name] ?? null, "$what: $name");
        }
    }

    public function test_every_response_carries_security_headers(): void
    {
        $this->assertSecurityHeaders($this->get('/login'), 'public page');
        $this->assertSecurityHeaders($this->get('/'), 'redirect to login');
        $this->assertSecurityHeaders($this->get('/no-such-page'), '404');
        $this->assertSecurityHeaders($this->post('/login', ['_csrf' => 'bad']), '419');
        $this->login();
        $this->assertSecurityHeaders($this->get('/'), 'logged-in page');
        $this->assertSame('text/html; charset=utf-8', $this->get('/')->headers['Content-Type']);

        $this->pdo->exec('DROP TABLE employees');
        $log = tempnam(sys_get_temp_dir(), 'errlog');
        $old = ini_set('error_log', $log);
        try {
            $r = $this->get('/employees');
        } finally {
            ini_set('error_log', $old === false ? '' : $old);
            unlink($log);
        }
        $this->assertSame(500, $r->status);
        $this->assertSecurityHeaders($r, '500');
    }

    public function test_csv_download_carries_security_headers(): void
    {
        $this->login();
        $this->post('/payroll', ['start' => '2026-03-01']);
        $id = (int) $this->pdo->query('SELECT id FROM pay_periods')->fetchColumn();
        $r = $this->get("/payroll/$id/register.csv");
        $this->assertSame('text/csv; charset=utf-8', $r->headers['Content-Type']);
        $this->assertSecurityHeaders($r, 'csv');
    }

    public function test_front_controller_hides_errors_and_logs_them(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/public/index.php');
        $this->assertStringContainsString("ini_set('display_errors', '0');", $src);
        $this->assertStringContainsString("ini_set('log_errors', '1');", $src);
        $this->assertLessThan(strpos($src, 'new App('), strpos($src, "ini_set('display_errors', '0');"));
    }

    public function test_session_cookie_is_secure_on_https_only(): void
    {
        $this->assertTrue(NativeSession::options(['HTTPS' => 'on'])['cookie_secure']);
        $this->assertTrue(NativeSession::options(['HTTPS' => '1'])['cookie_secure']);
        $this->assertFalse(NativeSession::options(['HTTPS' => 'off'])['cookie_secure']);
        $this->assertFalse(NativeSession::options(['HTTPS' => 'OFF'])['cookie_secure']);
        $this->assertFalse(NativeSession::options(['HTTPS' => ''])['cookie_secure']);
        $this->assertFalse(NativeSession::options([])['cookie_secure']);
        $o = NativeSession::options([]);
        $this->assertTrue($o['cookie_httponly']);
        $this->assertSame('Lax', $o['cookie_samesite']);
        $this->assertTrue($o['use_strict_mode']);
    }

    public function test_unused_daily_rate_factor_config_is_gone(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        $this->assertArrayNotHasKey('daily_rate_factor', $config);
        $this->assertSame(['db_dsn', 'db_user', 'db_pass', 'company_name', 'timezone'], array_keys($config));
        $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');
        $this->assertStringNotContainsString('DAILY_RATE_FACTOR', $readme);
    }

    public function test_readme_has_mysql_charset_and_payroll_walkthrough(): void
    {
        $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');
        foreach ([
            'CREATE DATABASE payroll CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;',
            '## Running payroll',
            'Rates', 'Holidays', 'Compute all', 'Finalize', 'Print all payslips', 'Download register',
            '13th-month run', 'December 16–31', 'DRAFT',
        ] as $needle) {
            $this->assertStringContainsString($needle, $readme, $needle);
        }
    }
}

<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use Payroll\Tests\AppTestCase;

final class AuthTest extends AppTestCase
{
    public function test_guest_is_redirected_to_login(): void
    {
        $res = $this->get('/');
        $this->assertSame(302, $res->status);
        $this->assertSame('/login', $res->headers['Location']);
    }

    public function test_wrong_password_shows_error(): void
    {
        $this->createUser('admin', 'secret123');
        $res = $this->post('/login', ['username' => 'admin', 'password' => 'nope']);
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('Invalid', $res->body);
    }

    public function test_right_password_logs_in(): void
    {
        $this->createUser('admin', 'secret123');
        $res = $this->post('/login', ['username' => 'admin', 'password' => 'secret123']);
        $this->assertSame(302, $res->status);
        $this->assertSame('/', $res->headers['Location']);
        $home = $this->get('/');
        $this->assertSame(200, $home->status);
        $this->assertStringContainsString('admin', $home->body);
    }

    public function test_post_without_csrf_token_is_419(): void
    {
        $this->createUser('admin', 'secret123');
        $res = $this->app->handle(new \Payroll\Http\Request('POST', '/login', [], ['username' => 'admin', 'password' => 'secret123']));
        $this->assertSame(419, $res->status);
    }

    public function test_logout(): void
    {
        $this->login();
        $this->assertSame(200, $this->get('/')->status);
        $res = $this->get('/logout');
        $this->assertSame(302, $res->status);
        $this->assertSame(302, $this->get('/')->status);
    }

    public function test_session_id_regenerated_on_login(): void
    {
        $this->createUser('admin', 'secret123');
        $before = $this->session->id();
        $this->post('/login', ['username' => 'admin', 'password' => 'secret123']);
        $this->assertNotSame($before, $this->session->id());
    }

    public function test_output_is_escaped(): void
    {
        $this->createUser('<b>x</b>', 'secret123');
        $this->post('/login', ['username' => '<b>x</b>', 'password' => 'secret123']);
        $body = $this->get('/')->body;
        $this->assertStringNotContainsString('<b>x</b>', $body);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $body);
    }

    public function test_second_app_instance_shares_injected_pdo(): void
    {
        $this->createUser('admin', 'secret123');
        $app2 = $this->newApp(new \Payroll\Http\ArraySession());
        $this->assertSame($this->pdo, $app2->pdo());
    }

    public function test_unhandled_exception_returns_generic_500_without_details(): void
    {
        $this->createUser('admin', 'secret123');
        $this->pdo->exec('DROP TABLE users');
        $log = tempnam(sys_get_temp_dir(), 'errlog');
        $old = ini_set('error_log', $log);
        try {
            $res = $this->post('/login', ['username' => 'admin', 'password' => 'secret123']);
        } finally {
            ini_set('error_log', $old === false ? '' : $old);
        }
        $this->assertSame(500, $res->status);
        $this->assertStringNotContainsString('users', $res->body);
        $this->assertStringNotContainsString('SQLSTATE', $res->body);
        $this->assertStringContainsString('SQLSTATE', (string) file_get_contents($log));
        unlink($log);
    }
}

<?php
declare(strict_types=1);

namespace Payroll\Tests;

use PDO;
use Payroll\App;
use Payroll\Auth\Auth;
use Payroll\Db\Database;
use Payroll\Db\Migrator;
use Payroll\Http\ArraySession;
use Payroll\Http\Csrf;
use Payroll\Http\Request;
use Payroll\Http\Response;
use PHPUnit\Framework\TestCase;

abstract class AppTestCase extends TestCase
{
    protected array $config;
    protected PDO $pdo;
    protected ArraySession $session;
    protected App $app;

    protected function setUp(): void
    {
        $this->config = [
            'db_dsn' => 'sqlite::memory:',
            'db_user' => '',
            'db_pass' => '',
            'daily_rate_factor' => 261,
            'company_name' => 'Test Hospital',
            'timezone' => 'Asia/Manila',
        ];
        $this->pdo = Database::connect($this->config);
        Migrator::migrate($this->pdo);
        $this->session = new ArraySession();
        $this->app = new App($this->config, $this->pdo, $this->session);
    }

    /** A second App sharing the same PDO (and optionally a fresh session). */
    protected function newApp(?ArraySession $session = null): App
    {
        return new App($this->config, $this->pdo, $session ?? $this->session);
    }

    protected function createUser(string $username = 'admin', string $password = 'secret123'): void
    {
        (new Auth($this->pdo, $this->session))->register($username, $password);
    }

    protected function login(string $username = 'admin', string $password = 'secret123'): void
    {
        $exists = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
        $exists->execute([$username]);
        if ((int) $exists->fetchColumn() === 0) {
            $this->createUser($username, $password);
        }
        $res = $this->post('/login', ['username' => $username, 'password' => $password]);
        $this->assertSame(302, $res->status, 'login() failed');
    }

    protected function get(string $path): Response
    {
        $query = [];
        $qs = parse_url($path, PHP_URL_QUERY);
        if (is_string($qs)) {
            parse_str($qs, $query);
        }

        return $this->app->handle(new Request('GET', (string) parse_url($path, PHP_URL_PATH), $query));
    }

    protected function post(string $path, array $data = []): Response
    {
        $data[Csrf::FIELD] ??= (new Csrf($this->session))->token();

        return $this->app->handle(new Request('POST', $path, [], $data));
    }
}

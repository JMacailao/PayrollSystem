<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit\Http;

use Payroll\Http\Request;
use Payroll\Http\Response;
use Payroll\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function test_matches_path_parameters(): void
    {
        $router = new Router();
        $router->get('/employees/{id}', fn (Request $r, array $p) => Response::html('id=' . $p['id']));
        $res = $router->dispatch(new Request('GET', '/employees/7'));
        $this->assertSame(200, $res->status);
        $this->assertSame('id=7', $res->body);
    }

    public function test_unknown_path_is_404(): void
    {
        $router = new Router();
        $router->get('/a', fn () => Response::html('a'));
        $this->assertSame(404, $router->dispatch(new Request('GET', '/b'))->status);
    }

    public function test_wrong_method_is_405(): void
    {
        $router = new Router();
        $router->get('/a', fn () => Response::html('a'));
        $this->assertSame(405, $router->dispatch(new Request('POST', '/a'))->status);
    }

    public function test_route_publicness_is_exposed(): void
    {
        $router = new Router();
        $router->get('/p', fn () => Response::html(''), true);
        $router->get('/q', fn () => Response::html(''));
        $this->assertTrue($router->match(new Request('GET', '/p'))['public']);
        $this->assertFalse($router->match(new Request('GET', '/q'))['public']);
    }
}

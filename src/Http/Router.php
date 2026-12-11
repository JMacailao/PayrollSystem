<?php
declare(strict_types=1);

namespace Payroll\Http;

final class Router
{
    /** @var list<array{method:string,regex:string,handler:callable,public:bool}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler, bool $public = false): void
    {
        $this->add('GET', $pattern, $handler, $public);
    }

    public function post(string $pattern, callable $handler, bool $public = false): void
    {
        $this->add('POST', $pattern, $handler, $public);
    }

    /**
     * @return array{handler:callable,params:array<string,string>,public:bool}|int the matched route, or 404/405
     */
    public function match(Request $request): array|int
    {
        $pathMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $request->method) {
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

            return ['handler' => $route['handler'], 'params' => $params, 'public' => $route['public']];
        }

        return $pathMatched ? 405 : 404;
    }

    public function dispatch(Request $request): Response
    {
        $m = $this->match($request);
        if (is_int($m)) {
            return Response::html($m === 405 ? 'Method Not Allowed' : 'Not Found', $m);
        }

        return ($m['handler'])($request, $m['params']);
    }

    private function add(string $method, string $pattern, callable $handler, bool $public): void
    {
        $regex = '#^' . preg_replace('/\\\\\{(\w+)\\\\\}/', '(?P<$1>[^/]+)', preg_quote($pattern, '#')) . '$#';
        $this->routes[] = ['method' => $method, 'regex' => $regex, 'handler' => $handler, 'public' => $public];
    }
}

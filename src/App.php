<?php
declare(strict_types=1);

namespace Payroll;

use PDO;
use Payroll\Auth\Auth;
use Payroll\Controller\AllowanceController;
use Payroll\Controller\EmployeeController;
use Payroll\Controller\HolidayController;
use Payroll\Controller\OutputController;
use Payroll\Controller\LoanController;
use Payroll\Controller\PayrollController;
use Payroll\Controller\RatesController;
use Payroll\Controller\ThirteenthController;
use Payroll\Db\Database;
use Payroll\Http\Csrf;
use Payroll\Http\NativeSession;
use Payroll\Http\Request;
use Payroll\Http\Response;
use Payroll\Http\Router;
use Payroll\Http\Session;
use Payroll\Repo\AllowanceRepo;
use Payroll\Repo\EmployeeRepo;
use Payroll\Repo\HolidayRepo;
use Payroll\Repo\LoanRepo;
use Payroll\Repo\SettingsRepo;

final class App
{
    private readonly PDO $pdo;
    private readonly Session $session;
    private readonly Csrf $csrf;
    private readonly Auth $auth;
    private readonly Router $router;

    public function __construct(private readonly array $config, ?PDO $pdo = null, ?Session $session = null)
    {
        date_default_timezone_set($config['timezone'] ?? 'Asia/Manila');
        $this->pdo = $pdo ?? Database::connect($config);
        $this->session = $session ?? new NativeSession();
        $this->csrf = new Csrf($this->session);
        $this->auth = new Auth($this->pdo, $this->session);
        $this->router = new Router();
        $this->routes($this->router);
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function config(): array
    {
        return $this->config;
    }

    /** Sent with every response: no framing (clickjacking) and no MIME sniffing. */
    private const SECURITY_HEADERS = [
        'X-Frame-Options' => 'DENY',
        'Content-Security-Policy' => "frame-ancestors 'none'",
        'X-Content-Type-Options' => 'nosniff',
    ];

    public function handle(Request $request): Response
    {
        try {
            $response = $this->dispatch($request);
        } catch (\Throwable $t) {
            error_log(sprintf('Unhandled %s: %s in %s:%d', $t::class, $t->getMessage(), $t->getFile(), $t->getLine()));

            $response = Response::html('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Error</title></head>'
                . '<body><h1>Something went wrong</h1><p>The request could not be completed.</p></body></html>', 500);
        }

        return $response->withHeaders(self::SECURITY_HEADERS);
    }

    private function dispatch(Request $request): Response
    {
        $match = $this->router->match($request);
        if (is_int($match)) {
            return Response::html($match === 405 ? 'Method Not Allowed' : 'Not Found', $match);
        }

        if ($request->method === 'POST' && !$this->csrf->valid($request->body[Csrf::FIELD] ?? null)) {
            return Response::html('Invalid or missing CSRF token.', 419);
        }

        $user = $this->auth->user();
        if (!$match['public'] && $user === null) {
            return Response::redirect('/login');
        }

        View::configure($this->csrf->token(), ['user' => $user, 'company' => $this->config['company_name'] ?? 'Hospital']);

        return ($match['handler'])($request, $match['params']);
    }

    /**
     * Register every route here, grouped by module. Later tasks add their
     * routes under their own comment heading.
     */
    private function routes(Router $r): void
    {
        // --- Auth & home ---
        $r->get('/login', fn () => Response::html(View::render('login', ['title' => 'Log in'])), true);
        $r->post('/login', function (Request $req): Response {
            $username = (string) ($req->body['username'] ?? '');
            if ($this->auth->attempt($username, (string) ($req->body['password'] ?? ''))) {
                return Response::redirect('/');
            }

            return Response::html(View::render('login', [
                'title' => 'Log in',
                'error' => 'Invalid username or password.',
                'username' => $username,
            ]));
        }, true);
        $r->get('/logout', function (): Response {
            $this->auth->logout();

            return Response::redirect('/login');
        });
        $r->get('/', fn () => Response::html(View::render('home', ['title' => 'Home'])));

        // --- Employees & allowances ---
        $emp = new EmployeeController(new EmployeeRepo($this->pdo), new AllowanceRepo($this->pdo), new LoanRepo($this->pdo));
        $r->get('/employees', [$emp, 'index']);
        $r->get('/employees/new', [$emp, 'create']);
        $r->post('/employees/new', [$emp, 'store']);
        $r->get('/employees/{id}', [$emp, 'show']);
        $r->get('/employees/{id}/edit', [$emp, 'edit']);
        $r->post('/employees/{id}/edit', [$emp, 'update']);
        $r->post('/employees/{id}/allowances', [$emp, 'attachAllowance']);
        $r->post('/employee-allowances/{id}/toggle', [$emp, 'toggleAllowance']);
        $alw = new AllowanceController(new AllowanceRepo($this->pdo));
        $r->get('/allowance-types', [$alw, 'index']);
        $r->get('/allowance-types/new', [$alw, 'create']);
        $r->post('/allowance-types/new', [$alw, 'store']);
        $r->get('/allowance-types/{id}/edit', [$alw, 'edit']);
        $r->post('/allowance-types/{id}/edit', [$alw, 'update']);

        // --- Holidays & loans ---
        $hol = new HolidayController(new HolidayRepo($this->pdo));
        $r->get('/holidays', [$hol, 'index']);
        $r->post('/holidays', [$hol, 'store']);
        $r->post('/holidays/{id}/delete', [$hol, 'delete']);
        $loan = new LoanController(new LoanRepo($this->pdo), new EmployeeRepo($this->pdo), $emp);
        $r->post('/employees/{id}/loans', [$loan, 'store']);
        $r->get('/loans/{id}/edit', [$loan, 'edit']);
        $r->post('/loans/{id}/edit', [$loan, 'update']);
        $r->post('/loans/{id}/close', [$loan, 'close']);

        // --- Rates ---
        $rates = new RatesController(new SettingsRepo($this->pdo), fn (): int => (int) $this->auth->user()['id']);
        $r->get('/rates', [$rates, 'edit']);
        $r->post('/rates', [$rates, 'update']);

        // --- Payroll ---
        $pay = new PayrollController($this->pdo, fn (): int => (int) $this->auth->user()['id']);
        $r->get('/payroll', [$pay, 'index']);
        $r->post('/payroll', [$pay, 'create']);
        $r->get('/payroll/entries/{id}', [$pay, 'entry']);
        $r->post('/payroll/entries/{id}', [$pay, 'saveEntry']);
        $r->get('/payroll/{id}', [$pay, 'show']);
        $r->post('/payroll/{id}/compute', [$pay, 'compute']);
        $r->post('/payroll/{id}/finalize', [$pay, 'finalize']);
        $r->post('/payroll/{id}/employees', [$pay, 'addEmployee']);
        $r->post('/payroll/{id}/delete', [$pay, 'deletePeriod']);
        $r->post('/payroll/entries/{id}/remove', [$pay, 'removeEntry']);

        // --- Payslips and register ---
        $out = new OutputController($this->pdo);
        $r->get('/payslips/{entryId}', [$out, 'single']);
        $r->get('/payroll/{id}/payslips', [$out, 'batch']);
        $r->get('/payroll/{id}/register.csv', [$out, 'register']);

        // --- 13th month ---
        $thirteenth = new ThirteenthController($this->pdo, fn (): int => (int) $this->auth->user()['id']);
        $r->post('/thirteenth', [$thirteenth, 'create']);
        $r->get('/thirteenth/{year}', [$thirteenth, 'show']);
        $r->post('/thirteenth/{id}/finalize', [$thirteenth, 'finalize']);
        $r->get('/thirteenth/{id}/csv', [$thirteenth, 'csv']);
        $r->get('/thirteenth/{id}/slips', [$thirteenth, 'slips']);
    }
}

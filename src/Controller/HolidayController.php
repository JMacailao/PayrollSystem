<?php
declare(strict_types=1);

namespace Payroll\Controller;

use Payroll\Http\Request;
use Payroll\Http\Response;
use Payroll\Repo\HolidayRepo;
use Payroll\View;

final class HolidayController
{
    public function __construct(private readonly HolidayRepo $holidays)
    {
    }

    public function index(Request $req): Response
    {
        return $this->page((string) ($req->query['year'] ?? ''), [], [], 200);
    }

    public function store(Request $req): Response
    {
        [$data, $errors] = $this->validate($req->body);
        if ($errors) {
            return $this->page(substr((string) ($req->body['date'] ?? ''), 0, 4), $req->body, $errors, 422);
        }
        $this->holidays->create($data);

        return Response::redirect('/holidays?year=' . substr($data['date'], 0, 4));
    }

    public function delete(Request $req, array $p): Response
    {
        $this->holidays->delete((int) $p['id']);

        return Response::redirect('/holidays');
    }

    private function page(string $yearIn, array $old, array $errors, int $status): Response
    {
        $year = preg_match('/^\d{4}$/', $yearIn) ? (int) $yearIn : (int) date('Y');

        return Response::html(View::render('holidays/index', [
            'title' => 'Holidays', 'year' => $year, 'holidays' => $this->holidays->all($year),
            'old' => $old, 'errors' => $errors,
        ]), $status);
    }

    /** @return array{0:array,1:list<string>} */
    private function validate(array $in): array
    {
        $errors = [];
        $date = trim((string) ($in['date'] ?? ''));
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($d === false || $d->format('Y-m-d') !== $date) {
            $errors[] = 'Date must be a valid date (YYYY-MM-DD).';
        } elseif ($this->holidays->findByDate($date) !== null) {
            $errors[] = 'A holiday already exists on this date.';
        }
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            $errors[] = 'Name is required.';
        }
        $type = (string) ($in['type'] ?? '');
        if (!in_array($type, HolidayRepo::TYPES, true)) {
            $errors[] = 'Type must be regular or special.';
        }

        return [['date' => $date, 'name' => $name, 'type' => $type], $errors];
    }
}

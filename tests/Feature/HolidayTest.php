<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use DateTimeImmutable;
use Payroll\Repo\HolidayRepo;
use Payroll\Tests\AppTestCase;

final class HolidayTest extends AppTestCase
{
    public function test_guest_redirected(): void
    {
        $this->assertSame(302, $this->get('/holidays')->status);
    }

    public function test_create_list_and_delete(): void
    {
        $this->login();
        $res = $this->post('/holidays', ['date' => '2026-12-25', 'name' => 'Christmas Day', 'type' => 'regular']);
        $this->assertSame(302, $res->status);
        $this->assertStringContainsString('Christmas Day', $this->get('/holidays?year=2026')->body);
        $this->assertStringNotContainsString('Christmas Day', $this->get('/holidays?year=2025')->body);

        $id = (int) $this->pdo->query('SELECT id FROM holidays')->fetchColumn();
        $this->assertSame(302, $this->post("/holidays/$id/delete")->status);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM holidays')->fetchColumn());
    }

    public function test_duplicate_date_is_422(): void
    {
        $this->login();
        $this->post('/holidays', ['date' => '2026-12-25', 'name' => 'Christmas Day', 'type' => 'regular']);
        $res = $this->post('/holidays', ['date' => '2026-12-25', 'name' => 'Again', 'type' => 'special']);
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('already', $res->body);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM holidays')->fetchColumn());
    }

    public function test_validation(): void
    {
        $this->login();
        $this->assertSame(422, $this->post('/holidays', ['date' => 'nope', 'name' => 'X', 'type' => 'regular'])->status);
        $this->assertSame(422, $this->post('/holidays', ['date' => '2026-02-30', 'name' => 'X', 'type' => 'regular'])->status);
        $res = $this->post('/holidays', ['date' => '2026-01-01', 'name' => ' ', 'type' => 'regular']);
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('Name is required', $res->body);
        $this->assertSame(422, $this->post('/holidays', ['date' => '2026-01-01', 'name' => 'X', 'type' => 'bogus'])->status);
    }

    public function test_post_requires_csrf(): void
    {
        $this->login();
        $res = $this->post('/holidays', ['_csrf' => 'bad', 'date' => '2026-01-01', 'name' => 'X', 'type' => 'regular']);
        $this->assertSame(419, $res->status);
    }

    public function test_dates_between_inclusive_and_in_range_only(): void
    {
        $repo = new HolidayRepo($this->pdo);
        foreach (['2026-04-30', '2026-05-01', '2026-05-15', '2026-05-31', '2026-06-01'] as $d) {
            $repo->create(['date' => $d, 'name' => 'H ' . $d, 'type' => 'special']);
        }
        $got = $repo->datesBetween(new DateTimeImmutable('2026-05-01'), new DateTimeImmutable('2026-05-31'));
        $this->assertSame(['2026-05-01', '2026-05-15', '2026-05-31'], $got);
    }

    public function test_name_escaped_and_home_link(): void
    {
        $this->login();
        $this->post('/holidays', ['date' => '2026-01-01', 'name' => '<b>x</b>', 'type' => 'regular']);
        $body = $this->get('/holidays?year=2026')->body;
        $this->assertStringNotContainsString('<b>x</b>', $body);
        $this->assertStringContainsString('href="/holidays"', $this->get('/')->body);
    }
}

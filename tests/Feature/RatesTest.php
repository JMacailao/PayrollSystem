<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use Payroll\Calc\RateSettings;
use Payroll\Repo\SettingsRepo;
use Payroll\Tests\AppTestCase;

final class RatesTest extends AppTestCase
{
    /** The form fields exactly as the defaults page would submit them. */
    private function defaultsForm(): array
    {
        $d = [
            'dailyRateFactor' => '261', 'ndRate' => '10',
            'day' => [],
            'sss' => ['eeRate' => '5', 'erRate' => '10', 'mscMin' => '5000', 'mscMax' => '35000', 'mscStep' => '500',
                'ecLow' => '10', 'ecHigh' => '30', 'ecThreshold' => '15000'],
            'philhealth' => ['rate' => '5', 'floor' => '10000', 'ceiling' => '100000'],
            'pagibig' => ['eeRateLow' => '1', 'lowThreshold' => '1500', 'eeRate' => '2', 'erRate' => '2', 'salaryCap' => '10000'],
            'tax' => [
                ['over' => '0', 'baseTax' => '0', 'rate' => '0'],
                ['over' => '10417', 'baseTax' => '0', 'rate' => '15'],
                ['over' => '16667', 'baseTax' => '937.50', 'rate' => '20'],
                ['over' => '33333', 'baseTax' => '4270.70', 'rate' => '25'],
                ['over' => '83333', 'baseTax' => '16770.70', 'rate' => '30'],
                ['over' => '333333', 'baseTax' => '91770.70', 'rate' => '35'],
                ['over' => '', 'baseTax' => '', 'rate' => ''],
                ['over' => '', 'baseTax' => '', 'rate' => ''],
            ],
            'leaveExemptDaysPerYear' => '10', 'thirteenthExemptCap' => '90000',
        ];
        foreach (RateSettings::defaults()->dayRates as $t => $r) {
            $d['day'][$t] = ['rate' => (string) $r['rate']->multipliedBy(100)->stripTrailingZeros(),
                'otRate' => (string) $r['otRate']->multipliedBy(100)->stripTrailingZeros()];
        }

        return $d;
    }

    public function test_guest_redirected(): void
    {
        $this->assertSame(302, $this->get('/rates')->status);
        $this->assertSame(302, $this->post('/rates', [])->status);
    }

    public function test_defaults_shown_when_nothing_saved(): void
    {
        $this->login();
        $res = $this->get('/rates');
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('name="day[REGULAR_HOLIDAY][rate]" value="200"', $res->body);
        $this->assertStringContainsString('name="day[SPECIAL][rate]" value="130"', $res->body);
        $this->assertStringContainsString('name="ndRate" value="10"', $res->body);
        $this->assertStringContainsString('name="sss[eeRate]" value="5"', $res->body);
        $this->assertStringContainsString('name="day[ORDINARY][otRate]" value="125"', $res->body);
        $this->assertStringContainsString('name="tax[5][over]" value="333333"', $res->body);
        $this->assertStringContainsString('name="tax[7][over]" value=""', $res->body);
        $this->assertStringContainsString('Finalized payslips keep the rates they used', $res->body);
        $this->assertStringContainsString('href="/rates"', $this->get('/')->body);
    }

    public function test_save_round_trip_and_persistence(): void
    {
        $this->login();
        $f = $this->defaultsForm();
        $f['day']['REGULAR_HOLIDAY']['rate'] = '250';
        $f['sss']['eeRate'] = '4.5';
        $res = $this->post('/rates', $f);
        $this->assertSame(302, $res->status);

        $this->assertStringContainsString('name="day[REGULAR_HOLIDAY][rate]" value="250"', $this->get('/rates')->body);
        $this->assertStringContainsString('name="sss[eeRate]" value="4.5"', $this->get('/rates')->body);

        $r = (new SettingsRepo($this->pdo))->rates();
        $this->assertTrue($r->dayRates['REGULAR_HOLIDAY']['rate']->isEqualTo('2.50'));
        $this->assertTrue($r->sss['eeRate']->isEqualTo('0.045'));
        $this->assertTrue($r->taxBrackets[2][1]->isEqualTo('937.50'));
        $this->assertCount(6, $r->taxBrackets);

        $again = (new SettingsRepo($this->newApp()->pdo()))->rates();
        $this->assertTrue($again->dayRates['REGULAR_HOLIDAY']['rate']->isEqualTo('2.50'));
    }

    public function test_repo_defaults_when_nothing_saved(): void
    {
        $r = (new SettingsRepo($this->pdo))->rates();
        $this->assertEquals(RateSettings::defaults()->toArray(), $r->toArray());
    }

    public function test_second_save_updates_single_row_and_records_user(): void
    {
        $this->login();
        $this->post('/rates', $this->defaultsForm());
        $f = $this->defaultsForm();
        $f['ndRate'] = '12.5';
        $this->post('/rates', $f);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn());
        $row = $this->pdo->query("SELECT * FROM settings WHERE setting_key = 'rates'")->fetch();
        $uid = (int) $this->pdo->query("SELECT id FROM users WHERE username = 'admin'")->fetchColumn();
        $this->assertSame($uid, (int) $row['updated_by']);
        $this->assertNotSame('', (string) $row['updated_at']);
        $this->assertTrue((new SettingsRepo($this->pdo))->rates()->ndRate->isEqualTo('0.125'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidProvider')]
    public function test_invalid_input_is_422_and_nothing_saved(callable $mutate, string $needle): void
    {
        $this->login();
        $f = $this->defaultsForm();
        $mutate($f);
        $res = $this->post('/rates', $f);
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString($needle, $res->body);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn());
    }

    public static function invalidProvider(): array
    {
        return [
            'negative' => [function (array &$f): void { $f['sss']['eeRate'] = '-5'; }, 'must not be negative'],
            'empty' => [function (array &$f): void { $f['ndRate'] = ''; }, 'ndRate'],
            'not a number' => [function (array &$f): void { $f['philhealth']['floor'] = 'abc'; }, 'philhealth.floor'],
            'out of order' => [function (array &$f): void { $f['tax'][2]['over'] = '5000'; }, 'ascending'],
            'zero day rate' => [function (array &$f): void { $f['day']['SPECIAL']['rate'] = '0'; }, 'greater than zero'],
            'bad factor' => [function (array &$f): void { $f['dailyRateFactor'] = '26.5'; }, 'dailyRateFactor'],
            'half-filled bracket' => [function (array &$f): void { $f['tax'][6] = ['over' => '500000', 'baseTax' => '', 'rate' => '']; }, 'taxBrackets.6'],
            'xss kept escaped' => [function (array &$f): void { $f['sss']['mscMin'] = '<script>'; }, '&lt;script&gt;'],
        ];
    }

    public function test_invalid_rerenders_entered_values(): void
    {
        $this->login();
        $f = $this->defaultsForm();
        $f['day']['REGULAR_HOLIDAY']['rate'] = '777';
        $f['sss']['eeRate'] = '-1';
        $res = $this->post('/rates', $f);
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('name="day[REGULAR_HOLIDAY][rate]" value="777"', $res->body);
    }

    public function test_extra_bracket_rows_are_used_and_empty_ignored(): void
    {
        $this->login();
        $f = $this->defaultsForm();
        $f['tax'][6] = ['over' => '666666', 'baseTax' => '200000', 'rate' => '40'];
        $this->assertSame(302, $this->post('/rates', $f)->status);
        $r = (new SettingsRepo($this->pdo))->rates();
        $this->assertCount(7, $r->taxBrackets);
        $this->assertTrue($r->taxBrackets[6][2]->isEqualTo('0.40'));
    }

    public function test_post_requires_csrf(): void
    {
        $this->login();
        $this->assertSame(419, $this->post('/rates', ['_csrf' => 'bad'] + $this->defaultsForm())->status);
    }
}

<?php
declare(strict_types=1);

namespace Payroll\Repo;

use PDO;
use Payroll\Calc\RateSettings;

final class SettingsRepo
{
    private const RATES_KEY = 'rates';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Saved rates, or the statutory defaults when none have been saved yet. */
    public function rates(): RateSettings
    {
        $s = $this->pdo->prepare('SELECT value FROM settings WHERE setting_key = ?');
        $s->execute([self::RATES_KEY]);
        $json = $s->fetchColumn();
        if ($json === false) {
            return RateSettings::defaults();
        }

        return RateSettings::fromArray(json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR));
    }

    public function saveRates(RateSettings $r, int $userId): void
    {
        $json = json_encode($r->toArray(), JSON_THROW_ON_ERROR);
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $u = $this->pdo->prepare('UPDATE settings SET value = ?, updated_at = ?, updated_by = ? WHERE setting_key = ?');
            $u->execute([$json, $now, $userId, self::RATES_KEY]);
            if ($u->rowCount() === 0) {
                $this->pdo->prepare('INSERT INTO settings (setting_key, value, updated_at, updated_by) VALUES (?, ?, ?, ?)')
                    ->execute([self::RATES_KEY, $json, $now, $userId]);
            }
            $this->pdo->commit();
        } catch (\Throwable $t) {
            $this->pdo->rollBack();
            throw $t;
        }
    }
}

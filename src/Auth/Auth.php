<?php
declare(strict_types=1);

namespace Payroll\Auth;

use PDO;
use Payroll\Http\Session;

final class Auth
{
    private const KEY = 'user_id';

    public function __construct(private readonly PDO $pdo, private readonly Session $session)
    {
    }

    public function register(string $username, string $password): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)');
        $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
    }

    public function attempt(string $username, string $password): bool
    {
        $stmt = $this->pdo->prepare('SELECT id, password_hash FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false || !password_verify($password, $row['password_hash'])) {
            return false;
        }
        $this->session->regenerate();
        $this->session->set(self::KEY, (int) $row['id']);

        return true;
    }

    /** @return array{id:int|string,username:string}|null */
    public function user(): ?array
    {
        $id = $this->session->get(self::KEY);
        if ($id === null) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id, username FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    public function logout(): void
    {
        $this->session->destroy();
    }
}

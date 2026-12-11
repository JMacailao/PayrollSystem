<?php
declare(strict_types=1);

namespace Payroll\Http;

/** PHP native $_SESSION, started lazily. */
final class NativeSession implements Session
{
    public function get(string $key, mixed $default = null): mixed
    {
        $this->start();

        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->start();
        $_SESSION[$key] = $value;
    }

    public function id(): string
    {
        $this->start();

        return session_id();
    }

    public function regenerate(): void
    {
        $this->start();
        session_regenerate_id(true);
    }

    public function destroy(): void
    {
        $this->start();
        $_SESSION = [];
        session_regenerate_id(true);
    }

    /**
     * session_start() options; the cookie is Secure when the request came over HTTPS.
     *
     * @param array<string,mixed> $server $_SERVER
     */
    public static function options(array $server): array
    {
        $https = strtolower(trim((string) ($server['HTTPS'] ?? '')));

        return [
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $https !== '' && $https !== 'off',
            'use_strict_mode' => true,
        ];
    }

    private function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start(self::options($_SERVER));
        }
    }
}

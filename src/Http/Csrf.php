<?php
declare(strict_types=1);

namespace Payroll\Http;

final class Csrf
{
    public const FIELD = '_csrf';
    private const KEY = 'csrf_token';

    public function __construct(private readonly Session $session)
    {
    }

    public function token(): string
    {
        $t = $this->session->get(self::KEY);
        if (!is_string($t) || $t === '') {
            $t = bin2hex(random_bytes(32));
            $this->session->set(self::KEY, $t);
        }

        return $t;
    }

    public function valid(mixed $submitted): bool
    {
        return is_string($submitted) && hash_equals($this->token(), $submitted);
    }
}

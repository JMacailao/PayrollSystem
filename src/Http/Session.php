<?php
declare(strict_types=1);

namespace Payroll\Http;

interface Session
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    public function id(): string;

    /** New session id, keeping the data (call on login to prevent fixation). */
    public function regenerate(): void;

    /** Clear all data and issue a new id. */
    public function destroy(): void;
}

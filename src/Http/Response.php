<?php
declare(strict_types=1);

namespace Payroll\Http;

final readonly class Response
{
    public function __construct(
        public int $status = 200,
        public string $body = '',
        public array $headers = [],
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($status, $body, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function redirect(string $to): self
    {
        return new self(302, '', ['Location' => $to]);
    }

    public static function csv(string $filename, string $body): self
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);

        return new self(200, $body, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $safe . '"',
        ]);
    }

    /** A copy with these headers added (replacing any of the same name). */
    public function withHeaders(array $headers): self
    {
        return new self($this->status, $this->body, $headers + $this->headers);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }
}

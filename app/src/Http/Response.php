<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Http;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = [],
        public ?string $file = null,
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(
            (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }

    public static function error(string $code, string $message, int $status): self
    {
        return self::json(['error' => $code, 'message' => $message], $status);
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function redirect(string $to, int $status = 303): self
    {
        return new self('', $status, ['Location' => $to]);
    }

    public static function download(string $content, string $filename, string $type): self
    {
        return new self($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="' . str_replace('"', '', $filename) . '"',
        ]);
    }

    public static function sendFile(string $path, string $filename, string $type): self
    {
        return new self('', 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'inline; filename="' . str_replace('"', '', $filename) . '"',
            'Content-Length' => (string) filesize($path),
        ], $path);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $k => $v) {
            header($k . ': ' . $v);
        }
        if ($this->file !== null) {
            readfile($this->file);

            return;
        }
        echo $this->body;
    }
}

<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Http;

final class Request
{
    /** @var array<string, string> */
    public array $params = [];
    private mixed $jsonCache = null;
    private bool $jsonParsed = false;

    /**
     * @param array<string, string> $headers lower-case names
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $headers = [],
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly string $body = '',
        public readonly array $files = [],
        public readonly string $ip = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with((string) $k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr((string) $k, 5)))] = (string) $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        // Apache may strip Authorization unless passed via rewrite env
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $k) {
            if (!isset($headers['authorization']) && isset($_SERVER[$k])) {
                $headers['authorization'] = (string) $_SERVER[$k];
            }
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $path = '/' . ltrim(rawurldecode($path), '/');

        /** @var array<string, mixed> $get */
        $get = $_GET;
        /** @var array<string, mixed> $post */
        $post = $_POST;
        /** @var array<string, mixed> $files */
        $files = $_FILES;
        $isMultipart = str_starts_with($headers['content-type'] ?? '', 'multipart/');

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path,
            $headers,
            $get,
            $post,
            $isMultipart ? '' : (string) file_get_contents('php://input'),
            $files,
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        );
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    /**
     * Participant token. It travels in its own header because the HTTP Basic Auth
     * protecting the whole app already occupies the Authorization header.
     */
    public function bearer(): ?string
    {
        $h = trim($this->header('x-exam-token'));
        if (preg_match('/^[A-Za-z0-9_\-]{20,128}$/', $h) === 1) {
            return $h;
        }

        return null;
    }

    public function json(): mixed
    {
        if (!$this->jsonParsed) {
            $this->jsonParsed = true;
            try {
                $this->jsonCache = $this->body === '' ? null : json_decode($this->body, true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $this->jsonCache = null;
            }
        }

        return $this->jsonCache;
    }

    public function input(string $key, string $default = ''): string
    {
        $v = $this->post[$key] ?? $this->query[$key] ?? $default;

        return \is_scalar($v) ? trim((string) $v) : $default;
    }

    public function param(string $key): string
    {
        return $this->params[$key] ?? '';
    }

    public function isHttps(): bool
    {
        return ($_SERVER['HTTPS'] ?? '') === 'on' || $this->header('x-forwarded-proto') === 'https';
    }
}

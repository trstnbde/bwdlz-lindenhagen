<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Scoring;

use App\Content\ContentException;
use App\Content\ContentRepository;
use App\Content\JsonFile;
use App\Content\Validator;
use App\Domain\Variant;
use App\Infra\Cache;

/**
 * The only place where key.<variant>.json is read. Never expose its contents to the PWA.
 */
final class KeyRepository
{
    public function __construct(private ContentRepository $content)
    {
    }

    public function path(string $variant): string
    {
        return $this->content->dir() . '/key.' . Variant::assert($variant) . '.json';
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ContentException
     */
    public function load(string $variant): array
    {
        $file = $this->path($variant);
        $mtime = is_file($file) ? (int) filemtime($file) : 0;
        $cacheKey = 'vfa.key.' . md5($file) . '.' . $mtime;
        $cached = Cache::get($cacheKey);
        if (\is_array($cached)) {
            /** @var array<string, mixed> */
            return $cached;
        }
        $key = JsonFile::read($file);
        $errors = Validator::key($key, $this->content->load($variant), $variant);
        if ($errors !== []) {
            throw new ContentException('key.' . $variant . '.json', $errors);
        }
        Cache::set($cacheKey, $key, 3600);

        return $key;
    }
}

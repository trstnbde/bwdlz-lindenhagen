<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Content;

use App\Domain\Variant;
use App\Infra\Cache;
use App\Infra\Config;

/**
 * Loads the public content of a variant (never the key).
 */
final class ContentRepository
{
    public function __construct(private ?string $dataDir = null)
    {
    }

    public function dir(): string
    {
        return $this->dataDir ?? Config::dataDir();
    }

    public function path(string $variant): string
    {
        return $this->dir() . '/content.' . Variant::assert($variant) . '.json';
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
        $cacheKey = 'vfa.content.' . md5($file) . '.' . $mtime;
        $cached = Cache::get($cacheKey);
        if (\is_array($cached)) {
            /** @var array<string, mixed> */
            return $cached;
        }
        $data = JsonFile::read($file);
        $errors = Validator::content($data, $variant);
        if ($errors !== []) {
            throw new ContentException('content.' . $variant . '.json', $errors);
        }
        Cache::set($cacheKey, $data, 3600);

        return $data;
    }

    /**
     * Options for an item field, in canonical order.
     *
     * @param array<string, mixed> $content
     * @return list<array{value: string, label: string}>
     */
    public static function options(array $content, string $item, string $field): array
    {
        $raw = null;
        $part = Schema::partOf($item);
        if ($part === '1') {
            $raw = $content['teil1']['fields'][$field]['options'] ?? null;
        } elseif ($part === '2') {
            if ($field === Schema::F_AMOUNT_FIELD) {
                foreach ($content['teil2']['cases'] ?? [] as $case) {
                    if (\is_array($case) && ($case['id'] ?? null) === $item) {
                        $raw = $case['amounts']['options'] ?? null;
                    }
                }
            } else {
                $raw = $content['teil2']['fields'][$field]['options'] ?? null;
            }
        } elseif ($part === '3') {
            foreach ($content['teil3']['questions'] ?? [] as $q) {
                if (\is_array($q) && ($q['id'] ?? null) === $item) {
                    $raw = $q['options'] ?? null;
                }
            }
        }
        $out = [];
        foreach (\is_array($raw) ? $raw : [] as $o) {
            if (\is_array($o) && isset($o['value'], $o['label'])) {
                $out[] = ['value' => (string) $o['value'], 'label' => (string) $o['label']];
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $content */
    public static function label(array $content, string $item, string $field, string $value): string
    {
        foreach (self::options($content, $item, $field) as $o) {
            if ($o['value'] === $value) {
                return $o['label'];
            }
        }

        return $value;
    }

    /**
     * Human readable field label.
     *
     * @param array<string, mixed> $content
     */
    public static function fieldLabel(array $content, string $item, string $field): string
    {
        $part = Schema::partOf($item);
        $label = null;
        if ($part === '1') {
            $label = $item === Schema::LATE_ITEM
                ? 'Nacheingang (Klasse des betroffenen Eingangs am Ende)'
                : ($content['teil1']['fields'][$field]['label'] ?? null);
        } elseif ($part === '2') {
            if ($field === Schema::F_AMOUNT_FIELD) {
                foreach ($content['teil2']['cases'] ?? [] as $case) {
                    if (\is_array($case) && ($case['id'] ?? null) === $item) {
                        $label = $case['amounts']['label'] ?? null;
                    }
                }
            } else {
                $label = $content['teil2']['fields'][$field]['label'] ?? null;
            }
        } elseif ($part === '3') {
            $label = 'Auswahl';
        }

        return \is_string($label) ? $label : $field;
    }
}

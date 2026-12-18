<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Content;

final class JsonFile
{
    /**
     * @return array<string, mixed>
     *
     * @throws ContentException
     */
    public static function read(string $file): array
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new ContentException(basename($file), ['Datei nicht gefunden oder nicht lesbar']);
        }
        $raw = (string) file_get_contents($file);
        try {
            $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ContentException(basename($file), ['Ungültiges JSON: ' . $e->getMessage()]);
        }
        if (!\is_array($data) || array_is_list($data)) {
            throw new ContentException(basename($file), ['Wurzel muss ein Objekt sein']);
        }

        /** @var array<string, mixed> */
        return $data;
    }
}

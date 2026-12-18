<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Tests;

use App\Content\ContentException;
use App\Content\ContentRepository;
use App\Content\JsonFile;
use App\Content\Schema;
use App\Content\Validator;
use App\Domain\Variant;
use PHPUnit\Framework\TestCase;

final class ContentTest extends TestCase
{
    public function testSampleContentIsValid(): void
    {
        $repo = new ContentRepository();
        foreach (Variant::ALL as $v) {
            $c = $repo->load($v);
            self::assertSame($v, $c['variant']);
        }
    }

    public function testContentContainsNoKeyData(): void
    {
        $repo = new ContentRepository();
        foreach (Variant::ALL as $v) {
            $raw = (string) file_get_contents($repo->path($v));
            foreach (['"correct"', '"points"', '"oneError"', '"scores"', '"target"', 'KEYSAMPLE'] as $needle) {
                self::assertStringNotContainsString($needle, $raw, 'content.' . $v . ' contains ' . $needle);
            }
        }
    }

    public function testEveryAnswerFieldHasOptions(): void
    {
        $content = (new ContentRepository())->load('A');
        foreach (Schema::hashFields() as $item => $fields) {
            foreach ($fields as $f) {
                $optItem = $item;
                $optField = $f;
                self::assertNotEmpty(ContentRepository::options($content, $optItem, $optField), $item . '.' . $f);
            }
        }
    }

    public function testValidatorReportsErrors(): void
    {
        $repo = new ContentRepository();
        $c = JsonFile::read($repo->path('A'));
        $broken = $c;
        unset($broken['teil2']['cases'][3]);
        $broken['teil1']['late']['target'] = '1-02';
        $broken['teil3']['questions'][0]['type'] = 'single';
        $errors = Validator::content($broken, 'A');
        $all = implode("\n", $errors);
        self::assertStringContainsString('teil2.cases', $all);
        self::assertStringContainsString('teil1.late.target', $all);
        self::assertStringContainsString('teil3.questions[0].type', $all);
        self::assertNotEmpty(Validator::content($c, 'B'), 'variant mismatch');
    }

    public function testOptionalAttachmentsAndWeekday(): void
    {
        $c = JsonFile::read((new ContentRepository())->path('A'));
        $ok = $c;
        $ok['teil1']['messages'][0]['weekday'] = 'Mo';
        $ok['teil1']['messages'][0]['attachments'] = [
            ['name' => 'Rechnung.pdf', 'pages' => 1, 'fields' => [['label' => 'Betrag', 'value' => '1,00 €']]],
            ['name' => 'Scan.pdf', 'pdf' => '/attachments/scan.pdf'],
        ];
        self::assertSame([], Validator::content($ok, 'A'));

        $bad = $c;
        $bad['teil1']['messages'][0]['attachments'] = [
            ['name' => 'x', 'pdf' => '../app/config.php'],
            ['name' => 'y'],
        ];
        $all = implode("\n", Validator::content($bad, 'A'));
        self::assertStringContainsString('attachments[0].pdf', $all);
        self::assertStringContainsString('attachments[1]', $all);

        // applications of part 2: sender and time of receipt must be texts when present
        $bad = $c;
        $bad['teil2']['cases'][0]['from'] = '';
        $bad['teil2']['cases'][1]['received'] = 7;
        $all = implode("\n", Validator::content($bad, 'A'));
        self::assertStringContainsString('teil2.cases[0].from', $all);
        self::assertStringContainsString('teil2.cases[1].received', $all);
    }

    public function testMissingFileGivesClearError(): void
    {
        $repo = new ContentRepository(sys_get_temp_dir() . '/does-not-exist-' . bin2hex(random_bytes(4)));
        try {
            $repo->load('A');
            self::fail('expected exception');
        } catch (ContentException $e) {
            self::assertSame('content.A.json', $e->fileName);
            self::assertNotEmpty($e->errors);
        }
    }
}

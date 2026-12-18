<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Tests;

use App\Content\ContentRepository;
use App\Content\JsonFile;
use App\Content\Schema;
use App\Content\Validator;
use App\Domain\Variant;
use App\Scoring\KeyRepository;
use App\Scoring\Scorer;
use PHPUnit\Framework\TestCase;

final class ScoringTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function key(string $v = 'A'): array
    {
        return (new KeyRepository(new ContentRepository()))->load($v);
    }

    /**
     * A perfect answer set derived from the key (first correct value, final state).
     *
     * @param array<string, mixed> $key
     * @return array<string, array<string, mixed>>
     */
    private static function perfect(array $key): array
    {
        $answers = [];
        foreach (Schema::answerFields() as $item => $fields) {
            foreach ($fields as $f) {
                $correct = $key['items'][$item][$f]['correct'];
                $answers[$item][$f] = Schema::isMulti($item, $f) ? $correct : $correct[0];
            }
        }

        return $answers;
    }

    public function testEveryKeySumsTo100(): void
    {
        foreach (Variant::ALL as $v) {
            $key = self::key($v);
            $max = Scorer::maxPoints($key);
            $sum = array_sum(array_map('array_sum', $max));
            self::assertSame(100, $sum, 'variant ' . $v);
            $score = Scorer::score($key, self::perfect($key));
            self::assertSame(100, $score['total'], 'variant ' . $v);
            self::assertSame([1 => 35, 2 => 40, 3 => 25], $score['parts']);
        }
    }

    public function testEmptyAnswersScoreZero(): void
    {
        $score = Scorer::score(self::key(), []);
        self::assertSame(0, $score['total']);
    }

    public function testSingleChoiceWithSeveralCorrectValues(): void
    {
        $spec = ['points' => 2, 'correct' => ['heute', 'sofort']];
        self::assertSame(2, Scorer::scoreField($spec, 'heute', false));
        self::assertSame(2, Scorer::scoreField($spec, 'sofort', false));
        self::assertSame(0, Scorer::scoreField($spec, 'ablegen', false));
        self::assertSame(0, Scorer::scoreField($spec, null, false));
        self::assertSame(0, Scorer::scoreField($spec, '', false));
    }

    public function testPointsPerOptionTolerance(): void
    {
        $spec = ['points' => 4, 'correct' => ['b2'], 'scores' => ['b3' => 2, 'b4' => 9]];
        self::assertSame(4, Scorer::scoreField($spec, 'b2', false));
        self::assertSame(2, Scorer::scoreField($spec, 'b3', false));
        self::assertSame(4, Scorer::scoreField($spec, 'b4', false), 'capped at max points');
        self::assertSame(0, Scorer::scoreField($spec, 'b1', false));
    }

    public function testMultipleChoicePartialPoints(): void
    {
        $spec = ['points' => 6, 'type' => 'multi', 'correct' => ['a', 'b', 'd'], 'oneError' => 3];
        self::assertSame(6, Scorer::scoreMulti($spec, ['d', 'a', 'b']));
        self::assertSame(3, Scorer::scoreMulti($spec, ['a', 'b']), 'one missing');
        self::assertSame(3, Scorer::scoreMulti($spec, ['a', 'b', 'c', 'd']), 'one additional');
        self::assertSame(0, Scorer::scoreMulti($spec, ['a', 'b', 'c']), 'missing and additional = two errors');
        self::assertSame(0, Scorer::scoreMulti($spec, ['a']));
        self::assertSame(0, Scorer::scoreMulti($spec, []));
        self::assertSame(0, Scorer::scoreMulti($spec, null));
        self::assertSame(6, Scorer::scoreMulti($spec, ['a', 'b', 'd', 'd']), 'duplicates ignored');
    }

    public function testDefensibleSetForTheGuidelineNumber(): void
    {
        $spec = ['points' => 2, 'type' => 'subset', 'correct' => ['5', '4']];
        self::assertSame(2, Scorer::scoreField($spec, ['5'], true));
        self::assertSame(2, Scorer::scoreField($spec, ['4'], true));
        self::assertSame(2, Scorer::scoreField($spec, ['4', '5'], true), 'all defensible numbers');
        self::assertSame(0, Scorer::scoreField($spec, ['5', '1'], true), 'one wrong number = 0');
        self::assertSame(0, Scorer::scoreField($spec, [], true));
        self::assertSame(0, Scorer::scoreField($spec, null, true));
        self::assertSame(2, Scorer::scoreField($spec, '5', true), 'single value of the previous version');
        self::assertSame(0, Scorer::scoreField($spec, '1', true));
        self::assertTrue(Schema::isMulti('2-3', 'nummer'));
        self::assertFalse(Schema::isMulti('2-3', 'entscheidung'));
    }

    public function testKeyCorrectionsFromTheItemAnalysis(): void
    {
        foreach (Variant::ALL as $v) {
            $items = self::key($v)['items'];
            self::assertEqualsCanonicalizing(['sofort', 'heute'], $items['1-01']['klasse']['correct'], $v);
            self::assertEqualsCanonicalizing(['sofort', 'heute'], $items['1-05']['klasse']['correct'], $v);
            self::assertEqualsCanonicalizing(['5', '4'], $items['2-2']['nummer']['correct'], $v);
            self::assertEqualsCanonicalizing(['6', '1'], $items['2-3']['nummer']['correct'], $v);
            foreach (Schema::F_ITEMS as $item) {
                self::assertSame('subset', $items[$item]['nummer']['type'], $v . ' ' . $item);
            }
        }
    }

    public function testLateMessageTargetIsScoredOnFinalStateOnly(): void
    {
        $key = self::key();
        $target = $key['late']['target'];
        self::assertSame(['target' => $target], $key['late'], 'the late message has no points of its own');
        self::assertSame(6, $key['items'][$target]['klasse']['points']);
        $answers = self::perfect($key);

        // Raised to "sofort" or "heute" at the end => 6 points
        foreach (['sofort', 'heute'] as $v) {
            $answers[$target]['klasse'] = $v;
            self::assertSame(6, Scorer::score($key, $answers)['fields'][$target]['klasse']);
        }
        // Left on "diese Woche" (the state before the late message) => 0, no intermediate state counts
        $answers[$target]['klasse'] = 'diese_woche';
        $score = Scorer::score($key, $answers);
        self::assertSame(0, $score['fields'][$target]['klasse']);
        self::assertSame(94, $score['total']);
        self::assertArrayNotHasKey(Schema::LATE_ITEM, $score['fields']);
    }

    public function testValidatorRejectsBrokenKey(): void
    {
        $repo = new ContentRepository();
        $content = $repo->load('A');
        $key = JsonFile::read($repo->dir() . '/key.A.json');
        self::assertSame([], Validator::key($key, $content, 'A'));

        $broken = $key;
        $broken['items']['3-5']['auswahl']['points'] = 5;
        $errors = Validator::key($broken, $content, 'A');
        self::assertNotEmpty($errors);
        self::assertStringContainsString('99', implode(' ', $errors));

        $broken = $key;
        $broken['items']['1-01']['klasse']['correct'] = ['gibtsnicht'];
        self::assertNotEmpty(Validator::key($broken, $content, 'A'));

        $broken = $key;
        $broken['late']['points'] = 5;
        self::assertNotEmpty(Validator::key($broken, $content, 'A'));

        $broken = $key;
        unset($broken['late']);
        self::assertNotEmpty(Validator::key($broken, $content, 'A'));
    }
}

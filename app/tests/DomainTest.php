<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

namespace App\Tests;

use App\Domain\IdCheck;
use App\Domain\TimeWindow;
use PHPUnit\Framework\TestCase;

final class DomainTest extends TestCase
{
    public function testCheckDigit(): void
    {
        self::assertTrue(IdCheck::isWellFormed('471'));
        self::assertSame('471', IdCheck::fromPrefix(47));
        self::assertSame('998', IdCheck::fromPrefix(99));
        self::assertFalse(IdCheck::isWellFormed('472'));
        self::assertFalse(IdCheck::isWellFormed('47'));
        self::assertFalse(IdCheck::isWellFormed('4a1'));
        self::assertTrue(IdCheck::isWellFormed('000'));
        self::assertFalse(IdCheck::isIssuable('000'));
    }

    public function testAllIds(): void
    {
        $all = IdCheck::all();
        self::assertCount(100, $all);
        self::assertCount(100, array_unique($all));
        foreach ($all as $id) {
            self::assertTrue(IdCheck::isWellFormed($id));
        }
    }

    public function testDrawExcludes000AndUsed(): void
    {
        for ($k = 0; $k < 20; $k++) {
            $ids = IdCheck::draw(25, ['471']);
            self::assertCount(25, $ids);
            self::assertCount(25, array_unique($ids));
            self::assertNotContains('000', $ids);
            self::assertNotContains('471', $ids);
        }
        $this->expectException(\RangeException::class);
        IdCheck::draw(100);
    }

    public function testDurationsWithoutExtension(): void
    {
        self::assertSame(480, TimeWindow::duration('1'));
        self::assertSame(540, TimeWindow::duration('2'));
        self::assertSame(420, TimeWindow::duration('3'));
        self::assertSame(1440, TimeWindow::duration('1') + TimeWindow::duration('2') + TimeWindow::duration('3'));
        self::assertSame(240, TimeWindow::lateMessageOffset());
    }

    public function testDurationsWithExtension(): void
    {
        self::assertSame(720, TimeWindow::duration('1', 50));
        self::assertSame(810, TimeWindow::duration('2', 50));
        self::assertSame(630, TimeWindow::duration('3', 50));
        self::assertSame(360, TimeWindow::lateMessageOffset(50));
        self::assertSame(528, TimeWindow::duration('1', 10));
        self::assertSame(594, TimeWindow::duration('2', 10));
        self::assertSame(462, TimeWindow::duration('3', 10));
        // negative values are ignored
        self::assertSame(480, TimeWindow::duration('1', -20));
    }

    public function testScaledRehearsal(): void
    {
        self::assertSame(48, TimeWindow::duration('1', 0, 0.1));
        self::assertSame(24, TimeWindow::lateMessageOffset(0, 0.1));
    }

    public function testEndsAtAndGrace(): void
    {
        $start = new \DateTimeImmutable('2026-12-08 07:45:00', new \DateTimeZone('UTC'));
        $end = TimeWindow::endsAt($start, '1');
        self::assertSame('2026-12-08 07:53:00', $end->format('Y-m-d H:i:s'));
        self::assertTrue(TimeWindow::accepts($end, $end->modify('+10 seconds')));
        self::assertFalse(TimeWindow::accepts($end, $end->modify('+11 seconds')));
        self::assertSame('2', TimeWindow::next('1'));
        self::assertNull(TimeWindow::next('3'));
        self::assertSame('2', TimeWindow::previous('3'));
        self::assertNull(TimeWindow::previous('1'));
    }

    public function testEarlyEnd(): void
    {
        $start = new \DateTimeImmutable('2026-12-08 08:00:00', new \DateTimeZone('UTC'));
        $end = TimeWindow::endsAt($start, '1');
        $late = $start->modify('+240 seconds');
        $now = $start->modify('+300 seconds');
        // part 1: not before the late message
        self::assertNull(TimeWindow::earlyEnd($start, $end, $late, null, $start->modify('+200 seconds')));
        self::assertEquals($now, TimeWindow::earlyEnd($start, $end, $late, null, $now));
        // client moment is used when plausible, but never before the late message
        self::assertEquals($start->modify('+290 seconds'), TimeWindow::earlyEnd($start, $end, $late, $start->modify('+290 seconds'), $now));
        self::assertEquals($late, TimeWindow::earlyEnd($start, $end, $late, $start->modify('+100 seconds'), $now));
        // future client time is ignored
        self::assertEquals($now, TimeWindow::earlyEnd($start, $end, $late, $now->modify('+60 seconds'), $now));
        // part already over
        self::assertNull(TimeWindow::earlyEnd($start, $end, $late, null, $end));
        // parts 2/3 without late message: any time after the start
        $e2 = TimeWindow::endsAt($start, '2');
        self::assertEquals($start->modify('+30 seconds'), TimeWindow::earlyEnd($start, $e2, null, null, $start->modify('+30 seconds')));
        // answers up to the new end (plus grace) are accepted, later ones not
        $new = $start->modify('+30 seconds');
        self::assertTrue(TimeWindow::accepts($new, $new->modify('+10 seconds')));
        self::assertFalse(TimeWindow::accepts($new, $new->modify('+11 seconds')));
    }
}

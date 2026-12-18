<?php

declare(strict_types=1);

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__ . '/app/src', __DIR__ . '/app/bin', __DIR__ . '/app/tests'])
    ->append([__DIR__ . '/public/index.php']);

return (new PhpCsFixer\Config())
    ->setRules(['@PSR12' => true])
    ->setFinder($finder);

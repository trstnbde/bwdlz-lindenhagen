-- SPDX-License-Identifier: MIT
-- Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)
-- The five runs (Europe/Berlin, CET = UTC+1 in December).

INSERT IGNORE INTO runs (id, date, starts_at, variant, status) VALUES
    (1, '2026-12-08', '2026-12-08 07:45:00.000', 'A', 'geplant'),
    (2, '2026-12-08', '2026-12-08 11:30:00.000', 'A', 'geplant'),
    (3, '2026-12-10', '2026-12-10 07:45:00.000', 'B', 'geplant'),
    (4, '2026-12-10', '2026-12-10 11:30:00.000', 'B', 'geplant'),
    (5, '2026-12-16', '2026-12-16 07:15:00.000', 'C', 'geplant');

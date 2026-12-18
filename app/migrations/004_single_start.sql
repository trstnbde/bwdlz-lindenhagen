-- SPDX-License-Identifier: MIT
-- Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)
-- One step "Lauf starten": the separate status "freigeschaltet" is no longer used.
-- Runs that were unlocked but not started go back to "geplant" (the ENUM value stays for old data).

UPDATE runs SET status = 'geplant', started_at = NULL WHERE status = 'freigeschaltet';

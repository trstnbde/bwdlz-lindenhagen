// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

/** d1 d2 d3 with d3 = (d1 + d2) mod 10; 000 is never issued. */
export function isValidId(id) {
  if (!/^[0-9]{3}$/.test(id) || id === '000') return false;
  const d = [...id].map(Number);
  return (d[0] + d[1]) % 10 === d[2];
}

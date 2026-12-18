// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Shared helpers of the part views.

import { options } from '../schema.js';
import { shuffleFor } from '../shuffle.js';

/** Options for a field, shuffled per participant unless the content fixes the order. */
export function fieldOptions(ctx, item, field, fixed = false) {
  const opts = options(ctx.content, item, field);
  return fixed ? opts : shuffleFor(opts, ctx.seed, `${item}.${field}`);
}

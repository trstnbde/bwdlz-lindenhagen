// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Inline SVG icons (24 × 24, stroke = currentColor). Decorative unless a label is given.

const PATHS = {
  // part 1 options
  sofort: 'M13 2L4 14h7l-1 8 9-12h-7z',
  heute: 'M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0M12 7v5l3 2',
  diese_woche: 'M4 5h16v15H4zM4 10h16M8 3v4M16 3v4M8 14h3M13 14h3M8 17h3',
  ablegen_box: 'M3 4h18v4H3zM5 8v12h14V8M10 12h4',
  sg1: 'M12 2l9 5v10l-9 5-9-5V7zM3 7l9 5 9-5M12 12v10',
  sg2: 'M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6',
  sg3: 'M6 8a3 3 0 1 0 6 0a3 3 0 1 0-6 0M3 20a6 6 0 0 1 12 0M14.5 9a2.5 2.5 0 1 0 5 0a2.5 2.5 0 1 0-5 0M16 14.2a5 5 0 0 1 5 4.8',
  keine: 'M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0M5.6 5.6l12.8 12.8',
  unterlagen_anfordern: 'M6 2.5h8l4.5 4.5v14.5H6zM14 2.5V7h4.5M12 11v6M9 14h6',
  kenntnis: 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zM9 12a3 3 0 1 0 6 0a3 3 0 1 0-6 0',
  selbst: 'M4 20h4L19 9l-4-4L4 16zM14 6l4 4',
  termin_verschieben: 'M4 5h16v15H4zM4 10h16M8 3v4M16 3v4M9 15h6M13 13l2 2-2 2',
  weiterleiten: 'M14 5l7 7-7 7M21 12H9a6 6 0 0 0-6 6v1',
  // part 2 options
  bewilligen: 'M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0M8 12.5l3 3 5-6',
  ablehnen: 'M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0M9 9l6 6M15 9l-6 6',
  doc_text: 'M6 2.5h8l4.5 4.5v14.5H6zM14 2.5V7h4.5M9 12h6M9 15h6M9 18h4',
  doc_clip: 'M6 2.5h8l4.5 4.5v14.5H6zM14 2.5V7h4.5M10.5 11v5.5a1.5 1.5 0 0 0 3 0V10',
  doc_missing: 'M6 2.5h8l4.5 4.5v14.5H6zM14 2.5V7h4.5M10 12l4 4M14 12l-4 4',
  numbered: 'M10 6h11M10 12h11M10 18h11M4 4.5l1.5-1V9M4 9h3M4 14.5a1.5 1.5 0 0 1 3 0c0 1.5-3 2.5-3 4.5h3',
  euro: 'M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0M15.5 8.6a4 4 0 1 0 0 6.8M7.5 11h6M7.5 13.5h5',
  offer: 'M6 2.5h8l4.5 4.5v14.5H6zM14 2.5V7h4.5M9 12h6M9 15h4M13.5 18.5h2.5',
  // mail
  mail: 'M3 5h18v14H3zM3 6l9 7 9-7',
  clip: 'M20 11.5l-8.2 8.2a5 5 0 0 1-7.1-7.1l8.5-8.5a3.3 3.3 0 0 1 4.7 4.7l-8.5 8.5a1.7 1.7 0 0 1-2.4-2.4l7.8-7.8',
  pdf: 'M6 2.5h8l4.5 4.5v14.5H6zM14 2.5V7h4.5M9 13h6M9 16.5h6',
  // ui
  chevronDown: 'M6 9l6 6 6-6',
  chevronUp: 'M18 15l-6-6-6 6',
  check: 'M5 12.5l4.5 4.5L19 7.5',
  warning: 'M12 3L2 20h20zM12 10v4.5M12 17.2v.3',
  info: 'M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0M12 11v5.5M12 7.8v.3',
  calc: 'M6 2.5h12v19H6zM8.5 5.5h7v3.5h-7zM9 12.5h.01M12 12.5h.01M15 12.5h.01M9 15.5h.01M12 15.5h.01M15 15.5h.01M9 18.5h.01M12 18.5h.01M15 18.5h.01',
  note: 'M6 2.5h8l4.5 4.5v14.5H6zM14 2.5V7h4.5M9 12h6M9 15h6M9 18h4',
  close: 'M6 6l12 12M18 6L6 18',
  play: 'M7 4.5v15l12-7.5z',
  replay: 'M4 12a8 8 0 1 0 2.4-5.7M4 4.5V9h4.5',
};

/** Icon of an answer option by field and canonical value (fields without an entry get their icon from the view). */
export const OPTION_ICONS = {
  klasse: { sofort: 'sofort', heute: 'heute', diese_woche: 'diese_woche', ablegen: 'ablegen_box' },
  zustaendigkeit: { sg1: 'sg1', sg2: 'sg2', sg3: 'sg3', keine: 'keine' },
  schritt: {
    unterlagen_anfordern: 'unterlagen_anfordern', ablegen: 'kenntnis', selbst: 'selbst',
    termin_verschieben: 'termin_verschieben', weiterleiten: 'weiterleiten',
  },
  entscheidung: { bewilligen: 'bewilligen', ablehnen: 'ablehnen', nachfordern: 'unterlagen_anfordern' },
  unterlage: { antrag: 'doc_text', anlage1: 'doc_clip', anlage2: 'doc_clip', fehlt: 'doc_missing' },
};

const NS = 'http://www.w3.org/2000/svg';

/**
 * @param {string} name key of PATHS
 * @param {{size?: number, label?: string, className?: string, strokeWidth?: number}} o
 */
export function icon(name, { size = 24, label, className, strokeWidth = 1.8 } = {}) {
  const svg = document.createElementNS(NS, 'svg');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('width', String(size));
  svg.setAttribute('height', String(size));
  svg.setAttribute('fill', 'none');
  svg.setAttribute('stroke', 'currentColor');
  svg.setAttribute('stroke-width', String(strokeWidth));
  svg.setAttribute('stroke-linecap', 'round');
  svg.setAttribute('stroke-linejoin', 'round');
  svg.setAttribute('focusable', 'false');
  if (className) svg.setAttribute('class', className);
  if (label) {
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', label);
  } else {
    svg.setAttribute('aria-hidden', 'true');
  }
  const p = document.createElementNS(NS, 'path');
  p.setAttribute('d', PATHS[name] || '');
  svg.append(p);
  return svg;
}

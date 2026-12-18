// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Canonical items and fields, mirrors app/src/Content/Schema.php.

export const P_ITEMS = ['1-01', '1-02', '1-03', '1-04', '1-05', '1-06', '1-07', '1-08', '1-09', '1-10'];
export const P_FIELDS = ['klasse', 'zustaendigkeit', 'schritt'];
export const LATE_ITEM = '1-N';

export const URGENCY_FIELD = 'klasse';
export const F_ITEMS = ['2-1', '2-2', '2-3', '2-4', '2-5'];
export const F_FIELDS = ['entscheidung', 'nummer', 'unterlage'];
export const F_AMOUNT_FIELD = 'betrag';
export const F_AMOUNT_ITEMS = ['2-1', '2-2'];
export const V_ITEMS = ['3-1', '3-2', '3-3', '3-4', '3-5'];
export const V_FIELD = 'auswahl';
export const V_MULTI = ['3-1'];
export const PARTS = ['1', '2', '3'];
/** Base durations in seconds (fallback; the server sends them with the offline content). */
export const BASE_WINDOWS = { 1: 480, 2: 540, 3: 420 };

/** Canonical item => answer fields, in canonical order. */
export function answerFields() {
  const out = {};
  for (const i of P_ITEMS) out[i] = [...P_FIELDS];
  for (const i of F_ITEMS) out[i] = F_AMOUNT_ITEMS.includes(i) ? [...F_FIELDS, F_AMOUNT_FIELD] : [...F_FIELDS];
  for (const i of V_ITEMS) out[i] = [V_FIELD];
  return out;
}

/** Fields covered by the hash and the PDF (= answer fields). */
export function hashFields() {
  return answerFields();
}

export function partOf(item) {
  if (item === LATE_ITEM || P_ITEMS.includes(item)) return '1';
  if (F_ITEMS.includes(item)) return '2';
  if (V_ITEMS.includes(item)) return '3';
  return null;
}

/** Part 2 field with multiple choice ("Maßgebliche Nummer der Richtlinie"). */
export const F_MULTI_FIELD = 'nummer';

export function isMulti(item, field) {
  if (field === F_MULTI_FIELD) return F_ITEMS.includes(item);
  return field === V_FIELD && V_MULTI.includes(item);
}

/** Fixed value lists per field (hand-evaluation code), mirrors Schema::CODE_VALUES. */
export const CODE_VALUES = {
  klasse: ['sofort', 'heute', 'diese_woche', 'ablegen'],
  zustaendigkeit: ['sg1', 'sg2', 'sg3', 'keine'],
  schritt: ['selbst', 'weiterleiten', 'unterlagen_anfordern', 'termin_verschieben', 'ablegen'],
  entscheidung: ['bewilligen', 'ablehnen', 'nachfordern'],
  nummer: ['1', '2', '3', '4', '5', '6'],
  unterlage: ['antrag', 'anlage1', 'anlage2', 'fehlt'],
  betrag: ['b1', 'b2', 'b3', 'b4'],
  auswahl: ['a', 'b', 'c', 'd'],
  auswahl_amount: ['g1', 'g2', 'g3', 'g4'],
};
export const V_AMOUNT_ITEMS = ['3-3', '3-4'];

export function codeValues(item, field) {
  if (field === V_FIELD && V_AMOUNT_ITEMS.includes(item)) return CODE_VALUES.auswahl_amount;
  return CODE_VALUES[field] || [];
}

/** Options of an item field from the public content. */
export function options(content, item, field) {
  const part = partOf(item);
  let raw = null;
  if (part === '1') raw = content.teil1.fields[field]?.options;
  else if (part === '2') {
    if (field === F_AMOUNT_FIELD) raw = content.teil2.cases.find((c) => c.id === item)?.amounts?.options;
    else raw = content.teil2.fields[field]?.options;
  } else if (part === '3') raw = content.teil3.questions.find((q) => q.id === item)?.options;
  return raw || [];
}

export function fieldLabel(content, item, field) {
  const part = partOf(item);
  if (part === '1') return content.teil1.fields[field]?.label || field;
  if (part === '2') {
    if (field === F_AMOUNT_FIELD) return content.teil2.cases.find((c) => c.id === item)?.amounts?.label || field;
    return content.teil2.fields[field]?.label || field;
  }
  return field;
}

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Part 2: applications (Antragsbearbeitung) in the layout "Arbeitsplatz":
// cases as a mail list | warning field, the application as an e-mail with the enclosures as attachment tabs,
// "Ihre Entscheidung" | instructions with the guideline, calculator, notepad.

import { t } from '../i18n/de.js';
import { F_ITEMS, F_FIELDS, F_AMOUNT_FIELD, fieldLabel, isMulti } from '../schema.js';
import { shuffleFor } from '../shuffle.js';
import { fieldOptions } from './common.js';
import { mailCard, mailEntryBody } from './workplace-ui.js';
import { renderListPart } from './workplace.js';

/** Icons of the options that have no own icon per value (number of the guideline, amounts). */
const FIELD_ICONS = { nummer: () => 'numbered', [F_AMOUNT_FIELD]: () => 'euro' };

/**
 * A case as an e-mail: the application text is the message (tab "Antrag"),
 * the enclosures are attachments (tabs "Anlage 1", "Anlage 2" with a paper clip).
 * @param {{title:string, from?:string, received?:string, docs:{antrag:string, anlage1?:string, anlage2?:string}}} c
 */
export function caseMessage(c) {
  return {
    from: c.from || t('f.applicant'),
    received: c.received || '',
    // the subject keeps "Fall n: …" because the instructions refer to the case numbers
    subject: c.title,
    body: c.docs.antrag,
    attachments: ['anlage1', 'anlage2'].filter((k) => c.docs[k]).map((k) => ({
      tab: t(`docTabs.${k}`),
      name: `${t(`docTabs.${k}`)}.pdf`,
      text: c.docs[k],
    })),
  };
}

/** Mail card of a case; starts on the tab "Antrag". */
export function caseMailCard(c, { index = 0, total = 1, onPrev = null, onNext = null, exampleNote } = {}) {
  return mailCard({
    message: caseMessage(c),
    messageLabel: t('docTabs.antrag'),
    position: t('f.position', { n: index + 1, total }),
    prevLabel: t('f.prev'),
    nextLabel: t('f.next'),
    onPrev,
    onNext,
    exampleNote,
  });
}

/** Answer groups of a case: decision, number of the guideline, decisive document, amount (cases 1 and 2 only). */
export function caseGroupSpecs(ctx, item, hasAmount) {
  const F = ctx.content.teil2.fields;
  const spec = (field) => ({
    field,
    legend: fieldLabel(ctx.content, item, field),
    options: fieldOptions(ctx, item, field, !!F[field]?.fixedOrder),
    ...(FIELD_ICONS[field] ? { icons: FIELD_ICONS[field] } : {}),
    // "Maßgebliche Nummer der Richtlinie" allows several numbers
    ...(isMulti(item, field) ? { multi: true, hint: t('f.numberHint') } : {}),
  });
  const groups = [spec('entscheidung'), spec('nummer'), spec('unterlage')];
  if (hasAmount) groups.push(spec(F_AMOUNT_FIELD));
  return groups;
}

export function renderAntrag(root, ctx) {
  const F = ctx.content.teil2;
  const byId = Object.fromEntries(F.cases.map((c) => [c.id, c]));
  const fieldsOf = (item) => (byId[item].amounts ? [...F_FIELDS, F_AMOUNT_FIELD] : F_FIELDS);
  return renderListPart(root, ctx, {
    part: '2',
    items: shuffleFor(F_ITEMS, ctx.seed, 'teil2'),
    uiKey: 'fSelected',
    listTitle: t('cases'),
    countKey: 'f.decided',
    statusKeys: 'f',
    warnOpenKey: 'f.warnOpen',
    warnDoneKey: 'f.warnAllDone',
    answerTitle: t('decision'),
    nextLabel: t('f.next'),
    reasonKey: 'finish.reason2',
    mainLabel: t('documents'),
    entryOf: (item) => ({ id: item, ...caseMessage(byId[item]) }),
    entryBody: mailEntryBody,
    fieldsOf,
    groupsOf: (item) => caseGroupSpecs(ctx, item, !!byId[item].amounts),
    docCard: (item, nav) => caseMailCard(byId[item], nav),
  });
}

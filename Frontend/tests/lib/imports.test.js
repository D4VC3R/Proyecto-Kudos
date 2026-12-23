import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  getImportProgress,
  getNextDoubtfulPage,
  getUniqueRows,
  hasEnoughImported,
  IMPORT_ROWS_PER_PAGE,
  IMPORT_SERVICES,
} from '../../src/features/imports/imports.js';

const counts = { pending: 6, found: 10, doubtful: 2, not_found: 1, already_rated: 1, imported: 0, not_imported: 0 };

test('cada servicio tiene tres pasos como mucho', () => {
  for (const { name, steps } of IMPORT_SERVICES) assert.ok(steps.length >= 1 && steps.length <= 3, name);
});

test('al buscar, lo hecho es todo lo que ya no está pendiente', () => {
  assert.deepEqual(getImportProgress({ status: 'matching', counts }), { done: 14, total: 20 });
});

test('al guardar, solo cuentan las encontradas', () => {
  const importing = { ...counts, pending: 0, found: 4, imported: 5, not_imported: 1 };
  assert.deepEqual(getImportProgress({ status: 'importing', counts: importing }), { done: 6, total: 10 });
});

test('las valoraciones para saltarse la votación rápida se suman entre importaciones', () => {
  assert.equal(hasEnoughImported([]), false);
  assert.equal(hasEnoughImported([{ counts: { imported: 4 } }]), false);
  assert.equal(hasEnoughImported([{ counts: { imported: 2 } }, { counts: { imported: 3 } }]), true);
});

const page = (from, length, extra) => ({ data: Array.from({ length }, (_, index) => ({ row: from + index, ...extra })) });

test('la página siguiente de dudosas cuenta solo las que quedan por elegir', () => {
  const pending = page(1, IMPORT_ROWS_PER_PAGE);
  assert.equal(getNextDoubtfulPage([pending]), 2);

  // Una elegida ya no está en la API: la primera página trae ahora una nueva, y las demás se repiten.
  pending.data[0].choice = null;
  assert.equal(getNextDoubtfulPage([pending]), 1);
  assert.equal(getUniqueRows([pending, page(2, IMPORT_ROWS_PER_PAGE)]).length, IMPORT_ROWS_PER_PAGE + 1);
});

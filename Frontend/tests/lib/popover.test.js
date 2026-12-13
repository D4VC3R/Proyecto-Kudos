import { test } from 'node:test';
import assert from 'node:assert/strict';
import { menuPosition, sheetPosition, supportsInvokerCommands, supportsPopover } from '../../src/lib/popover.js';

const viewport = { width: 1000, height: 800 };
const panel = { width: 200, height: 150 };
// Botón de 40 × 40 con la esquina superior izquierda en (x, y).
const button = (x, y) => ({ left: x, right: x + 40, top: y, bottom: y + 40 });

test('por defecto va debajo del botón y alineado por la derecha con él', () => {
  assert.deepEqual(menuPosition({ anchor: button(500, 100), panel, viewport }), { left: 340, top: 148 });
});

test('si por la derecha se sale por la izquierda, se alinea por la izquierda del botón', () => {
  assert.deepEqual(menuPosition({ anchor: button(20, 100), panel, viewport }), { left: 20, top: 148 });
});

test('nunca queda a menos del margen de los bordes', () => {
  // Pegado al borde izquierdo: ni alineado por la izquierda del botón cabe sin tocar el borde.
  assert.equal(menuPosition({ anchor: button(0, 100), panel, viewport }).left, 8);
  // Más ancho que el hueco a la derecha del botón alineado por la izquierda: se recoloca dentro.
  const wide = { width: 990, height: 150 };
  assert.equal(menuPosition({ anchor: button(4, 100), panel: wide, viewport }).left, 8);
});

test('si no cabe debajo y sí encima, se abre hacia arriba', () => {
  assert.equal(menuPosition({ anchor: button(500, 700), panel, viewport }).top, 542);
});

test('si no cabe en ningún lado, se queda debajo', () => {
  const tall = { width: 200, height: 500 };
  assert.equal(menuPosition({ anchor: button(500, 300), panel: tall, viewport }).top, 348);
});

test('respeta la separación pedida', () => {
  assert.equal(menuPosition({ anchor: button(500, 100), panel, viewport, gap: 4 }).top, 144);
});

test('el panel a todo el ancho va justo bajo la cabecera', () => {
  const header = { left: 0, right: 1000, top: 0, bottom: 64 };
  assert.deepEqual(sheetPosition({ anchor: header, viewport }), { left: 0, top: 64, width: 1000 });
});

test('sin DOM no hay popover ni invoker commands', () => {
  assert.equal(supportsPopover(), false);
  assert.equal(supportsInvokerCommands(), false);
});

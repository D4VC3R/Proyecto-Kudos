import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createPrefetchIntent } from '../../src/features/items/prefetchIntent.js';

// Temporizadores de mentira: `tick()` dispara los pendientes.
const setup = () => {
  const timers = new Map();
  let next = 0;
  let calls = 0;
  const { handlers, cancel } = createPrefetchIntent(() => { calls += 1; }, {
    delay: 100,
    schedule: (callback) => {
      next += 1;
      timers.set(next, callback);
      return next;
    },
    unschedule: (id) => timers.delete(id),
  });
  const tick = () => {
    const pending = [...timers.values()];
    timers.clear();
    pending.forEach((callback) => callback());
  };
  return { handlers, cancel, tick, calls: () => calls, pending: () => timers.size };
};

const mouse = { pointerType: 'mouse' };
const touch = { pointerType: 'touch' };
const pen = { pointerType: 'pen' };

test('el ratón posado precarga cuando pasa el retraso de intención', () => {
  const intent = setup();
  intent.handlers.onPointerEnter(mouse);
  assert.equal(intent.calls(), 0);
  intent.tick();
  assert.equal(intent.calls(), 1);
});

test('el ratón que solo cruza la tarjeta no precarga', () => {
  const intent = setup();
  intent.handlers.onPointerEnter(mouse);
  intent.handlers.onPointerLeave(mouse);
  intent.tick();
  assert.equal(intent.calls(), 0);
});

test('pulsar con el ratón o el lápiz precarga en el momento', () => {
  const intent = setup();
  intent.handlers.onPointerEnter(mouse);
  intent.handlers.onPointerDown(mouse);
  assert.equal(intent.calls(), 1);
  // La espera del pointerenter se descarta: no se pide dos veces.
  intent.tick();
  assert.equal(intent.calls(), 1);

  const withPen = setup();
  withPen.handlers.onPointerDown(pen);
  assert.equal(withPen.calls(), 1);
});

test('el foco precarga tras el retraso y perderlo lo descarta', () => {
  const kept = setup();
  kept.handlers.onFocus();
  kept.tick();
  assert.equal(kept.calls(), 1);

  const lost = setup();
  lost.handlers.onFocus();
  lost.handlers.onBlur();
  lost.tick();
  assert.equal(lost.calls(), 0);
});

test('con el dedo, pointerenter no cuenta como intención', () => {
  const intent = setup();
  intent.handlers.onPointerEnter(touch);
  assert.equal(intent.pending(), 0);
  intent.tick();
  assert.equal(intent.calls(), 0);
});

test('desplazarse con el dedo no precarga: el pointercancel llega antes del retraso', () => {
  const intent = setup();
  intent.handlers.onPointerEnter(touch);
  intent.handlers.onPointerDown(touch);
  assert.equal(intent.calls(), 0);
  intent.handlers.onPointerCancel(touch);
  intent.tick();
  assert.equal(intent.calls(), 0);
});

test('el dedo apoyado precarga cuando pasa el retraso', () => {
  const intent = setup();
  intent.handlers.onPointerDown(touch);
  intent.tick();
  assert.equal(intent.calls(), 1);
});

test('cancel descarta la espera pendiente', () => {
  const intent = setup();
  intent.handlers.onPointerEnter(mouse);
  intent.cancel();
  intent.tick();
  assert.equal(intent.calls(), 0);
});

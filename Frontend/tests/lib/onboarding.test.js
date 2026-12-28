import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getNextStep, getSteps, needsOnboarding } from '../../src/features/onboarding/onboarding.js';
import { getGroupTexts } from '../../src/features/onboarding/onboardingSummary.js';

test('se muestra a una cuenta sin intereses', () => {
  assert.equal(needsOnboarding({ interests: [] }), true);
});

test('no se muestra si ya tiene intereses', () => {
  assert.equal(needsOnboarding({ interests: [{ id: 1 }] }), false);
});

test('no se muestra sin el campo interests', () => {
  assert.equal(needsOnboarding({}), false);
});

test('no se muestra con interests nulo', () => {
  assert.equal(needsOnboarding({ interests: null }), false);
});

test('a medias se vuelve a mostrar aunque ya haya intereses, y hecho o saltado no', () => {
  assert.equal(needsOnboarding({ interests: ['series'] }, { step: 'social' }), true);
  assert.equal(needsOnboarding({ interests: [] }, { step: 'summary' }), false);
});

test('los pasos van en orden, y desde una comparación solo están los de comparar', () => {
  const steps = getSteps(false);
  assert.deepEqual(steps.map((step) => getNextStep(steps, step, false)), ['import', 'rating', 'social', 'summary', null]);
  assert.deepEqual(getSteps(true), ['interests', 'rating']);
  assert.deepEqual(getSteps(true, 'rating'), ['interests', 'rating']);
});

test('desde una comparación, pedir un paso que no está en ella abre el recorrido completo', () => {
  for (const step of ['import', 'social', 'summary']) assert.deepEqual(getSteps(true, step), getSteps(false));
});

test('con títulos para el ADN no se pasa por la votación rápida', () => {
  assert.equal(getNextStep(getSteps(false), 'import', true), 'social');
  assert.equal(getNextStep(getSteps(true), 'interests', true), null);
});

test('el resumen dice que hay que activar «Almas gemelas» solo si no lo está', () => {
  assert.match(getGroupTexts({ soulmates_enabled: false }).social, /activa «Almas gemelas»/);
  assert.doesNotMatch(getGroupTexts({ soulmates_enabled: true }).social, /activa/);
});

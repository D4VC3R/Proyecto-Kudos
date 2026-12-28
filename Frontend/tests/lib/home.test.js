import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getDnaText, getForYouRows, getGettingStartedPoints, getSoulmatesText, getUnreadText } from '../../src/features/home/home.js';

const items = [{ id: 'i1' }];

test('getForYouRows titula cada fila según su motivo', () => {
  const rows = getForYouRows([
    { reason: 'rating', because: { id: 'a', name: 'Alien' }, items },
    { reason: 'wishlist', because: { id: 'b', name: 'Kioto' }, items },
    { reason: 'affinity', because: null, items },
    { reason: 'popular', because: null, items },
  ]);

  assert.deepEqual(rows, [
    { key: 'a', title: 'Porque te gustó', because: 'Alien', items },
    { key: 'b', title: 'Porque quieres ver', because: 'Kioto', items },
    { key: 'affinity', title: 'A tus almas gemelas les encanta…', because: null, items },
    { key: 'popular', title: 'Populares', because: null, items },
  ]);
});

test('getForYouRows omite las filas sin ítems y acepta una portada sin grupos', () => {
  assert.deepEqual(getForYouRows([{ reason: 'wishlist', because: { id: 'b', name: 'Kioto' }, items: [] }]), []);
  assert.deepEqual(getForYouRows(undefined), []);
});

test('getDnaText cuenta lo que falta o dice el arquetipo', () => {
  assert.equal(getDnaText({ dna: undefined, isError: false }), null);
  assert.equal(getDnaText({ dna: { missing: 3, archetype: null }, isError: false }), 'Te faltan 3 títulos para tener tu ADN');
  assert.equal(getDnaText({ dna: { missing: 0, archetype: { name: 'Gusto equilibrado' } }, isError: false }), 'Tu arquetipo: Gusto equilibrado');
  assert.equal(getDnaText({ dna: undefined, isError: true }), 'Lo que dicen tus notas de ti');
});

test('getSoulmatesText invita a activarlas, dice lo que falta o cuántas personas hay', () => {
  const activated = (meta) => getSoulmatesText({ isActivated: true, meta, isError: false });

  assert.equal(getSoulmatesText({ isActivated: undefined, meta: undefined, isError: false }), null);
  assert.equal(getSoulmatesText({ isActivated: false, meta: undefined, isError: false }), 'Actívalo y verás gente con tus gustos');
  assert.equal(activated(undefined), null);
  assert.equal(activated({ missing_votes: 1, total: 0 }), 'Te falta 1 título para encontrarlas');
  assert.equal(activated({ missing_votes: 0, total: 0 }), 'Nadie nuevo con tus gustos por ahora');
  assert.equal(activated({ missing_votes: 0, total: 1 }), '1 persona con tus gustos');
  assert.equal(activated({ missing_votes: 0, total: 12 }), '12 personas con tus gustos');
  assert.equal(getSoulmatesText({ isActivated: undefined, meta: undefined, isError: true }), 'Gente con tus gustos');
});

test('getUnreadText solo tiene texto si hay mensajes sin leer', () => {
  assert.equal(getUnreadText(undefined), null);
  assert.equal(getUnreadText(0), null);
  assert.equal(getUnreadText(1), '1 mensaje sin leer');
  assert.equal(getUnreadText(4), '4 mensajes sin leer');
});

const NEW_ACCOUNT = {
  profile: { interests: [], watch_provider_ids: [], social_settings_decided: false },
  dna: { missing: 10 },
  imports: [],
  providers: undefined,
};
const doneByPath = (data) => Object.fromEntries(getGettingStartedPoints(data).map(({ to, isDone }) => [to, isDone]));

test('getGettingStartedPoints de una cuenta nueva: todo pendiente y sin plataformas', () => {
  assert.deepEqual(doneByPath(NEW_ACCOUNT), {
    '/onboarding?step=interests': false,
    '/descubrir': false,
    '/importar': false,
    '/onboarding?step=social': false,
  });
});

test('getGettingStartedPoints marca cada punto con lo que ya se ha hecho', () => {
  assert.deepEqual(doneByPath({
    profile: { interests: ['series'], watch_provider_ids: [8], social_settings_decided: true },
    dna: { missing: 0 },
    imports: [{ counts: { imported: 0 } }, { counts: { imported: 12 } }],
    providers: [{ id: 8 }],
  }), {
    '/onboarding?step=interests': true,
    '/descubrir': true,
    '/importar': true,
    '/onboarding?step=social': true,
    '/profile/settings#platforms': true,
  });
});

test('getGettingStartedPoints solo pide plataformas a quien ve películas o series, y si hay catálogo', () => {
  const withInterests = (interests, providers) => doneByPath({ ...NEW_ACCOUNT, profile: { ...NEW_ACCOUNT.profile, interests }, providers });

  assert.equal(withInterests(['peliculas'], [{ id: 8 }])['/profile/settings#platforms'], false);
  assert.ok(!('/profile/settings#platforms' in withInterests(['videojuegos'], [{ id: 8 }])));
  assert.ok(!('/profile/settings#platforms' in withInterests(['peliculas'], [])));
});

test('getGettingStartedPoints omite el punto cuya petición ha fallado', () => {
  const points = doneByPath({ ...NEW_ACCOUNT, dna: undefined, imports: undefined });
  assert.deepEqual(Object.keys(points), ['/onboarding?step=interests', '/onboarding?step=social']);
});

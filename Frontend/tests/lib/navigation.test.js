import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getActiveSection } from '../../src/components/layout/navigation.js';

const cases = {
  '/': 'home',
  '/descubrir': 'discover',
  '/series/descubrir': 'discover',
  '/buscar': 'search',
  '/ranking': 'ranking',
  '/profile': 'my-kudos',
  '/profile/votes': 'my-kudos',
  '/wishlist': 'my-kudos',
  '/mis-listas/7': 'my-kudos',
  '/importar': 'my-kudos',
  '/almas-gemelas': 'my-kudos',
  '/conexiones': 'my-kudos',
  '/mensajes/7': 'my-kudos',
  '/siguiendo': 'my-kudos',
  '/tus-kudos': 'my-kudos',
  '/admin/users': 'my-kudos',
};

for (const [pathname, section] of Object.entries(cases)) {
  test(`${pathname} es de la sección ${section}`, () => {
    assert.equal(getActiveSection(pathname), section);
  });
}

test('una categoría, una ficha y las páginas sueltas no son de ninguna sección', () => {
  for (const pathname of ['/series', '/series/explore', '/series/item/1', '/listas/mis-listas', '/privacidad', '/login']) {
    assert.equal(getActiveSection(pathname), null, pathname);
  }
});

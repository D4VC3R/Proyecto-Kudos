import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isSearchShortcut, isTextField } from '../../src/lib/shortcuts.js';

const press = (overrides) => ({ key: 'k', ctrlKey: false, metaKey: false, altKey: false, shiftKey: false, repeat: false, ...overrides });

test('Ctrl+K y ⌘K son el atajo del buscador, también con las mayúsculas activadas', () => {
  assert.equal(isSearchShortcut(press({ ctrlKey: true })), true);
  assert.equal(isSearchShortcut(press({ metaKey: true })), true);
  assert.equal(isSearchShortcut(press({ key: 'K', ctrlKey: true })), true);
});

test('otra tecla, otro modificador o mantenerla pulsada no lo son', () => {
  assert.equal(isSearchShortcut(press()), false);
  assert.equal(isSearchShortcut(press({ key: 'j', ctrlKey: true })), false);
  assert.equal(isSearchShortcut(press({ ctrlKey: true, shiftKey: true })), false);
  assert.equal(isSearchShortcut(press({ ctrlKey: true, altKey: true })), false);
  assert.equal(isSearchShortcut(press({ ctrlKey: true, metaKey: true })), false);
  assert.equal(isSearchShortcut(press({ ctrlKey: true, repeat: true })), false);
  // El autocompletado del navegador lanza `keydown` sin `key`.
  assert.equal(isSearchShortcut({ ctrlKey: true, metaKey: false }), false);
});

test('se escribe en los campos de texto, las áreas y lo editable, no en una casilla ni en un botón', () => {
  assert.equal(isTextField({ tagName: 'INPUT', type: 'search' }), true);
  assert.equal(isTextField({ tagName: 'INPUT', type: 'email' }), true);
  assert.equal(isTextField({ tagName: 'TEXTAREA' }), true);
  assert.equal(isTextField({ tagName: 'DIV', isContentEditable: true }), true);
  assert.equal(isTextField({ tagName: 'INPUT', type: 'checkbox' }), false);
  assert.equal(isTextField({ tagName: 'BUTTON' }), false);
  assert.equal(isTextField(null), false);
});

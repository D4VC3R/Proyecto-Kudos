import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  announcement, appendMessages, draftWithPhrase, flattenMessages, formatMessageTime, lastPosition, MESSAGE_MAX_LENGTH,
  messageExcerpt, messagesPage, messageSummary, openingPhrases, removeMessage, sendErrorText, withItemVote,
} from '../../src/features/chat/chat.js';

const message = (position) => ({ id: `m${position}`, position });
const page = (...positions) => ({ data: positions.map(message), meta: { has_more: false } });
const positions = (data) => flattenMessages(data.pages).map(({ position }) => position);

test('las páginas, que llegan de la más nueva a la más vieja, se leen en orden', () => {
  assert.deepEqual(positions({ pages: [page(5, 6), page(3, 4), page(1, 2)] }), [1, 2, 3, 4, 5, 6]);
});

test('la última posición de una conversación vacía es 0', () => {
  assert.equal(lastPosition([]), 0);
  assert.equal(lastPosition([message(1), message(4)]), 4);
});

test('los mensajes nuevos van al final y no se repiten los que ya estaban', () => {
  const data = { pages: [page(3, 4), page(1, 2)], pageParams: [undefined, 3] };
  const updated = appendMessages(data, [message(4), message(5)]);
  assert.deepEqual(positions(updated), [1, 2, 3, 4, 5]);
  assert.deepEqual(updated.pageParams, data.pageParams);
  // La misma referencia: sin novedades no se vuelve a pintar.
  assert.equal(appendMessages(data, [message(4)]), data);
});

test('se quita un mensaje de cualquiera de las páginas', () => {
  assert.deepEqual(positions(removeMessage({ pages: [page(3, 4), page(1, 2)] }, 'm2')), [1, 3, 4]);
});

test('los mensajes anteriores se siguen pidiendo aunque se borren todos los de la página más antigua', () => {
  const oldest = messagesPage({ data: [message(31)], meta: { has_more: true } });
  assert.equal(removeMessage({ pages: [oldest] }, 'm31').pages[0].before, 31);
  assert.equal(messagesPage({ data: [message(1)], meta: { has_more: false } }).before, undefined);
});

test('una frase sustituye a otra, se añade a lo escrito y no pasa del máximo', () => {
  assert.equal(draftWithPhrase('Una', 'Otra', ['Una', 'Otra']), 'Otra');
  assert.equal(draftWithPhrase('Hola.', 'Otra', ['Una', 'Otra']), 'Hola. Otra');
  assert.equal(draftWithPhrase('a'.repeat(MESSAGE_MAX_LENGTH - 2), 'Otra', ['Otra']).length, MESSAGE_MAX_LENGTH);
});

test('hay una frase para empezar por cada coincidencia, tres como mucho', () => {
  const titles = ['Dune', 'Arcane', 'Celeste', 'Roma'].map((name) => ({ name }));
  assert.deepEqual(openingPhrases([]), []);
  assert.equal(openingPhrases(titles.slice(0, 1)).length, 1);
  const phrases = openingPhrases(titles);
  assert.equal(phrases.length, 3);
  phrases.forEach((phrase, index) => assert.ok(phrase.includes(`«${titles[index].name}»`)));
});

test('de un mensaje largo se da solo el principio', () => {
  assert.equal(messageExcerpt({ body: 'Hola' }), 'Hola');
  assert.equal(messageExcerpt({ body: 'a'.repeat(60) }), `${'a'.repeat(40)}…`);
});

test('una recomendación se resume con su título, y sin él si la ficha ya no está', () => {
  const item = { name: 'Dune' };
  assert.equal(messageSummary({ body: '', item }), 'Te recomiendo «Dune»');
  assert.equal(messageSummary({ body: 'Te va a gustar', item }), 'Te recomiendo «Dune». Te va a gustar');
  assert.equal(messageSummary({ body: 'Te va a gustar', item: null }), 'Te va a gustar');
  assert.equal(messageSummary({ body: '', item: null }), 'Un título recomendado');
});

test('el voto llega a todos los mensajes que recomiendan el título, y solo a ellos', () => {
  const messages = [{ id: 'm1', item: { id: 'a' } }, { id: 'm2', item: null }, { id: 'm3', item: { id: 'b' } }, { id: 'm4', item: { id: 'a' } }];
  const updated = withItemVote({ pages: [{ data: messages }] }, 'a', { type: 'want' });
  assert.deepEqual(flattenMessages(updated.pages).map(({ item }) => item?.user_vote?.type), ['want', undefined, undefined, 'want']);
});

test('se leen los mensajes que llegan o, si son muchos, cuántos son', () => {
  const arrived = ['Hola', '¿Qué tal?', 'Yo bien', '¿Estás?'].map((body) => ({ body }));
  assert.equal(announcement(arrived.slice(0, 2), 'Ana'), 'Ana: Hola. Ana: ¿Qué tal?');
  assert.equal(announcement(arrived, 'Ana'), '4 mensajes nuevos de Ana');
});

test('de un envío fallido se da el motivo de la API solo si es un 4xx', () => {
  const generic = 'No se ha podido enviar. Comprueba tu conexión e inténtalo de nuevo.';
  assert.equal(sendErrorText({ status: 429, message: 'Espera un minuto.' }), 'Espera un minuto.');
  assert.equal(sendErrorText({ status: 0, message: 'Network Error' }), generic);
  assert.equal(sendErrorText({ status: 502, message: 'Request failed with status code 502' }), generic);
});

test('la hora lleva el día si no es de hoy, y el año si no es de este', () => {
  const now = new Date(2026, 11, 22, 18, 0);
  assert.equal(formatMessageTime(new Date(2026, 11, 22, 9, 5).toISOString(), now), '09:05');
  assert.equal(formatMessageTime(new Date(2026, 11, 20, 9, 5).toISOString(), now), '20 dic, 09:05');
  assert.equal(formatMessageTime(new Date(2025, 0, 3, 9, 5).toISOString(), now), '3 ene 2025, 09:05');
});

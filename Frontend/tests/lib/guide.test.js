import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import test from 'node:test';

const BACKEND_CONFIG = new URL('../../../Backend/config/', import.meta.url);
const GUIDE = readFileSync(new URL('../../src/features/guide/HowItWorksPage.jsx', import.meta.url), 'utf8');

// Número del primer `'clave' => N` de un archivo de configuración, o del primero tras `after`.
const readNumber = (source, key, after = '') => {
  const start = source.indexOf(after);
  assert.notEqual(start, -1, `No está ${after}`);
  const match = source.slice(start).match(new RegExp(`'${key}'\\s*=>\\s*(\\d+)`));
  assert.ok(match, `No está ${key}`);
  return Number(match[1]);
};

// «1.000», como en los textos.
const format = (number) => String(number).replace(/\B(?=(\d{3})+$)/g, '.');

test('guide_figures_match_the_backend_config', (t) => {
  // El contenedor del frontend solo monta Frontend/; el CI descarga el repositorio entero y aquí no se salta.
  if (!existsSync(BACKEND_CONFIG) && !process.env.CI) {
    t.skip('Backend/config no está montado en este entorno');
    return;
  }

  const [kudos, dna, affinity] = ['kudos', 'dna', 'affinity'].map((name) => readFileSync(new URL(`${name}.php`, BACKEND_CONFIG), 'utf8'));
  const reward = (key) => format(readNumber(kudos, key, "'rewards' =>"));
  const level = (name) => `${name} (${format(readNumber(kudos, name, "'levels' =>"))})`;
  const milestones = kudos.match(/'rating_milestones' => \[([^\]]*)\]/)[1].match(/\d+(?= =>)/g);

  const expected = [
    `por primera vez: ${format(readNumber(kudos, 'reward', "'voting' =>"))} kudos, y ${reward('wishlist_rated')} más`,
    `Estrenarte en una categoría: ${reward('first_rating_in_category')}.`,
    `Escribir una reseña: ${reward('review')}.`,
    `Conectar con alguien: ${reward('connection')} para cada uno.`,
    `Completar tu perfil con foto y biografía: ${reward('profile_completed')}.`,
    `Tu primera importación de notas: ${reward('first_import')}.`,
    `Que se acepte un título que has propuesto: ${reward('proposal_accepted')}.`,
    `Hay más al llegar a ${milestones.slice(0, 3).join(', ')} o más votos`,
    `${level('Aficionado')}, ${level('Entendido')}, ${level('Crítico')} y ${level('Leyenda')}`,
    `cuando has valorado ${readNumber(dna, 'min_titles')} títulos`,
    `al menos ${readNumber(affinity, 'min_common')} títulos valorados por los dos`,
    `hasta ${format(readNumber(kudos, 'max_rows'))} filas`,
    `hasta ${readNumber(kudos, 'max_items', "'lists' =>")} títulos cada una`,
  ];
  expected.forEach((text) => assert.ok(GUIDE.includes(text), `«Cómo funciona» debe decir «${text}»`));
});

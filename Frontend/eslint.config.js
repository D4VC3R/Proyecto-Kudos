import reactHooks from 'eslint-plugin-react-hooks';
import jsxA11y from 'eslint-plugin-jsx-a11y';

const a11y = jsxA11y.flatConfigs.recommended.rules;
// Baja una regla de jsx-a11y a 'warn' conservando las opciones de `recommended` (sin ellas, la regla se vuelve más estricta).
const warn = (rule) => ['warn', ...[].concat(a11y[rule]).slice(1)];

// Solo reglas de hooks y de accesibilidad: ni formato ni estilo, para no reescribir el código existente.
export default [
  { ignores: ['dist/**'] },
  {
    ...jsxA11y.flatConfigs.recommended,
    files: ['src/**/*.{js,jsx}'],
    languageOptions: {
      ...jsxA11y.flatConfigs.recommended.languageOptions,
      ecmaVersion: 'latest',
      sourceType: 'module',
      parserOptions: { ecmaFeatures: { jsx: true } },
    },
    plugins: { ...jsxA11y.flatConfigs.recommended.plugins, 'react-hooks': reactHooks },
    rules: {
      ...jsxA11y.flatConfigs.recommended.rules,
      'react-hooks/rules-of-hooks': 'error',
      'react-hooks/exhaustive-deps': 'warn',
      // Estas reglas señalan patrones deliberados (foco inicial en diálogos y pasos de votación, regiones
      // desplazables enfocables con teclado, escucha de teclas en el fondo del modal y en el buscador);
      // quitarlos cambiaría el comportamiento o el marcado, así que avisan sin bloquear.
      'jsx-a11y/no-autofocus': warn('jsx-a11y/no-autofocus'),
      'jsx-a11y/no-noninteractive-tabindex': warn('jsx-a11y/no-noninteractive-tabindex'),
      'jsx-a11y/no-static-element-interactions': warn('jsx-a11y/no-static-element-interactions'),
      'jsx-a11y/click-events-have-key-events': warn('jsx-a11y/click-events-have-key-events'),
      'jsx-a11y/no-noninteractive-element-interactions': warn('jsx-a11y/no-noninteractive-element-interactions'),
    },
  },
];

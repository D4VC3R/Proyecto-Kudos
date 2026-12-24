// Kudos ganados con una acción y movimientos de «Tus kudos». Los motivos ya vienen redactados de la API.
const REASONS = new Intl.ListFormat('es');

// Clave de día en la zona horaria del navegador («2026-12-24»).
const dayKey = (date) => date.toLocaleDateString('en-CA');

/** Lo ganado de una vez, en una línea: «Título valorado y primera valoración en Series». */
export const joinRewardLabels = (rewards) => REASONS.format(
  rewards.map(({ label }, index) => (index === 0 ? label : label.charAt(0).toLowerCase() + label.slice(1))),
);

/** Los movimientos, ya ordenados, repartidos por día: `[{ day, title, movements }]`. */
export const groupByDay = (movements, now = new Date()) => {
  const yesterday = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
  const relative = { [dayKey(now)]: 'Hoy', [dayKey(yesterday)]: 'Ayer' };

  return movements.reduce((days, movement) => {
    const date = new Date(movement.created_at);
    const day = dayKey(date);
    if (days.at(-1)?.day !== day) {
      days.push({
        day,
        title: relative[day] ?? date.toLocaleDateString('es-ES', { day: 'numeric', month: 'long', year: 'numeric' }),
        movements: [],
      });
    }
    days.at(-1).movements.push(movement);
    return days;
  }, []);
};

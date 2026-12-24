const KINDS = ['level_reached', 'badge_earned'];

// Las fechas de la API están todas en UTC y con el mismo formato: se comparan como texto.

/** Los avisos de nivel e insignia sin leer posteriores a `seenUntil`. */
export const getNewAchievements = (notifications, seenUntil) => notifications.filter(
  ({ kind, is_read: isRead, created_at: createdAt }) => KINDS.includes(kind) && !isRead && createdAt > seenUntil,
);

/** La fecha más reciente entre `seenUntil` y las de los avisos. El listado pone antes los no leídos: no es la del primero. */
export const getLatestDate = (notifications, seenUntil) => notifications.reduce(
  (latest, { created_at: createdAt }) => (createdAt > latest ? createdAt : latest),
  seenUntil,
);

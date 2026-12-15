// Agrupación de la wishlist por fecha de lanzamiento.

// Fecha local de hoy en formato YYYY-MM-DD, comparable como texto con `released_at`.
export const getTodayDateString = (date = new Date()) => {
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${date.getFullYear()}-${month}-${day}`;
};

// Sin fecha o con fecha de hoy o anterior: ya disponible.
export const isReleased = (releasedAt, today = getTodayDateString()) => !releasedAt || releasedAt <= today;

// Separa los votos `want` en "Ya disponible" (orden de alta, el de la API) y "Próximamente" (por fecha de lanzamiento, el más cercano primero).
export const splitWishlistByRelease = (votes = [], today = getTodayDateString()) => {
  const available = [];
  const upcoming = [];
  for (const vote of votes) {
    (isReleased(vote?.item?.released_at, today) ? available : upcoming).push(vote);
  }
  upcoming.sort((a, b) => a.item.released_at.localeCompare(b.item.released_at));
  return { available, upcoming };
};

// Voto que recibe el foco cuando se quita otro de la lista: el siguiente o, si era el último, el anterior.
export const getNeighborVoteId = (votes, voteId) => {
  const index = votes.findIndex(({ id }) => id === voteId);
  if (index === -1) return null;
  return (votes[index + 1] ?? votes[index - 1])?.id ?? null;
};

// Quita un voto de las páginas de una consulta infinita de votos y lo descuenta del total.
export const removeVoteFromPages = (data, voteId) => {
  if (!data?.pages.some((page) => page.data.some(({ id }) => id === voteId))) return data;
  return {
    ...data,
    pages: data.pages.map((page) => ({
      ...page,
      data: page.data.filter(({ id }) => id !== voteId),
      meta: page.meta && { ...page.meta, total: page.meta.total - 1 },
    })),
  };
};

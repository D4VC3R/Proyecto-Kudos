// Sanctum registra /sanctum/csrf-cookie en la raíz de la API, no bajo el prefijo /api de VITE_API_URL.
export const csrfCookieUrl = (apiUrl, base) => {
  const api = new URL(apiUrl, base);
  api.pathname = `${api.pathname.replace(/\/+$/, '').replace(/\/api$/, '')}/sanctum/csrf-cookie`;
  api.search = '';
  api.hash = '';
  return api.href;
};

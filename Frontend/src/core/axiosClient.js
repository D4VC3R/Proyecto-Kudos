import axios from 'axios';
import {useSessionStore} from '../store/useSessionStore.js';
import toast from 'react-hot-toast';
import {ApiError} from './apiError.js';
import {csrfCookieUrl} from '../lib/csrf.js';

/**
 * Instancia de Axios configurada para interactuar con la API del backend.
 * Incluye interceptores para manejar la autenticación y los errores de forma centralizada.
 *
 * La API está en otro origen del mismo *site*: `withCredentials` envía y recibe sus cookies (la sesión de Sanctum),
 * y `withXSRFToken` copia la cookie `XSRF-TOKEN` en la cabecera `X-XSRF-TOKEN`, que axios solo añade entre
 * orígenes distintos con esa opción. Va solo en las peticiones que escriben, las únicas que Laravel comprueba:
 * en una lectura sin sesión, esa cabecera obligaría al navegador a un *preflight* CORS por cada URL nueva.
 * El token Bearer se sigue enviando: la API todavía autentica con él.
 *
 * @type {axios.AxiosInstance}
 */
const READ_METHODS = new Set(['get', 'head', 'options']);

const axiosClient = axios.create({
  baseURL: import.meta.env.VITE_API_URL,
  withCredentials: true,
  withXSRFToken: (config) => !READ_METHODS.has(config.method),
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
});

const CSRF_COOKIE_URL = csrfCookieUrl(import.meta.env.VITE_API_URL, window.location.origin);

let csrfCookieRequest = null;

/**
 * Pide a Sanctum la cookie `XSRF-TOKEN`. Las llamadas simultáneas comparten la petición. Nunca rechaza: si falla,
 * la petición que la necesitaba recibe su propio error.
 *
 * @returns {Promise<void>}
 */
export const fetchCsrfCookie = () => {
  csrfCookieRequest ??= axiosClient.get(CSRF_COOKIE_URL)
    .then(() => undefined, () => undefined)
    .finally(() => {
      csrfCookieRequest = null;
    });
  return csrfCookieRequest;
};

/** Interceptor de solicitud para agregar el token de autenticación a cada petición. */
axiosClient.interceptors.request.use((config) => {
  const state = useSessionStore.getState();
  const token = state.token;

  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

/**
 * Interceptor de respuesta para manejar errores de forma centralizada.
 * Si la respuesta es correcta, devuelve solo los datos.
 * Si la respuesta es un 419 (CSRF), renueva la cookie `XSRF-TOKEN` y repite la petición una vez.
 * Si hay un error, extrae el mensaje del backend o usa un mensaje genérico y rechaza con un `ApiError`
 * (`status`, `code` y `details`; `status` es 0 si no hay respuesta).
 * En caso de error 401, limpia la sesión y muestra una notificación si el usuario estaba autenticado.
 */
axiosClient.interceptors.response.use(
  (response) => {
    return response.data;
  },
  async (error) => {
    // 419: la sesión no tiene token CSRF o ha cambiado (una pestaña abierta desde antes de usar la cookie, una
    // sesión caducada). Se pide uno nuevo y se repite la petición una sola vez.
    const config = error.config;
    if (error.response?.status === 419 && config && !config.csrfRetried) {
      config.csrfRetried = true;
      await fetchCsrfCookie();
      return axiosClient(config);
    }

    const backendMessage = error.response?.data?.error?.message;
    const validationError = error.response?.data?.message;
    const finalMessage = backendMessage || validationError || error.message || 'Error inesperado del servidor';

    if (error.response?.status === 401) {
      const wasAuthenticated = !!useSessionStore.getState().token;

      useSessionStore.getState().clearSession();

      if (wasAuthenticated) {
        toast.error('Tu sesión ha expirado. Por favor, vuelve a iniciar sesión.');
      }
    }

    const apiError = error.response?.data?.error;
    return Promise.reject(new ApiError(finalMessage, {
      status: error.response?.status ?? 0,
      code: apiError?.code ?? null,
      details: apiError?.details ?? null,
    }));
  }
);

export default axiosClient;
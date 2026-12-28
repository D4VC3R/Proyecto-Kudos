import axios from 'axios';
import {useSessionStore} from '../store/useSessionStore.js';
import toast from 'react-hot-toast';
import {ApiError} from './apiError.js';
import {csrfCookieUrl} from './csrf.js';
import {getPushEndpoint} from '../lib/push.js';

/**
 * Instancia de Axios configurada para interactuar con la API del backend.
 * Incluye interceptores para manejar la autenticación y los errores de forma centralizada.
 *
 * La API está en otro origen del mismo *site*: `withCredentials` envía y recibe sus cookies (la sesión de Sanctum,
 * que es la credencial), y `withXSRFToken` copia la cookie `XSRF-TOKEN` en la cabecera `X-XSRF-TOKEN`, que axios
 * solo añade entre orígenes distintos con esa opción. Va solo en las peticiones que escriben, las únicas que Laravel
 * comprueba: en una lectura sin sesión, esa cabecera obligaría al navegador a un *preflight* CORS por cada URL nueva.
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

/**
 * Cierra la sesión en la API, que da también de baja los avisos push de este dispositivo: aunque después falle anular
 * la suscripción del navegador, no le llega ninguno más.
 */
export const closeSession = async () => axiosClient.post('/logout', {push_endpoint: await getPushEndpoint()});

/**
 * Interceptor de respuesta para manejar errores de forma centralizada.
 * Si la respuesta es correcta, devuelve solo los datos.
 * Si la respuesta es un 419 (CSRF), renueva la cookie `XSRF-TOKEN` y repite la petición una vez.
 * Si es un 409 `already_authenticated` (login, alta o contraseña con una sesión abierta), la cierra y la repite una vez.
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

    // 409: la API tiene abierta una sesión que la SPA no conoce (el usuario se guardó en otro navegador, se borró
    // localStorage o es de antes de la cookie), y el formulario de invitado es lo que el usuario ve. Se cierra esa
    // sesión y se repite la petición una sola vez, así entra con las credenciales que ha escrito.
    if (error.response?.status === 409 && error.response.data?.error?.code === 'already_authenticated'
      && config && !config.sessionClosed) {
      config.sessionClosed = true;
      await closeSession().catch(() => undefined);
      useSessionStore.getState().clearSession();
      return axiosClient(config);
    }

    const backendMessage = error.response?.data?.error?.message;
    const validationError = error.response?.data?.message;
    const finalMessage = backendMessage || validationError || 'No se ha podido completar la acción. Inténtalo de nuevo.';

    if (error.response?.status === 401) {
      const {user, expireSession} = useSessionStore.getState();

      // Varias peticiones pueden recibirlo a la vez: solo cuenta la primera.
      if (user) {
        expireSession();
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
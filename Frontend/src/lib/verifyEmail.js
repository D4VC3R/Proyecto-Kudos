// El enlace se pide con el token de la sesión: solo se sigue si apunta a la verificación de nuestra API.
export const isTrustedVerifyUrl = (verifyUrl, apiUrl, base) => {
  try {
    const target = new URL(verifyUrl);
    const api = new URL(apiUrl, base);
    const apiPath = api.pathname.replace(/\/+$/, '');
    return target.origin === api.origin && target.pathname.startsWith(`${apiPath}/verify-email/`);
  } catch {
    return false;
  }
};

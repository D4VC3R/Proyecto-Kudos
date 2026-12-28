/** Si es un iPhone o un iPad. El iPad se presenta como un Mac: lo distingue la pantalla táctil. */
export const isAppleMobile = ({ userAgent, platform, maxTouchPoints }) =>
  /iPhone|iPad|iPod/.test(userAgent) || (platform === 'MacIntel' && maxTouchPoints > 1);

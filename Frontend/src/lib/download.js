// Descarga un texto como archivo desde el navegador.
export const downloadText = (text, filename, type = 'text/plain') => {
  const blob = new Blob([text], { type });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
};

// Descarga un objeto como archivo JSON (exportación de datos).
export const downloadJson = (data, filename) => downloadText(JSON.stringify(data, null, 2), filename, 'application/json');

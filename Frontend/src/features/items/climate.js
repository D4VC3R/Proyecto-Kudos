const MONTHS = [
  'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
];

// Las escalas llegan como mínimo a 30 °C y a 100 mm: así un desierto no parece lluvioso ni un sitio frío, cálido.
const MIN_TOP_TEMPERATURE = 30;
const MIN_TOP_PRECIPITATION = 100;

// Alturas del dibujo, en px desde arriba. Las dos franjas dejan sitio a la cifra de cada mes.
const TEMPERATURE_BAND = { top: 44, bottom: 124 };
export const RAIN_BAND = { top: 198, bottom: 278 };

/**
 * El climograma de un destino: la temperatura y la lluvia de cada mes, con su sitio en el dibujo. Lo horizontal va en
 * porcentaje, para que se adapte al ancho sin deformar los textos.
 *
 * @param {{ temperatures: number[], precipitation: number[] }} climate Doce medias de cada una, desde enero.
 */
export const getClimateChart = ({ temperatures, precipitation }) => {
  const highest = Math.max(MIN_TOP_TEMPERATURE, ...temperatures);
  const lowest = Math.min(0, ...temperatures);
  const wettest = Math.max(MIN_TOP_PRECIPITATION, ...precipitation);
  const temperatureY = (value) => (
    TEMPERATURE_BAND.top + ((highest - value) / (highest - lowest)) * (TEMPERATURE_BAND.bottom - TEMPERATURE_BAND.top)
  );

  return {
    zeroY: temperatureY(0),
    months: MONTHS.map((name, index) => ({
      name,
      x: ((index + 0.5) / MONTHS.length) * 100,
      temperature: temperatures[index],
      temperatureY: temperatureY(temperatures[index]),
      precipitation: precipitation[index],
      rainHeight: (precipitation[index] / wettest) * (RAIN_BAND.bottom - RAIN_BAND.top),
    })),
  };
};

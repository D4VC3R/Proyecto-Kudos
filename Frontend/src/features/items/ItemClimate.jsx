import SectionHead from '../../components/ui/SectionHead.jsx';
import { SourceLink } from './ItemAttribution.jsx';
import { formatAttributeDate } from './attributes.js';
import { RAIN_BAND, getClimateChart } from './climate.js';
import { isCountry } from './places.js';

// Sin decimales, que no caben en el móvil: están en la tabla. El `|| 0` quita el signo a un -0,4 redondeado.
const round = (value) => Math.round(value) || 0;

// A 320 px cada mes tiene 24 px: con la letra normal se pegarían las cifras de tres dígitos y se pisarían las de cuatro.
const getRainSize = (value) => `${round(value) < 1000 ? 'text-[0.6875rem]' : 'text-[0.625rem] tracking-tight'} sm:text-caption`;

// La línea y las barras van en franjas separadas y con su cifra: no hacen falta dos ejes ni distinguir los colores. Con
// `currentColor`, el dibujo se ve también en los modos de alto contraste del sistema, que no cambian `fill` ni `stroke`.
const ClimateChart = ({ zeroY, months }) => (
  <svg aria-hidden="true" width="100%" height="300" className="fill-current text-caption text-ink tabular-nums">
    <text y="12" className="font-semibold">Temperatura media (°C)</text>
    <line x2="100%" y1={zeroY} y2={zeroY} className="stroke-current text-line-strong" />
    {months.slice(1).map(({ name, x, temperatureY }, index) => (
      <line
        key={name}
        x1={`${months[index].x}%`}
        y1={months[index].temperatureY}
        x2={`${x}%`}
        y2={temperatureY}
        strokeWidth="2"
        className="stroke-current"
      />
    ))}

    <text y="166" className="font-semibold">Precipitación (mm al mes)</text>
    <line x2="100%" y1={RAIN_BAND.bottom} y2={RAIN_BAND.bottom} className="stroke-current text-line-strong" />

    {months.map(({ name, x, temperature, temperatureY, precipitation, rainHeight }) => (
      <g key={name} textAnchor="middle">
        <circle cx={`${x}%`} cy={temperatureY} r="3.5" />
        {/* Bajo cero, la cifra va debajo del punto: encima taparía la línea de los 0 °C. */}
        <text x={`${x}%`} y={temperatureY + (temperature < 0 ? 18 : -10)}>{round(temperature)}</text>
        <rect x={`${x - 2.5}%`} y={RAIN_BAND.bottom - rainHeight} width="5%" height={rainHeight} className="text-accent" />
        <text x={`${x}%`} y={RAIN_BAND.bottom - rainHeight - 6} className={getRainSize(precipitation)}>
          {round(precipitation)}
        </text>
        <text x={`${x}%`} y="296" className="text-ink-muted">{name[0]}</text>
      </g>
    ))}
  </svg>
);

// Citar a NASA POWER, con la versión y la fecha, es obligatorio (legal/cumplimiento §1).
const ItemClimate = ({ item, className }) => {
  const { name: itemName, attributes, climate } = item;
  const chart = getClimateChart(climate);

  return (
    // `relative`: retiene la tabla `sr-only`, que va en posición absoluta.
    <section aria-labelledby="item-climate" className={`relative flex flex-col gap-4 ${className}`}>
      <SectionHead id="item-climate" title="Clima" />
      {isCountry(attributes) && <p className="text-small text-ink">Los datos son de la capital del país.</p>}
      <ClimateChart {...chart} />
      <div className="sr-only">
        <table>
          <caption>Clima de {itemName}, mes a mes</caption>
          <thead>
            <tr>
              <th scope="col">Mes</th>
              <th scope="col">Temperatura media (°C)</th>
              <th scope="col">Precipitación (mm al mes)</th>
            </tr>
          </thead>
          <tbody>
            {chart.months.map(({ name, temperature, precipitation }) => (
              <tr key={name}>
                <th scope="row">{name}</th>
                <td>{temperature.toLocaleString('es-ES')}</td>
                <td>{precipitation.toLocaleString('es-ES')}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="text-small text-ink-muted">
        Medias de {climate.period}. Datos del <SourceLink href="https://power.larc.nasa.gov">proyecto POWER</SourceLink> del
        Langley Research Center de la NASA, financiado por su Earth Science Division: servicio de climatología{' '}
        {climate.version}, consultado el {formatAttributeDate(climate.accessed_on)}.
      </p>
    </section>
  );
};

export default ItemClimate;

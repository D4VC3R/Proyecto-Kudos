/*
 * Dibuja las imágenes para compartir en un contexto 2D: el de un <canvas> en el navegador o el de `@napi-rs/canvas` en
 * `api/share-image.js`. Los colores son los de la paleta Azulejo en claro (src/styles/theme.css), como en `public/og.png`.
 */

/** Apaisada, la que enseñan las redes al pegar un enlace (`og:image`). */
export const LANDSCAPE = { width: 1200, height: 630 };

/** Vertical, para las historias. */
export const PORTRAIT = { width: 1080, height: 1920 };

const DISPLAY = '"Fraunces Variable"';
const TEXT = '"Inter Variable"';

/** Fuentes que tienen que estar cargadas antes de dibujar. */
export const SHARE_IMAGE_FONTS = [`600 40px ${DISPLAY}`, `600 40px ${TEXT}`];

const COLORS = {
  band: '#1e3aa8',
  bandLine: '#4560c8',
  bandMuted: '#d3dbf7',
  cardShadow: '#172e86',
  kudos: '#f2b33d',
  accent: '#2342c2',
  surface: '#ffffff',
  ink: '#0f1733',
  line: '#dde3f0',
};

const wrapText = (ctx, text, maxWidth) => {
  const [first, ...words] = text.split(' ');
  const lines = [first];
  for (const word of words) {
    const candidate = `${lines.at(-1)} ${word}`;
    if (ctx.measureText(candidate).width <= maxWidth) lines[lines.length - 1] = candidate;
    else lines.push(word);
  }
  return lines;
};

const clipText = (ctx, text, maxWidth) => {
  if (ctx.measureText(text).width <= maxWidth) return text;
  const characters = [...text];
  while (characters.length > 0 && ctx.measureText(`${characters.join('')}…`).width > maxWidth) characters.pop();
  return `${characters.join('').trimEnd()}…`;
};

/** Reduce la letra hasta que el texto cabe; si no cabe ni a `minSize`, lo recorta con «…». Deja la fuente puesta en `ctx`. */
export const fitText = (ctx, text, { font, size, minSize, maxWidth, maxLines = 1 }) => {
  for (let fontSize = size; ; fontSize -= 1) {
    ctx.font = `600 ${fontSize}px ${font}`;
    const lines = wrapText(ctx, text, maxWidth);
    const fits = lines.length <= maxLines && lines.every((line) => ctx.measureText(line).width <= maxWidth);
    if (fits) return { fontSize, lines };
    if (fontSize <= minSize) {
      const visible = lines.slice(0, maxLines);
      if (lines.length > maxLines) visible[maxLines - 1] = lines.slice(maxLines - 1).join(' ');
      return { fontSize, lines: visible.map((line) => clipText(ctx, line, maxWidth)) };
    }
  }
};

/*
 * Un bloque sabe lo que ocupa y se dibuja a partir de una `y`, para centrar la columna entera: hay ADN sin década y
 * comparaciones sin afinidad por categoría.
 */
const textBlock = (ctx, text, { x, align = 'left', color, gap, ...fit }) => {
  const { fontSize, lines } = fitText(ctx, text, fit);
  const lineHeight = fontSize * 1.15;

  return {
    gap,
    height: lines.length * lineHeight,
    draw: (y) => {
      ctx.font = `600 ${fontSize}px ${fit.font}`;
      ctx.fillStyle = color;
      ctx.textAlign = align;
      lines.forEach((line, index) => ctx.fillText(line, x, y + index * lineHeight + fontSize * 0.92));
    },
  };
};

const brandBlock = (ctx, logo, { x, align, size }) => {
  ctx.font = `600 ${size}px ${DISPLAY}`;
  const spacing = size * 0.2;
  const width = size * 1.1 + spacing + ctx.measureText('Kudos').width;
  const left = align === 'center' ? x - width / 2 : x;

  return {
    gap: 0,
    height: size * 1.1,
    draw: (y) => {
      ctx.drawImage(logo, left, y, size * 1.1, size * 1.1);
      ctx.font = `600 ${size}px ${DISPLAY}`;
      ctx.fillStyle = COLORS.surface;
      ctx.textAlign = 'left';
      ctx.fillText('Kudos', left + size * 1.1 + spacing, y + size * 0.9);
    },
  };
};

/** El sello de las notas: doble anillo girado -3°. */
const stampBlock = (ctx, text, { x, size, gap }) => ({
  gap,
  height: size,
  draw: (y) => {
    ctx.save();
    ctx.translate(x, y + size / 2);
    ctx.rotate((-3 * Math.PI) / 180);
    ctx.fillStyle = COLORS.surface;
    ctx.beginPath();
    ctx.arc(0, 0, size / 2, 0, 2 * Math.PI);
    ctx.fill();
    ctx.strokeStyle = COLORS.accent;
    for (const [inset, lineWidth] of [[0.05, 0.022], [0.095, 0.011]]) {
      ctx.lineWidth = size * lineWidth;
      ctx.beginPath();
      ctx.arc(0, 0, size * (0.5 - inset), 0, 2 * Math.PI);
      ctx.stroke();
    }
    const { fontSize } = fitText(ctx, text, { font: DISPLAY, size: Math.round(size * 0.5), minSize: 1, maxWidth: size * 0.66 });
    ctx.fillStyle = COLORS.accent;
    ctx.textAlign = 'center';
    ctx.fillText(text, 0, fontSize * 0.34);
    ctx.restore();
  },
});

/** Tarjeta blanca con una barra por categoría. */
const barsBlock = (ctx, { title, items }, { x, width, scale, gap }) => {
  const padding = 34 * scale;
  const rowHeight = 66 * scale;
  const headHeight = 52 * scale;
  const height = padding * 2 + headHeight + items.length * rowHeight - 14 * scale;
  const left = x + padding;
  const innerWidth = width - padding * 2;
  const fillRound = (color, ...rect) => {
    ctx.fillStyle = color;
    ctx.beginPath();
    ctx.roundRect(...rect);
    ctx.fill();
  };

  return {
    gap,
    height,
    draw: (y) => {
      fillRound(COLORS.cardShadow, x, y + 14 * scale, width, height, 12 * scale);
      fillRound(COLORS.surface, x, y, width, height, 12 * scale);
      textBlock(ctx, title, { x: left, color: COLORS.ink, font: DISPLAY, size: 30 * scale, minSize: 20 * scale, maxWidth: innerWidth })
        .draw(y + padding);

      items.forEach(({ label, percentage }, index) => {
        const rowY = y + padding + headHeight + index * rowHeight;
        const value = `${percentage} %`;
        const row = { font: TEXT, size: 24 * scale, minSize: 24 * scale, color: COLORS.ink };
        textBlock(ctx, label, { ...row, x: left, maxWidth: innerWidth - 90 * scale }).draw(rowY);
        textBlock(ctx, value, { ...row, x: left + innerWidth, align: 'right', maxWidth: 80 * scale }).draw(rowY);

        const barY = rowY + 36 * scale;
        const barHeight = 12 * scale;
        ctx.save();
        ctx.beginPath();
        ctx.roundRect(left, barY, innerWidth, barHeight, barHeight / 2);
        ctx.clip();
        ctx.fillStyle = COLORS.line;
        ctx.fillRect(left, barY, innerWidth, barHeight);
        ctx.fillStyle = COLORS.accent;
        ctx.fillRect(left, barY, (innerWidth * percentage) / 100, barHeight);
        ctx.restore();
      });
    },
  };
};

const drawCentered = (blocks, top, bottom) => {
  const total = blocks.reduce((sum, { gap, height }) => sum + gap + height, 0);
  let y = top + (bottom - top - total) / 2;
  for (const { gap, height, draw } of blocks) {
    draw(y + gap);
    y += gap + height;
  }
};

/** Fondo con la franja de rombos y puntos de la portada. Devuelve el alto de la franja. */
const drawBackground = (ctx, { width, height }, scale) => {
  ctx.fillStyle = COLORS.band;
  ctx.fillRect(0, 0, width, height);

  const tileWidth = 32 * scale;
  const tileHeight = 28 * scale;
  for (let x = 0; x < width; x += tileWidth) {
    const centerX = x + tileWidth / 2;
    ctx.fillStyle = COLORS.bandLine;
    for (const side of [x, x + tileWidth]) {
      ctx.beginPath();
      ctx.moveTo(side, 0);
      ctx.lineTo(centerX, tileHeight / 2);
      ctx.lineTo(side, tileHeight);
      ctx.fill();
    }
    ctx.fillStyle = COLORS.kudos;
    ctx.beginPath();
    ctx.arc(centerX, tileHeight / 2, 3.8 * scale, 0, 2 * Math.PI);
    ctx.fill();
  }
  return tileHeight;
};

const factBlocks = (ctx, facts, { column, size, maxLines, gap }) => facts.flatMap(({ label, value }) => [
  textBlock(ctx, label, { ...column, font: TEXT, color: COLORS.bandMuted, size: size * 0.75, minSize: size * 0.6, gap }),
  textBlock(ctx, value, { ...column, font: TEXT, color: COLORS.surface, size, minSize: size * 0.7, maxLines, gap: size * 0.15 }),
]);

/**
 * @param {CanvasRenderingContext2D} ctx Contexto de un lienzo de 1200 × 630.
 * @param {import('./shareImageContent.js').ShareImageContent} content
 * @param {CanvasImageSource} logo
 */
export const drawLandscape = (ctx, { eyebrow, title, stamp, bars, facts }, logo) => {
  const top = drawBackground(ctx, LANDSCAPE, 1);
  const column = { x: 72, maxWidth: 508 };
  const card = { x: 628, width: 500 };

  drawCentered([
    brandBlock(ctx, logo, { x: column.x, size: 60 }),
    eyebrow && textBlock(ctx, eyebrow, { ...column, font: TEXT, color: COLORS.kudos, size: 30, minSize: 24, gap: 34 }),
    textBlock(ctx, title, { ...column, font: DISPLAY, color: COLORS.surface, size: 76, minSize: 40, maxLines: 2, gap: eyebrow ? 4 : 34 }),
    ...factBlocks(ctx, facts, { column, size: 32, maxLines: 1, gap: 20 }),
  ].filter(Boolean), top, LANDSCAPE.height);

  drawCentered([
    bars
      ? barsBlock(ctx, bars, { ...card, scale: 1, gap: 0 })
      : stampBlock(ctx, stamp, { x: card.x + card.width / 2, size: 380, gap: 0 }),
  ], top, LANDSCAPE.height);
};

/**
 * @param {CanvasRenderingContext2D} ctx Contexto de un lienzo de 1080 × 1920.
 * @param {import('./shareImageContent.js').ShareImageContent} content
 * @param {CanvasImageSource} logo
 * @param {string} site Dirección que se lee al pie: la imagen se comparte sin enlace.
 */
export const drawPortrait = (ctx, { eyebrow, title, stamp, bars, facts }, logo, site) => {
  const top = drawBackground(ctx, PORTRAIT, 2);
  const column = { x: PORTRAIT.width / 2, align: 'center', maxWidth: 920 };

  drawCentered([
    brandBlock(ctx, logo, { ...column, size: 88 }),
    textBlock(ctx, eyebrow, { ...column, font: TEXT, color: COLORS.kudos, size: 48, minSize: 36, gap: 72 }),
    textBlock(ctx, title, { ...column, font: DISPLAY, color: COLORS.surface, size: 112, minSize: 56, maxLines: 2, gap: 8 }),
    stamp && stampBlock(ctx, stamp, { x: column.x, size: 360, gap: 40 }),
    bars && barsBlock(ctx, bars, { x: 80, width: 920, scale: 1.4, gap: 48 }),
    ...factBlocks(ctx, facts, { column, size: 46, maxLines: 2, gap: 36 }),
    textBlock(ctx, site, { ...column, font: TEXT, color: COLORS.kudos, size: 40, minSize: 28, gap: 72 }),
  ].filter(Boolean), top, PORTRAIT.height);
};

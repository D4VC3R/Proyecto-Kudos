FROM node:22-alpine

ENV PNPM_HOME="/pnpm"
ENV PATH="$PNPM_HOME:$PATH"
RUN corepack enable

WORKDIR /app

RUN mkdir -p /pnpm && chown -R node:node /app /pnpm
USER node

# Las dependencias, en su propia capa: solo se reinstalan si cambian estos archivos.
COPY --chown=node:node package.json pnpm-lock.yaml pnpm-workspace.yaml ./
RUN pnpm install --frozen-lockfile

COPY --chown=node:node . .

EXPOSE 5174
EXPOSE 4174

CMD ["pnpm", "run", "dev"]

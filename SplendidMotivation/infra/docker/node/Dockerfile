# Vite (Inertia + React) da app Laravel em desenvolvimento.
# Usa a mesma pasta da app por bind mount; node_modules/ vive num volume nomeado.

FROM node:22-bookworm-slim AS dev

WORKDIR /var/www/html

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 5173

ENTRYPOINT ["entrypoint.sh"]
CMD ["npm", "run", "dev"]

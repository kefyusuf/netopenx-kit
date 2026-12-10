FROM node:24-bookworm-slim AS node-runtime
FROM php:8.4-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends libatomic1 libstdc++6 \
    && rm -rf /var/lib/apt/lists/*

COPY --from=node-runtime /usr/local/bin/node /usr/local/bin/node
RUN node --version && php --version
WORKDIR /demo
COPY sdk/php/src/ sdk/php/src/
COPY sdk/php/services/gateway/ sdk/php/services/gateway/
COPY sdk/node/index.js sdk/node/package.json sdk/node/
COPY sdk/node/examples/dealer-panel/server.mjs sdk/node/examples/dealer-panel/panel.css sdk/node/examples/dealer-panel/
COPY sdk/node/examples/dealer-panel/docker/launch.mjs sdk/node/examples/dealer-panel/docker/

USER www-data
ENTRYPOINT ["node", "sdk/node/examples/dealer-panel/docker/launch.mjs"]

FROM php:8.4-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends socat \
    && rm -rf /var/lib/apt/lists/* \
    && php -r 'exit(PHP_VERSION_ID >= 80400 && extension_loaded("curl") && extension_loaded("pdo_sqlite") ? 0 : 1);'

WORKDIR /demo
COPY src/ src/
COPY services/local-fixtures.sh services/
COPY services/gateway/ services/gateway/
COPY services/order-lab/ services/order-lab/
COPY services/docker/launch.sh services/docker/health.sh services/docker/
COPY tests/mock-router.php tests/mock-admission.php tests/

USER www-data
ENTRYPOINT ["bash", "services/docker/launch.sh"]

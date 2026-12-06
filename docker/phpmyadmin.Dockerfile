# Pobiera motyw phpMyAdmin darkwolf w czasie builda, z weryfikacją SHA-256.
# Etap pomocniczy istnieje po to, żeby w obrazie końcowym nie zostały curl i unzip.
FROM debian:12-slim AS theme

ARG THEME_VERSION=5.2
ARG THEME_SHA256=4f1d394d042492caa703b267078d4e8c13eb3d128d5c758d451ac69fce7eb8a8

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends curl ca-certificates unzip; \
    rm -rf /var/lib/apt/lists/*; \
    curl -fsSL -o /tmp/theme.zip \
        "https://files.phpmyadmin.net/themes/darkwolf/${THEME_VERSION}/darkwolf-${THEME_VERSION}.zip"; \
    echo "${THEME_SHA256}  /tmp/theme.zip" | sha256sum -c -; \
    mkdir -p /theme; \
    unzip -q /tmp/theme.zip -d /theme; \
    rm -f /tmp/theme.zip; \
    test -f /theme/darkwolf/theme.json

FROM phpmyadmin:5.2.3-apache

COPY --from=theme /theme/darkwolf /var/www/html/themes/darkwolf
COPY docker/phpmyadmin/config.user.inc.php /etc/phpmyadmin/config.user.inc.php

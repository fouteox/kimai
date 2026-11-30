# syntax=docker/dockerfile:1

# Kimai with PostgreSQL support, packaged like the linuxserver.io image (https://github.com/linuxserver/docker-kimai):
# same base image, s6 init script, /config volume, PUID / PGID and ports 80 / 443.
# Differences: the pdo_pgsql extension, and Kimai is copied from the build context (the postgres branch of this fork)
# instead of being downloaded from a kimai/kimai release.
# The files in .docker/lsio/root come from linuxserver/docker-kimai (GPL-3.0).
#
# docker build -f .docker/lsio/Dockerfile -t kimai-lsio .

FROM ghcr.io/linuxserver/baseimage-alpine-nginx:3.24

ARG KIMAI="dev"
LABEL org.opencontainers.image.title="Kimai (PostgreSQL fork, linuxserver.io layout)" \
      org.opencontainers.image.version="${KIMAI}" \
      org.opencontainers.image.licenses="AGPL-3.0"

RUN \
  echo "**** install runtime packages ****" && \
  apk add --no-cache \
    php85-gd \
    php85-intl \
    php85-ldap \
    php85-pdo_mysql \
    php85-pdo_pgsql \
    php85-pecl-redis \
    php85-tokenizer \
    php85-xmlreader \
    php85-xsl && \
  echo "**** configure php-fpm to pass env vars ****" && \
  sed -E -i 's/^;?clear_env ?=.*$/clear_env = no/g' /etc/php85/php-fpm.d/www.conf && \
  if ! grep -qxF 'clear_env = no' /etc/php85/php-fpm.d/www.conf; then echo 'clear_env = no' >> /etc/php85/php-fpm.d/www.conf; fi && \
  echo "env[PATH] = /usr/local/bin:/usr/bin:/bin" >> /etc/php85/php-fpm.conf && \
  mkdir -p /app/www

# Kimai source from the build context (see .dockerignore for what is excluded)
COPY . /app/www

RUN \
  echo "**** install composer dependencies ****" && \
  rm -rf /app/www/.docker && \
  COMPOSER_MEMORY_LIMIT=-1 php -d memory_limit=-1 /usr/bin/composer install -d /app/www/ --no-dev --optimize-autoloader --no-interaction && \
  COMPOSER_MEMORY_LIMIT=-1 php -d memory_limit=-1 /usr/bin/composer require -d /app/www/ --update-no-dev laminas/laminas-ldap && \
  /usr/bin/composer clearcache -d /app/www/ && \
  printf "Kimai ${KIMAI} (PostgreSQL fork, linuxserver.io layout)\n" > /build_version && \
  echo "**** cleanup ****" && \
  rm -rf \
    /tmp/* \
    $HOME/.cache \
    $HOME/.composer

# add local files
COPY .docker/lsio/root/ /

# ports and volumes
EXPOSE 80 443
VOLUME /config

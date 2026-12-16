FROM composer:2 AS composer

# Node sert au rendu des PDF (main/main/nodejs/pdf.js) ; bookworm n'en fournit que la 18.
FROM node:22-bookworm-slim AS node

# Bookworm et non trixie : l'ImageMagick 7.1 de trixie tue le worker php-fpm sur la lecture de l'EXIF
# d'une photo, celui de bookworm est de la branche 6.9, comme en production.
FROM php:8.6-fpm-bookworm

COPY --from=composer /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

RUN apt-get update && apt-get install -y \
		libfreetype-dev \
		libjpeg62-turbo-dev \
		libpng-dev \
		libcurl4-openssl-dev \
		libxml2-dev \
		libonig-dev \
		libyaml-dev \
		libicu-dev \
		libmagickwand-dev \
		imagemagick \
		librsvg2-bin \
		chromium \
		openssl \
		git \
		unzip \
	&& rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
	&& docker-php-ext-install -j$(nproc) gd exif bcmath mysqli pdo_mysql curl intl mbstring xml

# L'image 8.6 ne fournit plus pecl : les extensions passent par PIE, qui le remplace. redis et imagick
# viennent de leur branche de développement, épinglée sur le commit essayé le 22/11/2026, leurs
# dernières versions publiées (phpredis 6.3.0, imagick 3.8.1) ne compilant pas contre l'image 8.6 ;
# à reprendre en version publiée dès qu'elles le font. oauth n'a plus de version installable pour
# 8.6, et le code n'en emploie aucune classe.
COPY --from=ghcr.io/php/pie:1.5.5-bin /pie /usr/bin/pie
RUN pie install phpredis/phpredis:dev-develop#a6ce1e60b3e81ce3b25174aa5aaefd5590dc64fd \
	&& pie install pecl/yaml:2.3.0 \
	&& pie install imagick/imagick:dev-master#55ed2e9fda264395636a2e27e51f31673f5566ab

RUN ln -sf /usr/lib/chromium/chromium /usr/bin/google-chrome

# Le socket que lit nginx est déclaré dans www.conf.
RUN sed -i 's/listen = /;listen = /' /usr/local/etc/php-fpm.d/www.conf

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
	&& ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

CMD ["php-fpm"]

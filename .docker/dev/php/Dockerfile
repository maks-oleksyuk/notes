FROM serversideup/php:8.6-fpm-nginx

USER root

# ponytail: imagick 3.8.1 does not compile on PHP 8.6 (XtOffsetOf removed); pin master commit with the fix until a 3.8.2 release
RUN install-php-extensions mysqli exif Imagick/imagick@6e058f221 intl

RUN sh -c "$(curl -s --location https://taskfile.dev/install.sh)" -- -d -b /usr/local/bin > /dev/null 2>&1

RUN curl -sO https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar \
	&& chmod +x wp-cli.phar \
	&& mv wp-cli.phar /usr/local/bin/wp

ENV NGINX_WEBROOT=$APP_BASE_DIR/web

USER www-data

WORKDIR $APP_BASE_DIR

COPY --chown=www-data:www-data composer.json composer.lock ./
COPY --chown=www-data:www-data src/ ./src/

RUN composer install --no-progress --no-scripts --no-interaction --ansi

COPY --chown=www-data:www-data . .

ENV AUTORUN_ENABLED=false

RUN composer run-script post-install-cmd --no-interaction --ansi

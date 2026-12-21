#syntax=docker/dockerfile:1

# Versions
# Pinned to a FrankenPHP minor line, never the floating `1-php8.5`: a minor can change what the
# Caddyfile is allowed to say. 1.13.0 (2026-10-04) bundled the Mercure 1.0 hub, which refuses the
# `publisher_jwt`/`subscriber_jwt` directives outside compatibility mode; on the floating tag the
# container died at boot with no other message than the Caddyfile being loaded, and CI read it as
# « php-1 is unhealthy ». frankenphp/Caddyfile now opts into that mode (the app and the mobile app
# still speak Mercure 0.x).
#
# The pin is also what decides the PHP patch version: `build --pull` only picks up a new PHP 8.5.x
# while the pinned line is still being republished, and upstream rebuilds the current line alone.
# 1.12-php8.5 stopped at PHP 8.5.11 on 2026-09-25. Move the pin when a new minor ships.
FROM dunglas/frankenphp:1.13-php8.5 AS frankenphp_upstream

# The different stages of this Dockerfile are meant to be built into separate images
# https://docs.docker.com/build/building/multi-stage/#stop-at-a-specific-build-stage
# https://docs.docker.com/reference/compose-file/build/#target


# Base FrankenPHP image
FROM frankenphp_upstream AS frankenphp_base

SHELL ["/bin/bash", "-euxo", "pipefail", "-c"]

WORKDIR /app

# persistent deps
# hadolint ignore=DL3008
RUN <<-EOF
	apt-get update
	apt-get install -y --no-install-recommends \
		file \
		git \
		poppler-utils
	install-php-extensions \
		@composer \
		apcu \
		intl \
		opcache \
		zip \
		ldap
	rm -rf /var/lib/apt/lists/*
EOF

# https://getcomposer.org/doc/03-cli.md#composer-allow-superuser
ENV COMPOSER_ALLOW_SUPERUSER=1

ENV PHP_INI_SCAN_DIR=":$PHP_INI_DIR/app.conf.d"

###> recipes ###
###> doctrine/doctrine-bundle ###
RUN install-php-extensions pdo_mysql
###< doctrine/doctrine-bundle ###
###< recipes ###

COPY --link frankenphp/conf.d/10-app.ini $PHP_INI_DIR/app.conf.d/
COPY --link --chmod=755 frankenphp/docker-entrypoint.sh /usr/local/bin/docker-entrypoint
COPY --link frankenphp/Caddyfile /etc/frankenphp/Caddyfile

ENTRYPOINT ["docker-entrypoint"]

HEALTHCHECK --start-period=60s CMD php -r 'exit(false === @file_get_contents("http://localhost:2019/metrics", context: stream_context_create(["http" => ["timeout" => 5]])) ? 1 : 0);'
CMD [ "frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile" ]

# Dev FrankenPHP image
FROM frankenphp_base AS frankenphp_dev

ENV APP_ENV=dev
ENV XDEBUG_MODE=off
ENV FRANKENPHP_WORKER_CONFIG=watch

# dev dependencies
RUN <<-EOF
	mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
	install-php-extensions xdebug
	useradd -m -s /bin/bash nonroot
	git config --system --add safe.directory /app
EOF

COPY --link frankenphp/conf.d/20-app.dev.ini $PHP_INI_DIR/app.conf.d/

CMD [ "frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--watch" ]

# Builder for the prod FrankenPHP image
FROM frankenphp_base AS frankenphp_prod_builder

ENV APP_ENV=prod
# Build-time-only placeholders: the cache:clear run below (post-install-cmd) compiles every Twig
# template, which eagerly builds the Twig service - and symfony/ux-turbo's Mercure bridge wires
# the Mercure HubRegistry straight into Twig (not lazily), so building Twig eagerly resolves
# MERCURE_URL/MERCURE_PUBLIC_URL too. Unlike DATABASE_URL or the JWT secrets, that makes these a
# real build-time requirement, not just a runtime one - even though compose.yaml is what actually
# controls the running container's value (Compose's `environment:` always overrides an image's
# baked-in ENV at container start), so these placeholders never need to point anywhere real.
ENV MERCURE_URL=http://php/.well-known/mercure \
	MERCURE_PUBLIC_URL=http://php/.well-known/mercure

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --link frankenphp/conf.d/20-app.prod.ini $PHP_INI_DIR/app.conf.d/

# prevent the reinstallation of vendors at every changes in the source code
COPY --link composer.* symfony.* ./
RUN composer install --no-cache --prefer-dist --no-dev --no-autoloader --no-scripts --no-progress

# copy sources
COPY --link --exclude=frankenphp/ . ./

RUN <<-EOF
	mkdir -p var/cache var/log var/share
	composer dump-autoload --classmap-authoritative --no-dev
	composer dump-env prod
	# cache:clear (run below via the auto-scripts in post-install-cmd) eagerly compiles the DI
	# container and every Twig template for the whole app in one process - on this app's actual
	# size that peaks well above the 128M memory_limit shipped in php.ini-production (confirmed: it
	# OOMs at 128M, succeeds at 256M). Only this build step gets its own throwaway ini file (removed
	# before the final image copies app.conf.d/) - the runtime container needs headroom too though:
	# opcache.preload (frankenphp/conf.d/20-app.prod.ini) reruns essentially this same eager
	# compilation at the start of every worker process, so that file carries its own persistent
	# memory_limit bump rather than relying on php.ini-production's default. 1G since 2026-12-21: the
	# Twig warmup outgrew 512M (a deploy died on it, reproduced with `cache:clear --env=prod`), the
	# same headroom the dev image was given on 2026-11-05.
	echo 'memory_limit = 1G' > "$PHP_INI_DIR/app.conf.d/99-build-only-memory-limit.ini"
	composer run-script --no-dev post-install-cmd
	if [ -f importmap.php ]; then
		php bin/console asset-map:compile
	fi
	rm "$PHP_INI_DIR/app.conf.d/99-build-only-memory-limit.ini"
	chmod +x bin/console
	chmod -R g=u var
	sync
EOF

# Collect shared libraries needed by FrankenPHP and PHP extensions
# hadolint ignore=DL3008,SC3054,DL4006
RUN <<-'EOF'
	apt-get update
	apt-get install -y --no-install-recommends libtree
	mkdir -p /tmp/libs
	BINARIES=(frankenphp php file pdftotext)
	for target in $(printf '%s\n' "${BINARIES[@]}" | xargs -I{} which {}) \
		$(find "$(php -r 'echo ini_get("extension_dir");')" -maxdepth 2 -name "*.so"); do
		libtree -pv "$target" 2>/dev/null | grep -oP '(?:── )\K/\S+(?= \[)' | while IFS= read -r lib; do
			[ -f "$lib" ] && cp -n "$lib" /tmp/libs/
		done
	done
	rm -rf /var/lib/apt/lists/*
EOF

# Prod FrankenPHP image
FROM debian:13-slim AS frankenphp_prod

SHELL ["/bin/bash", "-euxo", "pipefail", "-c"]

ENV APP_ENV=prod
ENV PHP_INI_SCAN_DIR=":/usr/local/etc/php/app.conf.d"

COPY --from=frankenphp_prod_builder /usr/local/bin/frankenphp /usr/local/bin/frankenphp
COPY --from=frankenphp_prod_builder /usr/local/bin/php /usr/local/bin/php
COPY --from=frankenphp_prod_builder /usr/local/bin/docker-php-entrypoint /usr/local/bin/docker-php-entrypoint
COPY --from=frankenphp_prod_builder /usr/local/lib/php/extensions /usr/local/lib/php/extensions
COPY --from=frankenphp_prod_builder /tmp/libs /usr/lib

COPY --from=frankenphp_prod_builder /usr/local/etc/php/conf.d /usr/local/etc/php/conf.d
COPY --from=frankenphp_prod_builder /usr/local/etc/php/php.ini /usr/local/etc/php/php.ini
COPY --from=frankenphp_prod_builder /usr/local/etc/php/app.conf.d /usr/local/etc/php/app.conf.d

COPY --from=frankenphp_prod_builder /etc/frankenphp/Caddyfile /etc/frankenphp/Caddyfile

# CA certificates for TLS, file/libmagic for Symfony MIME type detection
COPY --from=frankenphp_prod_builder /etc/ssl/certs/ca-certificates.crt /etc/ssl/certs/ca-certificates.crt
COPY --from=frankenphp_prod_builder /etc/ssl/openssl.cnf /etc/ssl/openssl.cnf
COPY --from=frankenphp_prod_builder /usr/bin/file /usr/bin/file
COPY --from=frankenphp_prod_builder /usr/lib/file/magic.mgc /usr/lib/file/magic.mgc
# pdftotext, for the Claude connector reading a teacher's PDF (App\Service\DocumentTextExtractor);
# its shared libraries come with the others, collected by libtree in the builder stage.
COPY --from=frankenphp_prod_builder /usr/bin/pdftotext /usr/bin/pdftotext

ENV  OPENSSL_CONF=/etc/ssl/openssl.cnf XDG_CONFIG_HOME=/config XDG_DATA_HOME=/data SSL_CERT_FILE=/etc/ssl/certs/ca-certificates.crt

RUN <<-EOF
	mkdir -p /data/caddy /config/caddy
	chown -R www-data:www-data /data /config
	# Remove setuid/setgid bits
	find / -perm /6000 -type f -exec chmod a-s {} + 2>/dev/null || true
EOF

COPY --link --exclude=var --from=frankenphp_prod_builder /app /app
# Group 0 + g=u for arbitrary-UID runtimes (e.g. OpenShift).
COPY --chown=www-data:0 --from=frankenphp_prod_builder /app/var /app/var
RUN chmod g=u /app/var

# Session save_path (config/packages/framework.yaml) and the lock directory (LOCK_DSN, shared by
# the `php` and `worker` containers) - pre-create with the same www-data:0 + g=u ownership as the
# rest of /app/var, *before* compose.prod.yaml's named volumes get mounted here, so Docker's
# first-time volume seeding copies these permissions instead of defaulting to root.
RUN mkdir -p /app/var/sessions /app/var/lock && chown www-data:0 /app/var/sessions /app/var/lock && chmod g=u /app/var/sessions /app/var/lock

COPY --link --chmod=755 frankenphp/docker-entrypoint.sh /usr/local/bin/docker-entrypoint

USER www-data

WORKDIR /app

ENTRYPOINT ["docker-entrypoint"]

HEALTHCHECK --start-period=60s CMD php -r 'exit(false === @file_get_contents("http://localhost:2019/metrics", context: stream_context_create(["http" => ["timeout" => 5]])) ? 1 : 0);'
CMD [ "frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile" ]

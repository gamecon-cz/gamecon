# PHP 5.6, 7.3 and 8.2 from packages.sury.org, which still backports security fixes to them, for the year archives.
# Dockerfile.archive of the archive branches was written for php:<version>-apache (2022-2025 for gameconcz/gamecon:8.2),
# so this image offers what those offer: docroot, extensions, no php.ini, logs on stdout/stderr, apache2-foreground.

FROM debian:trixie-slim

# 5.6, 7.3, 8.2 or empty for Apache without PHP
ARG PHP_MINOR=""
# Sury's exact build to install, so that a new build is never served from the build cache
ARG PHP_BUILD=""

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends apache2 ca-certificates curl; \
    if [ -n "$PHP_MINOR" ]; then \
        # What the image each era was written for has beyond PHP's core extensions
        case "$PHP_MINOR" in \
            5.6) extensions=""; other_packages=""; other_extensions="mysql" ;; \
            7.3) extensions="intl gd bcmath"; other_packages=""; other_extensions="" ;; \
            # imagick as in gameconcz/gamecon:8.2: SVG needs the extra coders, AVIF an encoder. Its package has
            # a version of its own, so it is not pinned to PHP_BUILD.
            8.2) extensions="intl gd bcmath zip"; \
                 other_packages="php8.2-imagick libmagickcore-7.q16-10-extra libheif-plugin-aomenc"; \
                 other_extensions="imagick" ;; \
            *) echo "No package list for PHP $PHP_MINOR"; exit 1 ;; \
        esac; \
        curl -fsSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb; \
        dpkg -i /tmp/debsuryorg-archive-keyring.deb; \
        rm /tmp/debsuryorg-archive-keyring.deb; \
        echo "deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ trixie main" \
            > /etc/apt/sources.list.d/php.list; \
        apt-get update; \
        version="${PHP_BUILD:+=$PHP_BUILD}"; \
        packages="libapache2-mod-php$PHP_MINOR$version $other_packages"; \
        for package in cli common curl mbstring mysql readline sqlite3 xml $extensions; do \
            packages="$packages php$PHP_MINOR-$package$version"; \
        done; \
        apt-get install -y --no-install-recommends $packages; \
        # The official images run on PHP's built-in defaults; Debian ships php.ini-production
        rm -f /etc/php/$PHP_MINOR/apache2/php.ini /etc/php/$PHP_MINOR/cli/php.ini; \
        # Debian's build keeps sessions in /var/lib/php/sessions, which www-data may not list, so the session GC
        # raised notices the archive logged; the official images keep them in the temporary directory.
        echo 'session.save_path = ""' > /etc/php/$PHP_MINOR/mods-available/archive-sessions.ini; \
        phpenmod -v "$PHP_MINOR" archive-sessions; \
        case "$PHP_MINOR" in \
            # The official 5.6 and 7.3 images have no OPcache, and the 256 MiB of an archive was measured without it
            5.6|7.3) phpdismod -v "$PHP_MINOR" opcache ;; \
            # AVIF must be writable, not only listed; the Dockerfile.archive of 2022-2025 runs composer on build
            8.2) php -r '$image = new Imagick(); $image->newImage(8, 8, "red"); $image->setImageFormat("avif"); exit($image->getImageBlob() === "" ? 1 : 0);'; \
                 curl -fsSL https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer; \
                 composer --version ;; \
        esac; \
        for extension in curl json mbstring mysqli pdo_mysql pdo_sqlite xml $extensions $other_extensions; do \
            php -r 'exit(extension_loaded($argv[1]) ? 0 : 1);' "$extension" || { echo "PHP $PHP_MINOR lacks $extension"; exit 1; }; \
        done; \
    fi; \
    apt-get purge -y --auto-remove curl; \
    rm -rf /var/lib/apt/lists/*

COPY --chmod=755 apache2-foreground /usr/local/bin/apache2-foreground
COPY docker-php.conf docker-static.conf /tmp/apache/

RUN set -eux; \
    if [ -n "$PHP_MINOR" ]; then \
        cp /tmp/apache/docker-php.conf /etc/apache2/conf-available/docker-php.conf; \
    else \
        cp /tmp/apache/docker-static.conf /etc/apache2/conf-available/docker-php.conf; \
    fi; \
    rm -r /tmp/apache; \
    a2enconf docker-php; \
    a2dismod -f mpm_event mpm_worker || true; \
    a2enmod mpm_prefork; \
    ln -sfT /dev/stdout /var/log/apache2/access.log; \
    ln -sfT /dev/stderr /var/log/apache2/error.log; \
    ln -sfT /dev/stdout /var/log/apache2/other_vhosts_access.log; \
    chown -R --no-dereference www-data:www-data /var/log/apache2; \
    rm -f /var/www/html/index.html; \
    chown www-data:www-data /var/www/html; \
    # The Dockerfile.archive of 2022-2025 sets up nothing itself: gameconcz/gamecon:8.2 already served
    # /var/www/html/gamecon with these modules. The older ones move the docroot there on their own.
    if [ "$PHP_MINOR" = 8.2 ]; then \
        sed -ri 's!/var/www/html$!/var/www/html/gamecon!' /etc/apache2/sites-available/000-default.conf; \
        a2enmod rewrite expires headers; \
    fi; \
    apache2ctl configtest

WORKDIR /var/www/html

STOPSIGNAL SIGWINCH

EXPOSE 80

CMD ["apache2-foreground"]

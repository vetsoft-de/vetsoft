###############snip begin###########
#FROM php – newest-version
# Bewusst ohne feste Minor-Version: immer das aktuelle PHP 8.x.
# Seit PHP 8.6 (php:8-fpm ab 19.11.2026) enthaelt das offizielle Image kein
# pecl/pear mehr (docker-library/php#1654, PECL ist zugunsten von PIE
# abgekuendigt), ist immer ZTS gebaut und hat mbstring nicht mehr fest
# einkompiliert - mbstring wird deshalb unten nachinstalliert, xdebug per PIE.
FROM php:8-fpm
# Verzeichnis config anlegen vorher, mit php.ini, in die muss
# output_buffering=8192
COPY config/php.ini /usr/local/etc/php/
# damit im Log keine Fehler auftauchen und der Build nicht abbricht
ENV DEBIAN_FRONTEND noninteractive
# Spracheinstellung
RUN apt-get update && apt-get install -y locales
## Set LOCALE to UTF8 # 
RUN echo "de_DE.UTF-8 UTF-8" > /etc/locale.gen 
RUN locale-gen de_DE.UTF-8 
RUN dpkg-reconfigure locales 
RUN /usr/sbin/update-locale LANG=de_DE.UTF-8
ENV LC_ALL de_DE.UTF-8
# extra vorab eingefuegt, da ansonsten die install templates fehlen
RUN apt-get install -y apt-utils
# einfuegen der Software :-)
RUN apt-get install -y \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \ 
        libpq-dev \
        libedit-dev \
        libxml2-dev \
        vim \
        libzip-dev \
        libonig-dev \
        unzip \
        zip
RUN docker-php-ext-configure gd --with-freetype=/usr/include/ --with-jpeg=/usr/include/
RUN docker-php-ext-install -j$(nproc) gd
RUN docker-php-ext-install -j$(nproc) pgsql
RUN docker-php-ext-install -j$(nproc) zip
RUN docker-php-ext-install -j$(nproc) soap
# ab PHP 8.6 nicht mehr im Basis-Image enthalten (vs/ nutzt mb_*-Funktionen)
RUN php -m | grep -qix mbstring || docker-php-ext-install -j$(nproc) mbstring
# die folgenden war frueher mal notwendig, jetzt nicht mehr
# RUN docker-php-ext-install -j$(nproc) json
# RUN docker-php-ext-configure readline
# RUN docker-php-ext-install -j$(nproc) readline
# RUN docker-php-ext-enable readline gd
# limbas extra
RUN apt-get update && apt-get install -y \
    git \
    imagemagick \
    libmagickwand-dev --no-install-recommends \
    && rm -rf /var/lib/apt/lists/*

# install imagick
RUN git clone https://github.com/Imagick/imagick --depth 1 /tmp/imagick \
    && cd /tmp/imagick \
    && phpize && ./configure \
    && make \
    && make install \
    && apt-get clean

RUN docker-php-ext-enable imagick

# old
# Version is not officially released https://pecl.php.net/get/imagick but following works for PHP 8
#RUN mkdir -p /usr/src/php/ext/imagick; \
#    curl -fsSL https://github.com/Imagick/imagick/archive/06116aa24b76edaf6b1693198f79e6c295eda8a9.tar.gz | tar xvz -C "/usr/src/php/ext/imagick" --strip 1; \
#    docker-php-ext-install imagick; 

# xdebug nur auf Entwicklungsrechnern: VS_XDEBUG=1 in der .env (wird von
# docker-compose.yml als Build-Argument durchgereicht), danach
# "docker compose build php-fpm-praxis" und Container neu erzeugen.
# Standard (Kundenserver): aus. Mit start_with_request=yes versucht xdebug sonst
# bei jeder Anfrage einen Debugger zu erreichen (bremst, fuellt das Log).
# Installation per PIE (Nachfolger von pecl, nur waehrend des Builds
# eingebunden). Gibt es fuer die aktuelle PHP-Version noch kein stabiles
# xdebug (z.B. PHP 8.6 bis xdebug 3.6 erscheint), wird die neueste
# Vorabversion genommen. PIE traegt zend_extension selbst ein
# (docker-php-ext-xdebug.ini), xdebug.ini enthaelt nur die Einstellungen.
ARG WITH_XDEBUG=0
RUN --mount=type=bind,from=ghcr.io/php/pie:bin,source=/pie,target=/usr/local/bin/pie \
    if [ "$WITH_XDEBUG" = "1" ]; then \
        { pie install --no-interaction xdebug/xdebug \
          || pie install --no-interaction "xdebug/xdebug:*@alpha"; } \
        && mkdir -p /var/log/xdebug && chown www-data: /var/log/xdebug \
        && { echo xdebug.mode=debug; \
             echo xdebug.log=/var/log/xdebug/xdebug.log; \
             echo xdebug.start_with_request=yes; \
             echo xdebug.discover_client_host=1; \
           } > /usr/local/etc/php/conf.d/xdebug.ini; \
    else echo "xdebug: aus (WITH_XDEBUG=$WITH_XDEBUG)"; fi

# Install composer - hinzugefuegt Dirk 20201213 fuer fiskaly client ...
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

# Eigenes venv fuer das Frontend-Testtool (vs/admin/testtool-modern-api.php),
# das die tests/-Pytest-Suite aus der laufenden App heraus anstossen kann.
# Eigenes venv statt System-Pip, da Debian (trixie) System-Python als
# "externally-managed" markiert (PEP 668). Baseline-Versionen hier fest
# hinterlegt (nicht per COPY aus tests/requirements.txt, da der
# Build-Context nur ./docker-compose/ ist, nicht das Repo-Root) - wird bei
# jedem Container-Start zusaetzlich gegen die echte tests/requirements.txt
# resynchronisiert, siehe pytest-venv-sync-entrypoint.sh weiter unten.
RUN apt-get update && apt-get install -y python3-venv && rm -rf /var/lib/apt/lists/* \
    && python3 -m venv /opt/pytest-venv \
    && /opt/pytest-venv/bin/pip install --no-cache-dir "pytest>=7.4" "requests>=2.31" "psycopg2-binary>=2.9"

COPY pytest-venv-sync-entrypoint.sh /usr/local/bin/pytest-venv-sync-entrypoint.sh
RUN chmod +x /usr/local/bin/pytest-venv-sync-entrypoint.sh
ENTRYPOINT ["/usr/local/bin/pytest-venv-sync-entrypoint.sh"]
CMD ["php-fpm"]
#######################snip end#####################
#CMD /vetsoft/com.fiskaly.service-linux-amd64-v1.2.100 ; apache2ctl -D FOREGROUND 
#COPY ./docker-entrypoint.sh /docker-entrypoint.sh
#COPY ./start.sh /start.sh
#RUN chmod +x /docker-entrypoint.sh
#RUN chmod +x /start.sh
#CMD ["/vetsoft/com.fiskaly.service-linux-amd64-v1.2.100"]
#CMD ["/vetsoft/com.fiskaly.service-linux-amd64-v1.2.100; apache2ctl -D FOREGROUND"]
#CMD /vetsoft/com.fiskaly.service-linux-amd64-v1.2.100 ; /etc/init.d/apache2 -D FOREGROUND
#CMD ["/vetsoft/com.fiskaly.service-linux-amd64-v1.2.100"]
#ENTRYPOINT ["/docker-entrypoint.sh"]
#CMD /start.sh

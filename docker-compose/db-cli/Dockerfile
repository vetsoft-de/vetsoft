#FROM php -- newest-version for cli
FROM php:8-cli
# einfuegen der Software :-)
ENV DEBIAN_FRONTEND noninteractive
RUN apt-get update && apt-get install -y locales
## Set LOCALE to UTF8 # 
RUN echo "de_DE.UTF-8 UTF-8" > /etc/locale.gen 
RUN locale-gen de_DE.UTF-8 
RUN dpkg-reconfigure locales 
RUN /usr/sbin/update-locale LANG=de_DE.UTF-8
ENV LC_ALL de_DE.UTF-8
RUN apt-get install -y apt-utils
# extra vorab eingefuegt, da ansonsten die install templates fehlen
RUN apt-get install -y \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \ 
	libpq-dev \
	libedit-dev \
	vim
RUN docker-php-ext-configure gd --with-freetype-dir=/usr/include/ --with-jpeg-dir=/usr/include/
RUN docker-php-ext-install -j$(nproc) gd
RUN docker-php-ext-install -j$(nproc) pgsql

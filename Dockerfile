FROM php:8.3-apache-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl gnupg procps iproute2 libsqlite3-dev pkg-config && \
    install -m 0755 -d /etc/apt/keyrings && \
    curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc && \
    chmod a+r /etc/apt/keyrings/docker.asc && \
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/debian bookworm stable" > /etc/apt/sources.list.d/docker.list && \
    apt-get update && apt-get install -y --no-install-recommends docker-ce-cli docker-compose-plugin && \
    docker-php-ext-install pdo_sqlite sockets && a2enmod rewrite headers && \
    cp /etc/apache2/ports.conf /etc/apache2/ports.conf.orig && sed -i 's/^Listen 80$/Listen 8090/' /etc/apache2/ports.conf && \
    sed -i 's/<VirtualHost \*:80>/<VirtualHost *:8090>/' /etc/apache2/sites-available/000-default.conf && \
    rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html
COPY public/ /var/www/html/
COPY app/ /var/www/app/
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod 0755 /usr/local/bin/docker-entrypoint.sh && \
    mkdir -p /var/www/storage /var/www/stacks && chown -R www-data:www-data /var/www/storage /var/www/stacks
ENV APP_STORAGE=/var/www/storage APP_STACKS=/var/www/stacks HOST_PROC=/host/proc HOST_SYS=/host/sys HOST_ROOT=/host
EXPOSE 8090
ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]

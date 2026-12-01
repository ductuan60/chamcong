FROM php:8.3-apache

# pdo_sqlite có sẵn trong image php chính thức
ENV TZ=Asia/Ho_Chi_Minh \
    CHAMCONG_DATA_DIR=/data

RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev \
 && docker-php-ext-install zip \
 && apt-get purge -y --auto-remove && rm -rf /var/lib/apt/lists/*

RUN ln -snf /usr/share/zoneinfo/$TZ /etc/localtime && echo $TZ > /etc/timezone \
 && printf "date.timezone=Asia/Ho_Chi_Minh\nexpose_php=Off\ndisplay_errors=Off\nlog_errors=On\n" > /usr/local/etc/php/conf.d/chamcong.ini \
 && a2enmod headers remoteip \
 && printf "ServerTokens Prod\nServerSignature Off\n" > /etc/apache2/conf-enabled/security-chamcong.conf \
 && mkdir -p /data && chown www-data:www-data /data

COPY --chown=www-data:www-data app/ /var/www/html/
RUN rm -rf /var/www/html/data

COPY docker-entrypoint.sh /usr/local/bin/chamcong-entrypoint
VOLUME /data
ENTRYPOINT ["chamcong-entrypoint"]
CMD ["apache2-foreground"]
EXPOSE 80
HEALTHCHECK --interval=60s --timeout=5s CMD php -r "exit(@file_get_contents('http://127.0.0.1/index.php') === false);"

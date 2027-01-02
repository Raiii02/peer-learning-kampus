FROM php:8.2-apache

RUN docker-php-ext-install mysqli pdo pdo_mysql \
    && a2enmod rewrite headers

COPY . /var/www/html/

RUN mkdir -p /var/www/html/uploads/avatars /var/www/html/uploads/bukti_nilai /var/www/html/uploads/materi \
    && chown -R www-data:www-data /var/www/html/uploads

CMD sh -c "sed -i 's/Listen 80/Listen ${PORT:-80}/g' /etc/apache2/ports.conf && sed -i 's/:80/:${PORT:-80}/g' /etc/apache2/sites-available/000-default.conf && apache2-foreground"CMD sh -c "mkdir -p /var/www/html/uploads/avatars /var/www/html/uploads/bukti_nilai /var/www/html/uploads/khs /var/www/html/uploads/materi && chown -R www-data:www-data /var/www/html/uploads && sed -i 's/Listen 80/Listen ${PORT:-80}/g' /etc/apache2/ports.conf && sed -i 's/:80/:${PORT:-80}/g' /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"
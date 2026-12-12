# syntax=docker/dockerfile:1
#
# QR Scan — PHP 8.3 + Apache image.
# Web root is public/; config/, vendor/ and scripts/ stay outside it.
#
FROM php:8.3-apache

# --- PHP extensions ---------------------------------------------------------
#   pdo_mysql : all DB access
#   gd        : getimagesize() for uploads + endroid/qr-code PngWriter
#   zip       : offline .xlsx / .docx parsing with ZipArchive
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libzip-dev \
        pango1.0-tools \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# --- PHP upload limits (multiple images, up to 10 MB each) ------------------
COPY php.ini /usr/local/etc/php/conf.d/zz-museum-uploads.ini

# --- Apache: serve public/ and allow the app's .htaccess rules --------------
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
ENV LANG=C.utf8
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
 && printf '<Directory %s>\n\tOptions Indexes FollowSymLinks\n\tAllowOverride All\n\tRequire all granted\n</Directory>\n' \
        "$APACHE_DOCUMENT_ROOT" > /etc/apache2/conf-available/zz-docroot.conf \
 && a2enconf zz-docroot

# --- Application code -------------------------------------------------------
WORKDIR /var/www/html
COPY . /var/www/html
RUN mkdir -p /usr/share/fonts/truetype/museum \
  && cp /var/www/html/public/assets/fonts/NotoSansMyanmar-Regular.ttf /usr/share/fonts/truetype/museum/ \
  && cp /var/www/html/vendor/endroid/qr-code/assets/open_sans.ttf /usr/share/fonts/truetype/museum/ \
  && fc-cache -f

# Uploads + generated QR PNGs must be writable by the web server.
RUN mkdir -p /var/www/html/public/uploads/qr \
 && chown -R www-data:www-data /var/www/html/public/uploads \
 && chmod +x /var/www/html/docker-entrypoint.sh

# Re-assert upload dir ownership on boot (named volumes may inherit host uids).
ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]
CMD ["apache2-foreground"]

EXPOSE 80

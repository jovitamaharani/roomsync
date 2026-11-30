FROM php:8.3-apache

# 1. Install dependensi sistem & ekstensi PHP yang dibutuhkan proyek
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
        libzip-dev \
    && docker-php-ext-install pdo_pgsql pgsql zip \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# 2. Salin seluruh kode proyek ke root Apache
WORKDIR /var/www/html
COPY . /var/www/html

# 3. Sesuaikan port Apache dengan env PORT milik Render (default 80 jika lokal)
CMD ["sh", "-c", "sed -i \"s/80/${PORT:-80}/g\" /etc/apache2/ports.conf /etc/apache2/sites-available/000-default.conf && apache2-foreground"]

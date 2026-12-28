FROM php:8.5-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
RUN printf 'Listen 10000\n' > /etc/apache2/ports.conf \
    && install -d -o www-data -g www-data -m 0700 /var/www/logs

COPY app/ /var/www/app/
COPY web/ /var/www/web/
COPY deploy/index.php /var/www/web/index.php
COPY deploy/migrar-metricas.php /var/www/deploy/migrar-metricas.php
COPY docs/04_atualizar_view_promocoes.sql /var/www/docs/04_atualizar_view_promocoes.sql
COPY docs/05_criar_metricas_diarias.sql /var/www/docs/05_criar_metricas_diarias.sql
COPY docs/06_preparar_contas_publicas_postgresql.sql /var/www/docs/06_preparar_contas_publicas_postgresql.sql

COPY docs/14_cupons_postgresql.sql /var/www/docs/14_cupons_postgresql.sql
COPY docs/16_cupons_awin_postgresql.sql /var/www/docs/16_cupons_awin_postgresql.sql
COPY docs/17_comparacao_postgresql.sql /var/www/docs/17_comparacao_postgresql.sql
COPY docs/19_indices_log_coleta_postgresql.sql /var/www/docs/19_indices_log_coleta_postgresql.sql
EXPOSE 10000

CMD ["sh", "-c", "php /var/www/deploy/migrar-metricas.php && exec apache2-foreground"]

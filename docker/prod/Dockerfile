# 本番用のイメージ。1つのファイルから、app（PHP-FPM）と nginx の2つを作る。
# ビルドとプッシュは deploy/push.sh で行う

# 画面をビルドする
FROM node:24-slim AS assets
WORKDIR /build
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# PHPのパッケージを入れる。Composer は完成したイメージに残らない
FROM composer:2 AS vendor
WORKDIR /build
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction
COPY app ./app
COPY database ./database
RUN composer dump-autoload --no-dev --no-scripts --optimize

FROM php:8.4-fpm AS app
RUN docker-php-ext-install pdo_mysql \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/prod/php.ini "$PHP_INI_DIR/conf.d/app.ini"
# 元からある zz-docker.conf より後に読ませるため、名前を zzz で始める
COPY docker/prod/php-fpm.conf /usr/local/etc/php-fpm.d/zzz-app.conf

WORKDIR /var/www/html
COPY . .
COPY --from=vendor /build/vendor ./vendor
# Laravel は manifest.json を見て、読み込む画面のファイル名を決める
COPY --from=assets /build/public/build/manifest.json ./public/build/manifest.json
# コードは root の持ち物のままにして、実行中に書き込む場所だけを www-data に渡す
RUN php artisan package:discover \
 && php artisan view:cache \
 && chown -R www-data:www-data storage bootstrap/cache
USER www-data

FROM nginx:stable-alpine AS nginx
COPY docker/prod/nginx.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
COPY --from=assets /build/public/build /var/www/html/public/build
# PHP のコードは PHP-FPM のイメージだけに置く
RUN rm /var/www/html/public/index.php

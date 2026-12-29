# 画面をビルドする
FROM node:24-slim AS assets
WORKDIR /build
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# app-base は compose.e2e.yaml で指定した、開発環境と同じ PHP のイメージ
FROM app-base
USER root
RUN chown app:app /var/www/html
USER app

COPY --chown=app:app composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction

COPY --chown=app:app . .
COPY --from=assets --chown=app:app /build/public/build ./public/build
# テストから本物のOllamaを呼ばないよう、つながらないURLにする
RUN sed 's|^OLLAMA_URL=.*|OLLAMA_URL=http://127.0.0.1:9|' .env.example > .env \
 && composer dump-autoload --no-dev \
 && php artisan key:generate

CMD ["sh", "-c", "php artisan migrate --force && exec php artisan serve --host=0.0.0.0 --port=8000"]

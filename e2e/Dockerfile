# バージョンは package.json の @playwright/test と必ずそろえる
FROM mcr.microsoft.com/playwright:v1.66.1-noble
WORKDIR /e2e
COPY package.json package-lock.json ./
RUN npm ci
COPY playwright.config.js ./
COPY tests ./tests
CMD ["npx", "playwright", "test"]

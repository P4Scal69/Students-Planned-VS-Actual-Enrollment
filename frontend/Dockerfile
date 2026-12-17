FROM node:22-alpine

WORKDIR /app

COPY package*.json ./
RUN npm install

ARG CACHEBUST=2
COPY . .
ENV BUILD_DATE=2026-12-17T04:32:00Z
RUN echo "Cache bust: $CACHEBUST" && npm run build

EXPOSE 8080

ENV NODE_ENV=production

CMD npx vite preview --host 0.0.0.0 --port 8080

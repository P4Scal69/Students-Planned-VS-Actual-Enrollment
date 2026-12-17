FROM node:22-alpine

WORKDIR /app

ARG CACHEBUST=5

COPY package*.json ./
RUN npm install --legacy-peer-deps

COPY . .
RUN npm run build

EXPOSE 8080

ENV NODE_ENV=production

CMD npx vite preview --host 0.0.0.0 --port 8080

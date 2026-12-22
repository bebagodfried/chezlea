FROM node:22-alpine
ENV NODE_ENV=production \
    HTTP_PORT=9101 \
    PRINTER_PORT=9100
WORKDIR /app
COPY package.json ./
COPY src ./src
EXPOSE 9100 9101
USER node
CMD ["node", "src/server.cjs"]

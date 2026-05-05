FROM node:22-alpine

ARG UID=1000
ARG GID=1000

RUN if ! getent group ${GID} >/dev/null; then addgroup -g ${GID} -S app; fi \
    && if ! getent passwd ${UID} >/dev/null; then adduser -u ${UID} -S app -G $(getent group ${GID} | cut -d: -f1); fi

WORKDIR /var/www/html

EXPOSE 5173

CMD ["sh", "-c", "npm install && npm run dev -- --host 0.0.0.0"]

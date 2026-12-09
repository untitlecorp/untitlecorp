FROM php:8.4-fpm-alpine

# 호스트 사용자와 UID/GID를 맞추기 위한 값 (compose에서 넘겨줌)
ARG UID=1000
ARG GID=1000

# 1) 런타임 라이브러리 + 빌드용 패키지 설치
# 2) PHP 확장 설치
# 3) 빌드용 패키지 삭제 (이미지 용량 줄이기)
RUN apk add --no-cache \
        icu-libs \
        libzip \
        git \
        unzip \
        shadow \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        icu-dev \
        libzip-dev \
    && docker-php-ext-install -j$(nproc) \
        intl \
        pdo_mysql \
        zip \
        bcmath \
        opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

# Composer 2를 공식 이미지에서 복사
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# www-data의 UID/GID를 호스트 사용자와 맞춤 (storage 권한 문제 방지)
RUN usermod -o -u ${UID} www-data \
    && groupmod -o -g ${GID} www-data

# 커스텀 php.ini (zz- 접두사: 다른 설정보다 마지막에 읽히게)
COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

USER www-data
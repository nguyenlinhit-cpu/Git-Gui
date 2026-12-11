FROM php:8.3-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip zenity \
    && rm -rf /var/lib/apt/lists/* \
    # Repo mount từ máy host thường khác chủ sở hữu, tránh lỗi "dubious ownership".
    && git config --system --add safe.directory '*'

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --optimize

# Cho phép API thao tác với repo mount vào /repo (xem README).
ENV GIT_GUI_ALLOWED_ROOTS=/repo
# UTF-8 để hộp thoại zenity đọc được tiêu đề tiếng Việt (không có thì zenity thoát ngay).
ENV LANG=C.UTF-8
# Container chạy bằng uid của máy host (xem compose.yaml): cần HOME và /config ghi được với mọi user.
ENV HOME=/config GIT_CONFIG_GLOBAL=/config/gitconfig
RUN mkdir -p /config && chmod 777 /config

EXPOSE 8000
CMD ["php", "-S", "0.0.0.0:8000", "-t", "frontend/public", "backend/router.php"]

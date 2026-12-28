FROM php:8.3-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends git gh unzip ca-certificates \
    && rm -rf /var/lib/apt/lists/* \
    # Repo mount từ máy host thường khác chủ sở hữu, tránh lỗi "dubious ownership".
    && git config --system --add safe.directory '*'

# Tăng giới hạn body PHP để hỗ trợ POST /api/analysis/analyze và /export (tối đa 32 MB).
RUN printf '%s\n' \
    'post_max_size = 40M' \
    'upload_max_filesize = 40M' \
    'memory_limit = 256M' \
    > /usr/local/etc/php/conf.d/git-gui.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --no-scripts --no-autoloader
COPY backend ./backend
COPY frontend ./frontend
COPY desktop/router.php ./desktop/router.php
COPY phpunit.xml.dist README.md LICENSE ./
RUN composer dump-autoload --optimize

# Cho phép API thao tác với repo mount vào /repo (xem README).
ENV GIT_GUI_ALLOWED_ROOTS=/repo
# Container chạy bằng uid của máy host (xem compose.yaml): cần HOME và /config ghi được với mọi user
# để lưu cả gitconfig và phiên đăng nhập GitHub (/config/.config/git-gui/).
ENV HOME=/config GIT_CONFIG_GLOBAL=/config/gitconfig
RUN mkdir -p /config /repo /app/.phpunit.cache && chmod 777 /config /app/.phpunit.cache

EXPOSE 8000
HEALTHCHECK --interval=15s --timeout=3s --start-period=5s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8000/api/github/status") !== false ? 0 : 1);'

CMD ["php", "-S", "0.0.0.0:8000", "-t", "frontend/public", "backend/router.php"]

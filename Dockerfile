FROM stilleshan/dujiaoka:latest
WORKDIR /dujiaoka
RUN rm -rf .git .idea app config database modify public resources routes tests .env bootstrap/cache/*.php
COPY src/ ./
RUN test -f vendor/autoload.php && test -x /start.sh && mkdir -p storage/framework/views public/uploads bootstrap/cache && chmod 775 bootstrap/cache && php -l app/Http/Controllers/Pay/AlipayController.php && php -l routes/common/web.php

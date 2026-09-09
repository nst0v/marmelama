# МарМелАма

Сайт питомника европейской бурмы «МарМелАма» на Laravel, Blade, Filament и MySQL.

Проект заменяет старый PHP-сайт современной структурой: публичная часть работает на Blade-шаблонах, а компактная Filament-админка предназначена для котят, помётов, слайдов, отзывов, производителей и контактов. Данные из старого сайта импортируются отдельной artisan-командой.

## Что внутри

- Laravel 13
- Filament 5 для админки
- Blade для публичных страниц
- MySQL или MariaDB для базы данных
- Импорт старой базы через `php artisan site:import-dump`
- Без Node, Vite, Astro и TypeScript

## Требования

Перед запуском нужны:

- PHP 8.3 или новее
- Composer 2
- MySQL 8 или MariaDB
- Расширения PHP: `pdo`, `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `ctype`, `json`, `tokenizer`, `xml`

Проверить версии:

```bash
php -v
composer -V
mysql --version
```

## Быстрый запуск на MySQL

Команды ниже рассчитаны на Linux, macOS или WSL. Если проект уже скачан, начни с команды `cd marmelama`.

1. Скачай проект и установи PHP-зависимости:

```bash
git clone git@github.com:nst0v/marmelama.git
cd marmelama
composer install
```

2. Создай базу данных MySQL и отдельного пользователя для проекта:

```bash
mysql -u root -p <<'SQL'
CREATE DATABASE IF NOT EXISTS marmelama CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'marmelama'@'localhost' IDENTIFIED BY 'marmelama_password';
GRANT ALL PRIVILEGES ON marmelama.* TO 'marmelama'@'localhost';
FLUSH PRIVILEGES;
SQL
```

Если хочешь другой пароль, замени `marmelama_password` в SQL-команде и в `.env`.

3. Создай `.env` и пропиши подключение к MySQL:

```bash
[ -f .env ] || cp .env.example .env
php -r '$env = file_get_contents(".env"); $values = ["APP_URL" => "http://127.0.0.1:8000", "DB_CONNECTION" => "mysql", "DB_HOST" => "127.0.0.1", "DB_PORT" => "3306", "DB_DATABASE" => "marmelama", "DB_USERNAME" => "marmelama", "DB_PASSWORD" => "marmelama_password"]; foreach ($values as $key => $value) { $env = preg_replace("/^".$key."=.*/m", $key."=".$value, $env); } file_put_contents(".env", $env);'
```

После этой команды в `.env` должны быть такие настройки:

```env
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=marmelama
DB_USERNAME=marmelama
DB_PASSWORD=marmelama_password
```

4. Подготовь Laravel:

```bash
php artisan key:generate
php artisan optimize:clear
php artisan migrate
php artisan storage:link
```

5. Создай пользователя админки:

```bash
php artisan make:filament-user
```

Команда спросит имя, email и пароль. Эти данные потом используются для входа в `/admin`.

6. Запусти сайт:

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

После запуска открой:

```text
http://127.0.0.1:8000
http://127.0.0.1:8000/admin
```

Остановить локальный сервер можно через `Ctrl+C` в терминале.

## Импорт старого сайта

Старый SQL-дамп не хранится в git. Его нужно положить локально, например в папку загрузок.

Сначала проверь, что команда видит данные:

```bash
php artisan site:import-dump "/полный/путь/до/marmelama_rf.sql" --dry-run
```

Если проверка прошла нормально, запусти импорт в MySQL-базу:

```bash
php artisan site:import-dump "/полный/путь/до/marmelama_rf.sql" --fresh
```

Если рядом есть скачанные файлы старого сайта, укажи папку со старыми изображениями:

```bash
php artisan site:import-dump "/полный/путь/до/marmelama_rf.sql" --fresh --image-source="/полный/путь/до/old_site/file"
```

После импорта убедись, что публичная ссылка на `storage` создана:

```bash
php artisan storage:link
```

Если старые картинки уже лежали в `public/images`, можно перенести их в правильное хранилище:

```bash
php artisan media:sync-storage
```

## Основные страницы

- `/` - главная
- `/kittens` - котята
- `/kittens/{slug}` - отдельный котёнок
- `/litters` - помёты
- `/litters/{slug}` - отдельный помёт
- `/parents/1` - коты
- `/parents/0` - кошки
- `/reviews` - отзывы
- `/delivery` - доставка
- `/contacts` - контакты
- `/gallery` - галерея
- `/news` - новости
- `/archive` - постоянное перенаправление на проданных котят
- `/admin` - админка Filament

Старые `/pets`, `/pomet` и `/dostavka` постоянно перенаправляются на новые адреса. URL записей вида `/pets/1`, `/pomet/26`, `/parents/0/74`, `/news/12` поддерживаются, если такие записи есть в импортированных данных.

## Настройки сайта

Из таблицы `site_settings` берутся только понятные владельцу контакты: телефон, email и ссылка MAX. Технические ключи, типы и группы в админке не редактируются.

Если настройки еще не заполнены, сайт использует резервные значения из кода:

- название: `МарМелАма`
- город: `Омск`
- телефон: `+7 (913) 645-31-18`
- email: `balovatskaya@mail.ru`

После импорта старой базы проверь настройки в админке.

## Админка

Основные рабочие разделы: котята, помёты, слайды и отзывы. Производители нужны для выбора родителей помёта, а раздел «Контакты» — для телефона, email и ссылки MAX. ЧПУ, legacy ID, SEO-поля и числовой приоритет пользователю не показываются: адреса создаются автоматически, а слайды сортируются перетаскиванием.

## Полезные команды

Запустить сайт:

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Очистить кеши Laravel:

```bash
php artisan optimize:clear
```

Пересоздать MySQL-базу с нуля, удалив все текущие таблицы:

```bash
php artisan migrate:fresh
```

Пересоздать базу и сразу импортировать старый дамп:

```bash
php artisan migrate:fresh
php artisan site:import-dump "/полный/путь/до/marmelama_rf.sql" --fresh
```

Показать список маршрутов:

```bash
php artisan route:list
```

## Деплой на сервер

На сервере домен должен смотреть в папку `public`, а не в корень репозитория.

Первый деплой:

```bash
git clone git@github.com:nst0v/marmelama.git
cd marmelama
composer install --no-dev --optimize-autoloader
[ -f .env ] || cp .env.example .env
php artisan key:generate
```

В `.env` на сервере укажи боевые настройки MySQL:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://мармелама.рф

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=имя_боевой_базы
DB_USERNAME=пользователь_боевой_базы
DB_PASSWORD=пароль_боевой_базы
```

Затем выполни:

```bash
php artisan migrate --force
php artisan storage:link
php artisan make:filament-user
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Если нужно импортировать старый контент на сервере:

```bash
php artisan site:import-dump "/полный/путь/до/marmelama_rf.sql" --fresh --image-source="/полный/путь/до/old_site/file"
php artisan storage:link
```

Для обновления уже установленного сайта:

```bash
# Сначала сделай резервную копию базы штатными средствами хостинга или mysqldump.
git pull origin main
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Резервная копия обязательна для обновления, которое удаляет старые таблицы статей, комментариев и вопросов, а также неиспользуемые legacy-настройки и контентные блоки.

Laravel должен иметь права на запись в `storage` и `bootstrap/cache`. Типичная команда:

```bash
chmod -R ug+rw storage bootstrap/cache
```

## Защита формы от спама

Форма `/contacts` проверяет заявки на сервере до отправки почты. Основная защита включена сразу и не требует внешних сервисов:

- Существующее скрытое поле `website` отсекает простых ботов; CSRF и проверка обязательных полей сохранены.
- Ссылка вместе с явной рекламой казино или денежного выигрыша переводит заявку в карантин. Регистр, HTML-сущности и невидимые символы нормализуются. Английский текст, иностранные контакты, обычная ссылка или вопрос о скидке сами по себе не блокируются. Правила намеренно консервативны и не распознают все возможные рекламные тексты.
- Два подтверждённых шаблона без ссылок также отправляются в карантин: «Вопрос по теме: ваша услуга. Интересуют гарантии. Готов обсудить детали по телефону.» и «Нужен расчёт: условия сотрудничества. Важно уложиться в бюджет. Готов обсудить детали по телефону.». Сравнивается весь текст с учётом необязательного приветствия, регистра, пробелов, пунктуации и е/ё. Отдельные слова «гарантии», «бюджет», «сотрудничество» и отсутствие упоминания котёнка не являются причиной фильтрации. Дополнительные содержательные фразы не блокируются этим правилом. Отметка «В спам» сама по себе не создаёт новые правила для всех клиентов.
- В админке «Заявки» доступны вкладки «Заявки», «Спам» и «Все». У спама указана причина; почта не отправляется и цель Метрики `contact_request_sent` не создаётся. Текст сообщений экранируется, а ссылки в спаме не активны.
- Действие «Восстановить» возвращает заявку в статус «Новая» и отправляет ранее подавленное уведомление. Повторное восстановление не отправляет письмо заново. Действием «В спам» можно обработать уже полученные заявки; старые записи автоматически не переклассифицируются.
- Одинаковые обращения одного клиента по одному котёнку в течение 15 минут сохраняются и отправляются один раз, даже при повторной отправке с другого IP. Учитываются имя, нормализованный телефон, email, текст и выбранный котёнок. Другие клиенты и другие котята не объединяются. Повтор не засчитывается как новая конверсия.
- Лимиты — 5 запросов в минуту и 20 в час с одного IP, включая ошибочные попытки и повторы. При превышении сайт отвечает HTTP 429 с `Retry-After`, показывает время ожидания и сохраняет поля для возврата к форме.

Лимиты и интервал повторов задаются в `config/contact.php`. Для счётчиков и блокировок нужен постоянный кеш; стандартный `CACHE_STORE=database` подходит. Если приложение работает на нескольких серверах, они должны использовать одну базу кеша/блокировок или общий Redis. `array` и `null` для рабочего сайта не подходят. Если перед Laravel стоит reverse proxy, настройте доверенные адреса именно этого прокси, чтобы `$request->ip()` возвращал адрес посетителя; произвольным `X-Forwarded-For` доверять нельзя.

При обновлении сначала примените новую миграцию и пересоберите кеши по инструкции развёртывания выше. Миграция добавляет причины карантина и индекс для поиска повторов, не удаляя существующие заявки. Уже отправленные письма остаются в почтовом ящике; кнопки модерации управляют заявками на сайте.

Статус письма «Ошибка отправки» означает, что заявку нужно проверить в админке. При аварийном завершении процесса статус может остаться «Отправляется» — прежде чем повторять отправку, проверьте доставку в почте. Автоматического повтора таких писем нет, чтобы не создавать дубли.

### Необязательная Yandex SmartCaptcha

Если спам продолжится, создайте капчу в Yandex Cloud, добавьте публичный домен сайта в разрешённые и заполните `.env`:

```env
SMARTCAPTCHA_ENABLED=true
SMARTCAPTCHA_SITE_KEY=your_client_key
SMARTCAPTCHA_SECRET_KEY=your_server_key
```

Затем выполните `php artisan config:cache`. До получения ключей оставьте `SMARTCAPTCHA_ENABLED=false`: фильтр содержания, карантин, лимиты и защита от повторов работают независимо от капчи. Для отключения капчи верните `false` и обновите кеш конфигурации.

`APP_URL` должен содержать канонический публичный адрес сайта; варианты с `www` и без него должны перенаправлять посетителя на этот адрес. Сервер сверяет домен из ответа SmartCaptcha с `APP_URL`, в том числе для кириллического домена. При включённой капче отсутствие ключей, неверный/просроченный токен, другой домен или недоступность API не пропускают заявку; посетитель увидит объяснение, а заполненные поля сохранятся. Секретный ключ не выводится на страницу, токен проверки не сохраняется в старых данных формы.

Проверка соответствует [серверному API SmartCaptcha](https://yandex.cloud/ru/docs/smartcaptcha/concepts/validation); форма обрабатывает истечение токена через [события виджета](https://yandex.cloud/ru/docs/smartcaptcha/concepts/widget-methods). Автотесты используют имитацию HTTP и почты, без обращений к внешним сервисам.

## Проверка перед коммитом

Перед коммитом желательно прогонять:

```bash
composer validate --no-check-publish
php artisan test
php artisan route:list
```

Дополнительно можно проверить синтаксис PHP:

```bash
find app routes config database tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

## Частые проблемы

Если ошибка `could not find driver`, установи PHP-расширение `pdo_mysql`.

Если Laravel не может подключиться к базе, проверь значения `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` и `DB_PASSWORD` в `.env`, затем выполни:

```bash
php artisan optimize:clear
```

Если ошибка `No application encryption key has been specified`, выполни:

```bash
php artisan key:generate
```

Если картинки открываются с 404, выполни:

```bash
php artisan storage:link
```

## Что не коммитить

В git не должны попадать:

- `.env`
- пароли и доступы
- SQL-дампы
- `vendor/`
- `node_modules/`
- `old_site/`
- `public/storage`
- файлы из `storage/app/public`

Перед коммитом проверь статус:

```bash
git status --short
```

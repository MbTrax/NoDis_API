# NoDIS API

Backend для NoDIS, Discord-подобного приложения для общения с комнатами,
приглашениями, сообщениями, realtime-обновлениями, предпросмотром ссылок и
состоянием голосовых сессий. Проект построен как API-first Laravel-приложение и
рассчитан на использование отдельным веб- или мобильным клиентом.

## Возможности

- Аутентификация по токенам через Laravel Sanctum.
- Управление профилем и аккаунтом пользователя.
- CRUD для комнат с авторизацией владельцев и участников.
- Invite-токены для добавления авторизованных пользователей в комнаты.
- Сообщения в комнатах с realtime-событиями создания и удаления.
- Private- и presence-broadcasting через Laravel Reverb.
- Endpoint для выдачи LiveKit access token для голосовых комнат.
- Отслеживание голосовых участников через heartbeat, состояние микрофона и
  демонстрации экрана.
- Серверный предпросмотр ссылок с валидацией URL.
- Только JSON-ответы API и rate limits на уровне маршрутов.

## Технологии

- PHP 8.1+
- Laravel 10
- Laravel Sanctum
- Laravel Reverb
- LiveKit
- MySQL
- PHPUnit
- Vite

## Требования

- PHP 8.1 или новее
- Composer
- Node.js и npm
- MySQL
- LiveKit server или проект в LiveKit Cloud

## Быстрый старт

Установите зависимости:

```bash
composer install
npm install
```

Создайте файл окружения и ключ приложения:

```bash
cp .env.example .env
php artisan key:generate
```

Настройте `.env`:

```dotenv
APP_URL=http://localhost:8000
CORS_ALLOWED_ORIGINS=http://localhost:5173

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nodis
DB_USERNAME=root
DB_PASSWORD=

BROADCAST_CONNECTION=reverb
REVERB_APP_ID=local
REVERB_APP_KEY=local
REVERB_APP_SECRET=local
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_ALLOWED_ORIGINS=http://localhost:5173
REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080

LIVEKIT_URL=wss://your-livekit-host
LIVEKIT_API_KEY=your-api-key
LIVEKIT_API_SECRET=your-api-secret
LIVEKIT_TOKEN_TTL=3600
```

Запустите миграции и создайте symlink для публичного хранилища:

```bash
php artisan migrate
php artisan storage:link
```

Запустите HTTP API и Reverb server в отдельных терминалах:

```bash
php artisan serve
```

```bash
php artisan reverb:start
```

Для frontend assets, используемых Laravel views:

```bash
npm run dev
```

## Аутентификация API

Публичные endpoints:

| Method | Endpoint | Описание |
| --- | --- | --- |
| `POST` | `/api/register` | Создать пользователя и вернуть API-токен. |
| `POST` | `/api/login` | Авторизоваться и вернуть API-токен. |

Авторизованные запросы должны включать:

```http
Authorization: Bearer <token>
Accept: application/json
```

Endpoints профиля и аккаунта:

| Method | Endpoint | Описание |
| --- | --- | --- |
| `GET` | `/api/me` | Получить текущего пользователя. |
| `PATCH` | `/api/me` | Обновить публичные данные профиля. |
| `PATCH` | `/api/me/account` | Обновить учетные данные аккаунта. |
| `POST` | `/api/logout` | Отозвать текущий токен. |
| `POST` | `/api/logout-all` | Отозвать все токены пользователя. |

Endpoints пользователей:

| Method | Endpoint | Описание |
| --- | --- | --- |
| `GET` | `/api/users/search?q=alex` | Поиск пользователей. |
| `GET` | `/api/users/{user}` | Показать профиль пользователя. |

Endpoints комнат:

| Method | Endpoint | Описание |
| --- | --- | --- |
| `GET` | `/api/rooms` | Список комнат, доступных текущему пользователю. |
| `POST` | `/api/rooms` | Создать комнату. |
| `GET` | `/api/rooms/{room}` | Получить данные комнаты. |
| `PATCH` | `/api/rooms/{room}` | Обновить данные комнаты. |
| `DELETE` | `/api/rooms/{room}` | Удалить комнату. |
| `GET` | `/api/rooms/{room}/members` | Список участников комнаты. |

Endpoints приглашений:

| Method | Endpoint | Описание |
| --- | --- | --- |
| `POST` | `/api/rooms/{room}/invites` | Создать invite-токен. |
| `POST` | `/api/invites/{token}/accept` | Принять приглашение как авторизованный пользователь. |

Endpoints сообщений:

| Method | Endpoint | Описание |
| --- | --- | --- |
| `GET` | `/api/rooms/{room}/messages` | Список сообщений комнаты. |
| `POST` | `/api/rooms/{room}/messages` | Создать сообщение в комнате. |
| `DELETE` | `/api/rooms/{room}/messages/{message}` | Удалить сообщение. |

Endpoints голосовых сессий и LiveKit:

| Method | Endpoint | Описание |
| --- | --- | --- |
| `GET` | `/api/rooms/{room}/voice-participants` | Список активных голосовых участников. |
| `POST` | `/api/rooms/{room}/voice/join` | Подключиться к отслеживанию голосового состояния. |
| `POST` | `/api/rooms/{room}/voice/heartbeat` | Обновить голосовое присутствие и опциональное состояние. |
| `POST` | `/api/rooms/{room}/voice/leave` | Покинуть отслеживание голосового состояния. |
| `PATCH` | `/api/rooms/{room}/voice/state` | Обновить состояние микрофона или демонстрации экрана. |
| `GET` | `/api/rooms/{room}/livekit-token` | Выдать LiveKit access token. |
| `POST` | `/api/rooms/{room}/livekit-token` | Выдать LiveKit access token. |

Сервисные endpoints:

| Method | Endpoint | Описание |
| --- | --- | --- |
| `POST` | `/api/link-preview` | Получить metadata для URL. |

## Realtime

Broadcast-аутентификация доступна по адресу:

```http
POST /broadcasting/auth
```

Используйте тот же Sanctum bearer token, что и для REST API.

Доступные каналы:

| Channel | Тип | Доступ |
| --- | --- | --- |
| `private-room.{roomId}` | Private | Только участники комнаты. |
| `presence-room.{roomId}` | Presence | Только участники комнаты. |
| `presence-online` | Presence | Авторизованные пользователи. |

События комнаты:

- `.MessageCreated`
- `.MessageDeleted`
- `.RoomUpdated`
- `.RoomMemberJoined`
- `.RoomMemberRemoved`
- `.VoiceParticipantJoined`
- `.VoiceParticipantUpdated`
- `.VoiceParticipantLeft`

## Rate Limits

API использует Laravel rate limiters:

| Limiter | Лимит |
| --- | --- |
| `api` | 60 запросов в минуту |
| `auth` | 10 запросов в минуту |
| `invites` | 20 запросов в минуту |
| `media` | 30 запросов в минуту |
| `livekit` | 20 запросов в минуту |
| `link-preview` | 30 запросов в минуту |

## Тестирование

Запустите тесты:

```bash
php artisan test
```

При необходимости запустите проверку или форматирование кода через Laravel Pint:

```bash
./vendor/bin/pint
```

## Заметки по деплою

- Установите `APP_ENV=production` и `APP_DEBUG=false`.
- Используйте persistent queue driver, если будут добавлены async jobs.
- Оставьте `BROADCAST_CONNECTION=reverb`, если используете Laravel Reverb.
- Укажите в `REVERB_ALLOWED_ORIGINS` и `CORS_ALLOWED_ORIGINS` только доверенные
  frontend origins.
- Храните загруженные публичные файлы на persistent disk или object storage.
- Запускайте `php artisan migrate --force` во время деплоя.
- Запускайте `php artisan config:cache` и `php artisan route:cache` после
  изменения переменных окружения.

## Лицензия

Проект распространяется как open-source software под лицензией MIT.

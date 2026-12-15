# Лендинг психолога «Анна Ветрова» (Проект 1)

Одностраничный продающий сайт для клинического психолога: онлайн-консультации
при тревоге, панических атаках и выгорании. Чистый HTML/CSS/JS без фреймворков
и jQuery, заявки уходят в Telegram и на email.

## Стек

- HTML5 (семантическая вёрстка), CSS3 (Grid/Flexbox, custom properties), ES6+
- PHP 7.4+ для обработчика формы (Telegram Bot API + PHPMailer/SMTP)
- Self-hosted шрифты Cormorant Garamond + Manrope (woff2, сабсеты cyrillic/latin)
- Ноль внешних запросов: всё хостится на своём домене

## Структура проекта

```
01-psiholog-landing/
├── index.html          # единственная страница (все секции лендинга)
├── css/style.css       # стили (mobile-first, брейкпоинты 768/1024/1440)
├── js/main.js          # меню, reveal-анимации, валидация и отправка формы
├── fonts/              # self-hosted woff2 + fonts.css
├── img/                # оптимизированные webp + jpg-фолбэки
├── php/                # серверная часть
│   ├── send.php            # обработчик: Telegram + email, honeypot, валидация
│   └── config.example.php  # шаблон конфига (скопировать в config.php)
├── composer.json       # зависимости PHP (phpmailer/phpmailer)
├── favicon.svg, robots.txt, sitemap.xml
└── README.md, PORTFOLIO.md, CHECKLIST.md
```

## Локальный запуск

Без PHP (только смотреть, форма покажет «демо-режим»):

```bash
python3 -m http.server 8000
# откройте http://localhost:8000
```

С PHP (форма реально отправляет заявки):

```bash
php -S localhost:8000        # если установлен PHP
# либо OpenServer / XAMPP: папку проекта — в htdocs
```

## Настройка формы (пошагово)

### Telegram

1. Создайте бота: напишите [@BotFather](https://t.me/BotFather) → `/newbot` → сохраните токен `123456:ABC...`.
2. Узнайте свой chat_id: напишите [@userinfobot](https://t.me/userinfobot) — он ответит вашим Id.
3. **Напишите своему новому боту любое сообщение** — без этого Telegram запрещает боту писать первым.
4. `cp php/config.example.php php/config.php`, вставьте токен и chat_id.

### Email (SMTP)

1. `composer install` в корне проекта (поставит PHPMailer в `vendor/`).
2. В `php/config.php` заполните блок SMTP. Пример для Яндекс.Почты для домена:
   `smtp.yandex.ru`, порт 465, `ssl`, логин — полный адрес, пароль — **пароль приложения** (не основной!).
3. Без `vendor/` обработчик автоматически переключится на `mail()` — работает на большинстве шаред-хостингов, но письма чаще попадают в спам.

### Проверка

Отправьте тестовую заявку через форму. В Telegram придёт сообщение вида
«Новая заявка с сайта…», в `debug`-поле ответа видно, какие каналы сработали
(поле можно удалить в проде).

## Деплой (бесплатные варианты)

| Вариант | Что даёт | Ограничение |
| --- | --- | --- |
| GitHub Pages / Netlify | мгновенно, HTTPS, из репозитория | PHP не работает — форма покажет демо-режим |
| Share/beget/jino (шаред PHP-хостинг) | форма работает | от ~150 ₽/мес |
| InfinityFree | бесплатно + PHP | скорость ниже, реклама хостера |

Порядок деплоя на GitHub Pages:

1. `git init && git add -A && git commit -m "init"`, залить в репозиторий.
2. Settings → Pages → Source: main / root.
3. В `index.html`, `robots.txt`, `sitemap.xml` заменить `annavetrova.ru` на реальный домен.

## Замены перед продакшеном

- Домен `annavetrova.ru` → свой (canonical, OG, sitemap, robots).
- Контакты (телефон, Telegram, email) и цены — на реальные.
- Отзывы — заменить демонстрационные на настоящие (с согласиями).
- Фото `img/hero-portrait.*`, `img/about-office.*` — при желании на свои
  (сохранив имена файлов, ничего в коде менять не нужно).

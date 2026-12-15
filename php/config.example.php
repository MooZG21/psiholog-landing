<?php
/**
 * Шаблон конфигурации. Скопируйте этот файл в config.php
 * (cp config.example.php config.php) и подставьте свои значения.
 * config.php добавлен в .gitignore и не должен попадать в репозиторий.
 */

return [
    // --- Telegram ---
    // 1. Создайте бота у @BotFather, получите токен вида 123456:ABC-DEF...
    // 2. Узнайте свой chat_id у @userinfobot (или @getidsbot)
    // 3. Напишите боту первое сообщение (иначе он не сможет писать вам первым)
    'telegram_token'   => '1234567890:REPLACE_WITH_YOUR_TOKEN',
    'telegram_chat_id' => '123456789',

    // --- Email ---
    'email_to'   => 'hello@annavetrova.ru',   // куда приходят заявки
    'email_from' => 'site@annavetrova.ru',    // от кого (должен существовать на хостинге)

    // --- SMTP (для PHPMailer, вариант A) ---
    // У большинства хостингов есть почтовый ящик с SMTP-доступом.
    // Пример для Яндекс.Почты для домена:
    'smtp_host'     => 'smtp.yandex.ru',
    'smtp_port'     => 465,
    'smtp_secure'   => 'ssl',                 // 'ssl' или 'tls'
    'smtp_username' => 'site@annavetrova.ru', // логин = полный адрес
    'smtp_password' => 'REPLACE_WITH_APP_PASSWORD',
];

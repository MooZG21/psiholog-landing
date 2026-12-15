<?php
/**
 * Обработчик формы заявки.
 *
 * Что делает:
 *  1. Проверяет honeypot-поле (защита от ботов) и валидирует данные на сервере.
 *  2. Отправляет заявку в Telegram-бот (Bot API через cURL).
 *  3. Дублирует заявку на email:
 *     - через PHPMailer + SMTP, если рядом лежит vendor/autoload.php (composer install);
 *     - иначе — через mail() с корректными заголовками (базовый вариант).
 *  4. Отвечает JSON: {ok: true|false, message: '...'}.
 *
 * Настройка: скопируйте config.example.php в config.php и подставьте
 * свои значения. config.php не коммитится (см. .gitignore).
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Только POST — формы через GET не принимаем
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Метод не поддерживается']);
    exit;
}

$configFile = __DIR__ . '/config.php';
if (!file_exists($configFile)) {
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'message' => 'Обработчик не настроен: скопируйте config.example.php в config.php',
    ]);
    exit;
}

$config = require $configFile;

/* ---------- 1. Антиспам: honeypot ---------- */
// Поле "website" скрыто от людей через CSS; если оно заполнено — это бот
if (!empty($_POST['website'])) {
    echo json_encode(['ok' => true, 'message' => 'ok']); // боту не раскрываем правду
    exit;
}

/* ---------- 2. Валидация ---------- */
$name    = trim((string) ($_POST['name'] ?? ''));
$contact = trim((string) ($_POST['contact'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));

// strip_tags + ограничение длины — минимальная гигиена входящих данных
$name    = mb_substr(strip_tags($name), 0, 60);
$contact = mb_substr(strip_tags($contact), 0, 60);
$message = mb_substr(strip_tags($message), 0, 1000);

$isPhone    = (bool) preg_match('/^\+?[\d\s()\-]{10,18}$/u', $contact);
$isTelegram = (bool) preg_match('/^@[a-zA-Z0-9_]{3,32}$/', $contact);

if (mb_strlen($name) < 2) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Укажите имя']);
    exit;
}
if (!$isPhone && !$isTelegram) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Укажите телефон или @telegram']);
    exit;
}

/* ---------- 3. Отправка в Telegram ---------- */
/**
 * Отправляет сообщение в Telegram-чат через Bot API.
 * @return bool успех доставки
 */
function sendToTelegram(string $text, array $config): bool
{
    if (empty($config['telegram_token']) || empty($config['telegram_chat_id'])) {
        return false; // не настроено — считаем неуспехом, но не роняем страницу
    }

    $payload = [
        'chat_id'                  => $config['telegram_chat_id'],
        'text'                     => $text,
        'parse_mode'               => 'HTML',
        'disable_web_page_preview' => true,
    ];

    $ch = curl_init("https://api.telegram.org/bot{$config['telegram_token']}/sendMessage");
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $result = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return $status === 200 && is_string($result);
}

$telegramLine = $isTelegram ? "Контакт (TG): {$contact}" : "Телефон: {$contact}";
$escapedName  = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
$escapedMsg   = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

$tgText =
    "<b>Новая заявка с сайта</b>\n" .
    "Имя: {$escapedName}\n" .
    $telegramLine . "\n" .
    ($message !== '' ? "Запрос: {$escapedMsg}" : 'Запрос: не указан');

$telegramSent = sendToTelegram($tgText, $config);

/* ---------- 4. Дублирование на email ---------- */
$subject = 'Заявка с сайта — ' . $name;
$body = "Новая заявка с сайта\n\n" .
        "Имя: {$name}\n" .
        ($isTelegram ? "Контакт (Telegram): {$contact}" : "Телефон: {$contact}") . "\n" .
        ($message !== '' ? "Запрос: {$message}" : "Запрос: не указан") . "\n" .
        'Дата: ' . date('d.m.Y H:i');

$emailSent = false;

// Вариант A: PHPMailer + SMTP (рекомендуется — письма не попадают в спам)
// Подключаем composer-пакет, если он установлен рядом с папкой php/
$autoload = __DIR__ . '/../vendor/autoload.php';
if (file_exists($autoload)) {
    require $autoload;
}

if (file_exists($autoload) && class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
    $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mailer->isSMTP();
        $mailer->Host       = $config['smtp_host'];
        $mailer->SMTPAuth   = true;
        $mailer->Username   = $config['smtp_username'];
        $mailer->Password   = $config['smtp_password'];
        $mailer->SMTPSecure = $config['smtp_secure'] === 'ssl'
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mailer->Port       = $config['smtp_port'];
        $mailer->CharSet    = 'UTF-8';

        $mailer->setFrom($config['smtp_username'], 'Сайт Анны Ветровой');
        $mailer->addAddress($config['email_to']);
        $mailer->Subject = $subject;
        $mailer->Body    = $body;
        $emailSent = $mailer->send();
    } catch (\Throwable $e) {
        // Падение SMTP не должно ломать ответ клиенту — ниже есть фолбэк
        $emailSent = false;
    }
} else {
    // Вариант B: mail() с заголовками (работает на большинстве шаред-хостингов)
    $headers = implode("\r\n", [
        'From: ' . $config['email_from'],
        'Content-Type: text/plain; charset=UTF-8',
        'MIME-Version: 1.0',
    ]);
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $emailSent = @mail($config['email_to'], $encodedSubject, $body, $headers);
}

/* ---------- 5. Ответ ---------- */
if ($telegramSent || $emailSent) {
    echo json_encode([
        'ok'      => true,
        'message' => 'Заявка принята',
        // для отладки: какие каналы сработали (в проде можно убрать)
        'debug'   => ['telegram' => $telegramSent, 'email' => $emailSent],
    ]);
} else {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Не удалось отправить заявку']);
}

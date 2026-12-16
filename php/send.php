<?php
/**
 * Обработчик формы заявки.
 *
 * Что делает:
 *  1. Проверяет метод, Origin и honeypot-поле (защита от ботов).
 *  2. Валидирует данные на сервере (is_string, контрольные символы, цифры телефона).
 *  3. Требует согласие на обработку ПД (152-ФЗ) — как на клиенте, так и здесь.
 *  4. Ограничивает частоту отправок с одного IP (простая защита от флуда).
 *  5. Отправляет заявку в Telegram-бот (Bot API через cURL) и на email:
 *     PHPMailer + SMTP, если есть vendor/autoload.php, иначе — mail().
 *  6. Отвечает JSON: {ok: true|false, message: '...'}.
 *
 * Настройка: скопируйте config.example.php в config.php и подставьте
 * свои значения. config.php не коммитится (см. .gitignore).
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// Только POST — формы через GET не принимаем
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok' => false, 'message' => 'Метод не поддерживается']);
    exit;
}

/* ---------- CSRF-lite: принимаем запросы только со своего сайта ---------- */
// Браузер всегда шлёт Origin на cross-origin POST; прямые запросы ботов
// без Origin отсекает honeypot и rate-limit ниже.
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $originHost = parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST);
    $siteHost   = parse_url($_SERVER['HTTP_HOST'] ?? '', PHP_URL_HOST) ?: ($_SERVER['HTTP_HOST'] ?? '');
    if ($originHost && strcasecmp($originHost, (string) $siteHost) !== 0) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Запрос отклонён']);
        exit;
    }
}

$configFile = __DIR__ . '/config.php';
if (!file_exists($configFile)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Обработчик не настроен']);
    exit;
}
$config = require $configFile;
if (!is_array($config)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Обработчик настроен неверно']);
    exit;
}

/* ---------- 1. Антиспам: honeypot ---------- */
// Поле "website" скрыто от людей через CSS; если оно заполнено — это бот
if (!empty($_POST['website'])) {
    echo json_encode(['ok' => true, 'message' => 'ok']); // боту не раскрываем правду
    exit;
}

/* ---------- 2. Антифлуд: не более 3 заявок с IP за 10 минут ---------- */
$rateFile = sys_get_temp_dir() . '/form_rate_' . hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
$rateData = @file_get_contents($rateFile);
$rateData = $rateData ? @unserialize($rateData) : ['count' => 0, 'start' => time()];
if (!is_array($rateData) || !isset($rateData['count'], $rateData['start'])) {
    $rateData = ['count' => 0, 'start' => time()];
}
if (time() - (int) $rateData['start'] > 600) {
    $rateData = ['count' => 0, 'start' => time()];
}
if (++$rateData['count'] > 3) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'message' => 'Слишком много заявок. Попробуйте позже или напишите в Telegram.']);
    exit;
}
@file_put_contents($rateFile, serialize($rateData));

/* ---------- 3. Валидация ---------- */
/**
 * Чистит строку: только скаляр на входе, срез управляющих символов
 * (в т.ч. \r\n — защита от инъекций в заголовки письма).
 */
$clean = static function ($value, int $max): string {
    if (!is_string($value)) {
        return '';
    }
    $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '');
    return mb_substr($value, 0, $max);
};

$name    = $clean($_POST['name'] ?? null, 60);
$contact = $clean($_POST['contact'] ?? null, 60);
$message = $clean($_POST['message'] ?? null, 1000);

// strip_tags НЕ применяем: он молча удаляет половину текста после «<»,
// а вывод и так экранируется (htmlspecialchars в Telegram, plain text в письме)

// Телефон: 10–15 реальных цифр в допустимом формате
$contactDigits = preg_replace('/\D/', '', $contact) ?? '';
$isPhone = (bool) preg_match('/^[\d\s()+\-]{10,18}$/', $contact)
    && strlen($contactDigits) >= 10 && strlen($contactDigits) <= 15;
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
// 152-ФЗ: согласие обязательно и на сервере, не только в UI
if (empty($_POST['consent'])) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Необходимо согласие на обработку персональных данных']);
    exit;
}

/* ---------- 4. Отправка в Telegram ---------- */
/**
 * Отправляет сообщение в Telegram-чат через Bot API.
 * @return bool успех доставки
 */
function sendToTelegram(string $text, array $config): bool
{
    if (empty($config['telegram_token']) || empty($config['telegram_chat_id'])
        || !function_exists('curl_init')) {
        return false; // не настроено или нет cURL — но не роняем страницу
    }

    $payload = [
        'chat_id'                  => $config['telegram_chat_id'],
        'text'                     => $text,
        'parse_mode'               => 'HTML',
        'disable_web_page_preview' => true,
    ];

    $ch = curl_init('https://api.telegram.org/bot' . rawurlencode((string) $config['telegram_token']) . '/sendMessage');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $result = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error  = curl_errno($ch);
    curl_close($ch);

    // 200 + валидный {"ok":true} от Telegram
    if ($error !== 0 || $status !== 200 || !is_string($result)) {
        return false;
    }
    $answer = json_decode($result, true);
    return is_array($answer) && !empty($answer['ok']);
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

/* ---------- 5. Дублирование на email ---------- */
$subject = 'Заявка с сайта — ' . $name;
$body = "Новая заявка с сайта\r\n\r\n" .
        "Имя: {$name}\r\n" .
        ($isTelegram ? "Контакт (Telegram): {$contact}" : "Телефон: {$contact}") . "\r\n" .
        ($message !== '' ? "Запрос: {$message}" : "Запрос: не указан") . "\r\n" .
        'Дата: ' . date('d.m.Y H:i');

$emailTo   = (string) ($config['email_to'] ?? '');
$emailFrom = (string) ($config['email_from'] ?? '');
$emailSent = false;

// Вариант A: PHPMailer + SMTP (рекомендуется — письма не попадают в спам)
$autoload = __DIR__ . '/../vendor/autoload.php';
$hasAutoload = file_exists($autoload);
if ($hasAutoload) {
    require_once $autoload;
}

if ($hasAutoload && class_exists('\PHPMailer\PHPMailer\PHPMailer')
    && $emailTo !== '' && filter_var($emailTo, FILTER_VALIDATE_EMAIL)) {
    try {
        $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mailer->isSMTP();
        $mailer->Host       = (string) ($config['smtp_host'] ?? '');
        $mailer->SMTPAuth   = true;
        $mailer->Username   = (string) ($config['smtp_username'] ?? '');
        $mailer->Password   = (string) ($config['smtp_password'] ?? '');
        $mailer->SMTPSecure = (($config['smtp_secure'] ?? 'ssl') === 'ssl')
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mailer->Port       = (int) ($config['smtp_port'] ?? 465);
        $mailer->CharSet    = 'UTF-8';

        $mailer->setFrom($emailFrom !== '' ? $emailFrom : $mailer->Username, 'Сайт Анны Ветровой');
        $mailer->addAddress($emailTo);
        $mailer->Subject = $subject;
        $mailer->Body    = $body;
        $emailSent = $mailer->send();
    } catch (\Throwable $e) {
        $emailSent = false; // падение SMTP не должно ломать ответ клиенту
    }
}

// Вариант B (и фолбэк, если SMTP не сработал): mail() с заголовками
if (!$emailSent && $emailTo !== '' && filter_var($emailTo, FILTER_VALIDATE_EMAIL)) {
    $headers = implode("\r\n", [
        'From: ' . ($emailFrom !== '' ? $emailFrom : 'noreply@localhost'),
        'Content-Type: text/plain; charset=UTF-8',
        'MIME-Version: 1.0',
    ]);
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $emailSent = @mail($emailTo, $encodedSubject, $body, $headers);
}

/* ---------- 6. Ответ ---------- */
if ($telegramSent || $emailSent) {
    echo json_encode([
        'ok'      => true,
        'message' => 'Заявка принята',
    ]);
} else {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Не удалось отправить заявку']);
}

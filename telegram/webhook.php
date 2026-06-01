<?php

require_once dirname(__DIR__) . '/lib/expense_store.php';

header('Content-Type: application/json');

function telegramConfig(string $key): string
{
    $config = loadAppConfig();
    return (string) ($config[$key] ?? '');
}

function readTelegramUpdate(): array
{
    $rawBody = file_get_contents('php://input');
    $decoded = json_decode((string) $rawBody, true);

    return is_array($decoded) ? $decoded : [];
}

function telegramRequest(string $method, array $payload = []): array
{
    $token = telegramConfig('telegram_bot_token');
    if ($token === '') {
        throw new RuntimeException('Telegram bot token is missing.');
    }

    $url = 'https://api.telegram.org/bot' . $token . '/' . $method;
    $response = httpJsonRequest($url, $payload);

    if (!($response['ok'] ?? false)) {
        throw new RuntimeException('Telegram API request failed.');
    }

    return $response['result'] ?? [];
}

function sendTelegramMessage(int $chatId, string $text, ?array $replyMarkup = null): void
{
    $payload = [
        'chat_id' => $chatId,
        'text' => $text,
    ];

    if ($replyMarkup !== null) {
        $payload['reply_markup'] = $replyMarkup;
    }

    telegramRequest('sendMessage', $payload);
}

function httpJsonRequest(string $url, array $payload, array $headers = []): array
{
    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('Unable to initialize HTTP client.');
    }

    $requestHeaders = array_merge(['Content-Type: application/json'], $headers);

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $requestHeaders,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT => 60,
    ]);

    $body = curl_exec($curl);
    $httpCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    if ($body === false || $error !== '') {
        throw new RuntimeException('HTTP request failed: ' . $error);
    }

    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('HTTP response was not valid JSON.');
    }

    if ($httpCode >= 400) {
        throw new RuntimeException('HTTP request returned status ' . $httpCode . '.');
    }

    return $decoded;
}

function httpBinaryGet(string $url): string
{
    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('Unable to initialize binary download.');
    }

    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
    ]);

    $body = curl_exec($curl);
    $httpCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    if ($body === false || $error !== '') {
        throw new RuntimeException('Binary download failed: ' . $error);
    }

    if ($httpCode >= 400) {
        throw new RuntimeException('Binary download returned status ' . $httpCode . '.');
    }

    return $body;
}

function detectMimeType(string $binary): string
{
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->buffer($binary);

    return is_string($mimeType) && $mimeType !== '' ? $mimeType : 'image/jpeg';
}

function extractExpenseFromReceipt(string $imageBinary): array
{
    $apiKey = telegramConfig('openai_api_key');
    if ($apiKey === '') {
        throw new RuntimeException('OpenAI API key is missing.');
    }

    $currentDate = date('Y-m-d');
    $mimeType = detectMimeType($imageBinary);
    $base64Image = base64_encode($imageBinary);

    $payload = [
        'model' => telegramConfig('openai_model') ?: 'gpt-4.1-mini',
        'response_format' => [
            'type' => 'json_schema',
            'json_schema' => [
                'name' => 'receipt_expense',
                'strict' => true,
                'schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'properties' => [
                        'desc' => ['type' => 'string'],
                        'amount' => ['type' => 'number'],
                        'category' => [
                            'type' => 'string',
                            'enum' => allowedCategories(),
                        ],
                        'date' => [
                            'type' => 'string',
                            'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
                        ],
                    ],
                    'required' => ['desc', 'amount', 'category', 'date'],
                ],
            ],
        ],
        'messages' => [
            [
                'role' => 'system',
                'content' => 'Extract exactly one expense record from a receipt image. Use only these categories: Food, Rent, Utilities, Entertainment, Transport, Other. Return the purchase date as YYYY-MM-DD. If the receipt date is unreadable, use ' . $currentDate . '. Keep the description short and specific.',
            ],
            [
                'role' => 'user',
                'content' => [
                    [
                        'type' => 'text',
                        'text' => 'Read this receipt image and extract one expense item.',
                    ],
                    [
                        'type' => 'image_url',
                        'image_url' => [
                            'url' => 'data:' . $mimeType . ';base64,' . $base64Image,
                        ],
                    ],
                ],
            ],
        ],
    ];

    $response = httpJsonRequest(
        'https://api.openai.com/v1/chat/completions',
        $payload,
        ['Authorization: Bearer ' . $apiKey]
    );

    $content = $response['choices'][0]['message']['content'] ?? '';
    $decoded = json_decode((string) $content, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('OpenAI did not return valid structured JSON.');
    }

    return $decoded;
}

function validateTelegramSecret(): void
{
    $expectedSecret = telegramConfig('telegram_webhook_secret');
    if ($expectedSecret === '') {
        return;
    }

    $headerSecret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
    if (!is_string($headerSecret) || !hash_equals($expectedSecret, $headerSecret)) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized'], JSON_UNESCAPED_SLASHES);
        exit;
    }
}

try {
    validateTelegramSecret();

    $update = readTelegramUpdate();
    $message = $update['message'] ?? $update['edited_message'] ?? [];
    $chatId = (int) ($message['chat']['id'] ?? 0);
    $text = trim((string) ($message['text'] ?? ''));
    $photos = $message['photo'] ?? [];

    if ($chatId <= 0) {
        echo json_encode(['ok' => true], JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($text === '/start') {
        sendTelegramMessage(
            $chatId,
            'Welcome to CekalPadu SpendWise. Send a receipt photo and I will extract the expense details and add the record to your dashboard.'
        );
        echo json_encode(['ok' => true], JSON_UNESCAPED_SLASHES);
        exit;
    }

    if (!is_array($photos) || $photos === []) {
        sendTelegramMessage($chatId, 'Send a receipt photo and I will add it to your expenses dashboard.');
        echo json_encode(['ok' => true], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $photo = end($photos);
    $fileId = (string) ($photo['file_id'] ?? '');
    if ($fileId === '') {
        throw new RuntimeException('Telegram photo payload was missing file id.');
    }

    $file = telegramRequest('getFile', ['file_id' => $fileId]);
    $filePath = (string) ($file['file_path'] ?? '');
    if ($filePath === '') {
        throw new RuntimeException('Telegram did not return a file path.');
    }

    $imageBinary = httpBinaryGet('https://api.telegram.org/file/bot' . telegramConfig('telegram_bot_token') . '/' . $filePath);
    $extractedExpense = extractExpenseFromReceipt($imageBinary);
    $expense = addExpense(array_merge($extractedExpense, ['source' => 'telegram']));

    sendTelegramMessage(
        $chatId,
        'Added expense: ' . $expense['desc'] . ' | RM' . number_format((float) $expense['amount'], 2) . ' | ' . $expense['category'] . ' | ' . $expense['date'],
        [
            'inline_keyboard' => [
                [
                    [
                        'text' => 'View Dashboard',
                        'url' => 'https://aiexpenses.cekalpadu.my/',
                    ],
                ],
            ],
        ]
    );

    echo json_encode(['ok' => true, 'expense' => $expense], JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    if (!empty($chatId)) {
        try {
            sendTelegramMessage($chatId, 'I could not process that receipt: ' . $exception->getMessage());
        } catch (Throwable $ignored) {
        }
    }

    http_response_code(500);
    echo json_encode(['error' => $exception->getMessage()], JSON_UNESCAPED_SLASHES);
}

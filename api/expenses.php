<?php

require_once dirname(__DIR__) . '/lib/expense_store.php';

header('Content-Type: application/json');

function sendJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function readJsonBody(): array
{
    $rawBody = file_get_contents('php://input');
    if ($rawBody === false || trim($rawBody) === '') {
        return [];
    }

    $decoded = json_decode($rawBody, true);
    if (!is_array($decoded)) {
        sendJson(400, ['error' => 'Request body must be valid JSON.']);
    }

    return $decoded;
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        sendJson(200, ['expenses' => loadExpenses()]);
    }

    if ($method === 'POST') {
        $expense = addExpense(readJsonBody());
        sendJson(201, ['expense' => $expense]);
    }

    if ($method === 'DELETE') {
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            $payload = readJsonBody();
            $id = (int) ($payload['id'] ?? 0);
        }

        if ($id <= 0) {
            sendJson(400, ['error' => 'Expense id is required.']);
        }

        if (!deleteExpenseById($id)) {
            sendJson(404, ['error' => 'Expense not found.']);
        }

        sendJson(200, ['deleted' => true]);
    }

    sendJson(405, ['error' => 'Method not allowed.']);
} catch (InvalidArgumentException $exception) {
    sendJson(422, ['error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    sendJson(500, ['error' => 'Unexpected server error.']);
}

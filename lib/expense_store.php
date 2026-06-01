<?php

require_once __DIR__ . '/config.php';

function defaultExpenses(): array
{
    return [
        [
            'id' => 1,
            'desc' => 'Groceries Store',
            'amount' => 84.5,
            'category' => 'Food',
            'date' => '2026-05-28',
            'source' => 'seed',
        ],
        [
            'id' => 2,
            'desc' => 'Monthly Rent',
            'amount' => 1200.0,
            'category' => 'Rent',
            'date' => '2026-05-01',
            'source' => 'seed',
        ],
        [
            'id' => 3,
            'desc' => 'Electric Bill',
            'amount' => 112.3,
            'category' => 'Utilities',
            'date' => '2026-05-15',
            'source' => 'seed',
        ],
        [
            'id' => 4,
            'desc' => 'Movie Night',
            'amount' => 35.0,
            'category' => 'Entertainment',
            'date' => '2026-05-29',
            'source' => 'seed',
        ],
    ];
}

function allowedCategories(): array
{
    return ['Food', 'Rent', 'Utilities', 'Entertainment', 'Transport', 'Other'];
}

function ensureExpenseDataFile(): string
{
    $config = loadAppConfig();
    $dataFile = $config['data_file'];
    $dataDirectory = dirname($dataFile);

    if (!is_dir($dataDirectory)) {
        mkdir($dataDirectory, 0777, true);
    }

    if (!is_file($dataFile)) {
        file_put_contents($dataFile, json_encode(defaultExpenses(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    return $dataFile;
}

function loadExpenses(): array
{
    $dataFile = ensureExpenseDataFile();
    $decoded = json_decode((string) file_get_contents($dataFile), true);

    if (!is_array($decoded)) {
        $decoded = defaultExpenses();
        saveExpenses($decoded);
    }

    return $decoded;
}

function saveExpenses(array $expenses): void
{
    $dataFile = ensureExpenseDataFile();
    file_put_contents($dataFile, json_encode(array_values($expenses), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function normalizeExpenseInput(array $payload): array
{
    $description = trim((string) ($payload['desc'] ?? ''));
    if ($description === '') {
        throw new InvalidArgumentException('Description is required.');
    }

    $amount = (float) ($payload['amount'] ?? 0);
    if ($amount <= 0) {
        throw new InvalidArgumentException('Amount must be greater than zero.');
    }

    $category = (string) ($payload['category'] ?? 'Other');
    if (!in_array($category, allowedCategories(), true)) {
        $category = 'Other';
    }

    $date = (string) ($payload['date'] ?? date('Y-m-d'));
    $parsedDate = DateTime::createFromFormat('Y-m-d', $date);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
        $date = date('Y-m-d');
    }

    return [
        'id' => (int) floor(microtime(true) * 1000) + random_int(1, 999),
        'desc' => $description,
        'amount' => round($amount, 2),
        'category' => $category,
        'date' => $date,
        'source' => (string) ($payload['source'] ?? 'manual'),
    ];
}

function addExpense(array $payload): array
{
    $expenses = loadExpenses();
    $expense = normalizeExpenseInput($payload);
    $expenses[] = $expense;
    saveExpenses($expenses);

    return $expense;
}

function deleteExpenseById(int $id): bool
{
    $expenses = loadExpenses();
    $filtered = array_values(array_filter($expenses, static fn(array $expense): bool => (int) ($expense['id'] ?? 0) !== $id));

    if (count($filtered) === count($expenses)) {
        return false;
    }

    saveExpenses($filtered);
    return true;
}

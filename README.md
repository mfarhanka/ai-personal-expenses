# CekalPadu SpendWise

This project is a lightweight personal expense dashboard with a PHP backend, Telegram receipt ingestion, and OpenAI-powered receipt parsing.

## Features

- Browser dashboard for adding, listing, and deleting expenses.
- Shared JSON-backed storage so web and Telegram stay in sync.
- Telegram bot webhook that reads receipt photos and inserts expense records.
- OpenAI vision extraction for description, amount, category, and date.

## Setup

1. Copy `config.local.example.php` to `config.local.php`.
2. Fill in your Telegram bot token, webhook secret, and OpenAI API key.
3. Serve the project through Apache or PHP under HTTPS for Telegram webhook access.
4. Set your Telegram webhook to `https://YOUR-DOMAIN/ai-personal-expenses/telegram/webhook.php`.
5. When setting the webhook, send the same secret you configured in `telegram_webhook_secret` as `secret_token`.

Example webhook registration:

```bash
curl -X POST "https://api.telegram.org/bot<YOUR_TELEGRAM_BOT_TOKEN>/setWebhook" \
  -H "Content-Type: application/json" \
  -d '{"url":"https://YOUR-DOMAIN/ai-personal-expenses/telegram/webhook.php","secret_token":"YOUR_TELEGRAM_WEBHOOK_SECRET"}'
```

## How It Works

- The dashboard reads and writes expenses through `api/expenses.php`.
- Expense data is stored in `data/expenses.json`.
- The Telegram webhook downloads the receipt image from Telegram, sends it to OpenAI, and saves the extracted record.

## Notes

- The first run creates `data/expenses.json` automatically with sample records.
- The dashboard keeps using `RM` as the display currency.
- Telegram requires a public HTTPS endpoint for webhook delivery.

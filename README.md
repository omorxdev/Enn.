# OMOR EIIN Telegram Bot (PHP)

Advanced Telegram bot built around the supplied `eiin (1).php` API logic. It queries the same two EMIS endpoints: head information (`GET`) and employee list (`PUT`, page 0 / size 1000), and reconstructs employee image URLs. It does **not** assume institution fields that the source API does not return.

## Features
- EIIN lookup by plain number or `/search EIIN`
- Head information and employee records in Telegram
- Up to three available profile images per lookup (Telegram photo URL)
- `/export EIIN` sends the combined API response as JSON
- `/history` per-user search history
- SQLite user registry, ban/unban and admin promotion/demotion
- Web admin dashboard: user management, search history and usage statistics
- Telegram admin commands: `/admin`, `/adminhelp`, `/users`, `/ban ID`, `/unban ID`, `/promote ID`, `/demote ID`
- TLS certificate verification enabled for EMIS requests

## Requirements
- PHP 8.1+ (8.2 recommended)
- PHP extensions: `curl`, `pdo_sqlite`, `mbstring`, `json`
- A public HTTPS hosting domain with webhook support
- Telegram bot token from [@BotFather](https://t.me/BotFather)

## Deploy (shared hosting / cPanel)
1. Upload this folder to your hosting account. Set the web document root to the `public/` folder. Keep `src/` and `storage/` outside public web access.
2. Configure environment variables from `.env.example` in your hosting control panel. Do not upload a real `.env` into a public folder. Set `BOT_TOKEN`, `ADMIN_IDS` (numeric Telegram IDs), `WEBHOOK_SECRET`, `ADMIN_PASSWORD`, and `APP_URL`.
3. Ensure `storage/` is writable by PHP (normally 750/770 depending on host). The SQLite database is created automatically.
4. Run `php setup-webhook.php` from the project root (CLI). Alternatively call Telegram `setWebhook` with `https://YOUR_DOMAIN/webhook.php` and the same secret token.
5. Open `https://YOUR_DOMAIN/admin.php` and sign in with `ADMIN_PASSWORD`.
6. Message `/start` to your bot.

If your host cannot set environment variables, use its private environment/config facility. Do not hardcode the bot token into a publicly accessible PHP file.

## Webhook security
Telegram webhook requests are checked against `X-Telegram-Bot-Api-Secret-Token`. Set a long random `WEBHOOK_SECRET` and use the same value when registering the webhook. Serve only over HTTPS. Keep the admin password long and unique.

## Commands
| Command | Description |
|---|---|
| `/start`, `/help` | Instructions and menu |
| `/search 104532` | Search an EIIN |
| `104532` | Search an EIIN directly |
| `/history` | Your recent searches |
| `/export 104532` | Download combined API response as JSON |
| `/admin` | Admin statistics |
| `/adminhelp` | Admin command list |
| `/users` | List latest users |
| `/ban 123456` / `/unban 123456` | Block / restore a user |
| `/promote 123456` / `/demote 123456` | Grant / remove bot admin |

## Notes and limitations
- The supplied API response contains head and employee data, but it does not guarantee institution name/address fields. The bot displays available fields rather than fabricating them.
- The source API request uses a maximum page size of 1000. If the upstream service paginates beyond that, this version only retrieves the first page.
- EMIS API availability, response schema, access policy and image URLs are controlled by the upstream service and may change. No API uptime is guaranteed.
- Use the data only for legitimate education-directory purposes. Do not bulk-harvest, redistribute sensitive personal information, or publish employee records/images without a lawful basis and appropriate authorization. Restrict access if needed.
- The bot does not collect Telegram passwords or account credentials.
- `/export` creates a temporary JSON file and removes it after sending. Search logs retain Telegram ID, EIIN, status, count and timestamp; deployers should set an appropriate retention policy.

## Local syntax check
Run `find . -name '*.php' -print0 | xargs -0 -n1 php -l`.

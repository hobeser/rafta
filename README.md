# Rafta

Free stock and till software for small shops with one or more branches. In English, Turkish, German, Spanish and French. [Türkçe anlatım](README.tr.md)

[![tests](https://github.com/hobeser/rafta/actions/workflows/tests.yml/badge.svg)](https://github.com/hobeser/rafta/actions/workflows/tests.yml)

![Till](docs/till-en.png)

- Products with barcode, category, price, cost and a low-stock level
- Separate stock for every branch or warehouse, with a full history of each change
- Till that works with a barcode scanner; cash, card or split payment; change due; discounts; voids and returns of single items
- Transfers between branches, approved by an admin
- Daily and date-range reports, CSV import and export
- English, Turkish, German, Spanish and French, each with its own number format
- Admin and staff accounts. Staff see only their own branch's sales and never see costs

## Try it

You need PHP 8.1 or newer with the `pdo_sqlite` and `mbstring` extensions. There is nothing else to install.

```
git clone https://github.com/hobeser/rafta.git
cd rafta
php rafta.php
```

No git? [Download the ZIP](https://github.com/hobeser/rafta/archive/refs/heads/main.zip), unpack it and run the last command inside the folder.

Open http://127.0.0.1:8000, create your store, then import `examples/products.csv` from the Products page.

**Try a ready-to-use demo in one command:**

```
php rafta.php demo
```

The demo starts a fresh, separate sample shop with eight fictional products, two branches, sales and transfers. Copy the generated demo login details from the terminal and open the displayed local URL. No existing shop data or login session is touched. Stop with Ctrl+C. Each demo launch is fresh; use `php rafta.php` for a real local shop. If port 8000 is in use, add `--port=8080`. PHP must already be installed and available in your terminal; this launcher never downloads or installs anything. It listens only on your own computer, not the network.

## Put it on a server

1. Upload the files and point the web root at `public/`.
2. Make `data/` writable by the web server.
3. Open the site over HTTPS. Setup asks for a code, which is in `data/setup-code.txt`.

On Apache hosting where you cannot change the web root, the included `.htaccess` files are meant to send visitors to `public/` and block the other folders. Check this yourself: opening `/data/rafta.sqlite` must **not** download a file. On nginx those files do nothing, so the web root must be `public/`.

## Backup and recovery

Sign in as an administrator, open Settings and select **Download backup**. Rafta creates a consistent SQLite snapshot of all committed data, including sales made since the last checkpoint, while the shop remains online. The file includes account information and password hashes; keep it private, ideally in encrypted storage. Do not upload it to public repositories.

To recover, stop the application, preserve the entire current data directory as a safety copy, and put the downloaded backup in a fresh writable data directory as `rafta.sqlite` (or at your configured `RAFTA_DB` location). Do not carry over old WAL or SHM sidecar files. Restart and check the results before resuming sales. If possible, test recovery in a separate instance first.

## Limits

- Receipts are for information only. Rafta is not a fiscal cash register and does not issue invoices.
- The VAT breakdown is for information, and prices always include VAT. Quantities are whole numbers.
- Uses SQLite, which suits a small shop. It is not built for many busy branches at once.

## Development

`php tests/run.php` checks the business rules. To add a language, copy `lang/en.php`, translate it, and add it to `LANGS` and `NUMBERS` in `src/core.php`. The tests check that nothing is missing. Corrections to the translations are welcome too. Contributions are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md).

Changes in each version are in [CHANGELOG.md](CHANGELOG.md).

MIT licence. The bundled Archivo font is under the SIL Open Font License (`public/assets/fonts/OFL.txt`).

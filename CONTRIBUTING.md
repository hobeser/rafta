# Contributing

Issues and pull requests are welcome in English or Turkish.

1. Fork the repository and create a branch.
2. Start it with `php -S 127.0.0.1:8000 -t public` and import `examples/products.csv`.
3. Make your change. Add a check to `tests/run.php` if it touches stock, money or permissions.
4. Run `php tests/run.php`, then open a pull request that says what changed and why.

## How the code is laid out

| Path | What it holds |
| --- | --- |
| `public/index.php` | Every page and form, one `case` each |
| `src/stock.php` | Business rules: sales, transfers, counts, import, reports |
| `src/web.php` | Sign-in, permissions, page helpers |
| `src/core.php` | Database, languages, money |
| `views/`, `lang/` | Screens and texts |
| `schema.sql` | Tables |

## House rules

- Change stock only through `move_stock()`, so the history always adds up.
- Keep money in whole minor units (kuruş, cents). No floats.
- Prices, totals and permissions are decided on the server.
- Escape output with `h()` or `te()`, and pass values to SQL as parameters.
- Every text goes into every file in `lang/`. If you don't speak a language, use the English text there and say so in the pull request.
- No build step and no runtime dependencies.

## Good places to start

VAT breakdown on receipts and reports, decimal quantities, a customer display, label printing, returns of single items, more languages.

---

# Katkıda bulunma

Türkçe veya İngilizce bildirim ve katkı gönderebilirsin.

1. Depoyu çatalla (fork) ve bir dal aç.
2. `php -S 127.0.0.1:8000 -t public` ile başlat, `examples/urunler.csv` dosyasını yükle.
3. Değişikliğini yap. Stok, para veya yetkiyle ilgiliyse `tests/run.php` dosyasına bir denetim ekle.
4. `php tests/run.php` çalıştır, sonra neyi neden değiştirdiğini anlatan bir pull request aç.

Uyman gereken kurallar yukarıdaki "House rules" bölümünde. En önemlileri: stok yalnızca `move_stock()` ile değişir, para kuruş olarak tutulur, her metin `lang/` klasöründeki bütün dosyalara eklenir. Bilmediğin dile İngilizcesini yaz ve bunu pull request'te belirt.

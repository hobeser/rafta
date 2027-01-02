# Changelog / Sürüm notları

## Unreleased

- Fixed: downloading a database backup failed on a Mac when PHP uses the SQLite that comes with macOS

### Türkçe

- Düzeltildi: PHP, macOS ile gelen SQLite'ı kullanıyorsa Mac'te veritabanı yedeği indirilemiyordu

## 0.5.0

- **One-command local launch:** Run `php rafta.php` to start a shop on your computer, or `php rafta.php demo` to explore a ready-made sample shop. PHP 8.1+ with the required extensions must be installed.
- The demo includes eight fictional products, two branches, example sales and transfers. Each launch uses its own database, generated credentials and separate login sessions; your existing shop remains untouched.
- **Database backups:** Administrators can download a consistent SQLite snapshot from Settings while the shop stays online. Staff and anonymous visitors cannot download it. Keep backup files private.
- Added bilingual quick-start and recovery instructions, backup integrity tests, and demo tests on Linux and Windows.
- Existing shop databases do not require a new schema migration for these features. Back up before upgrading as usual.

### Türkçe

- **Tek komutla başlatma:** Gerçek yerel mağazan için `php rafta.php`, hazır örnek mağazayı denemek için `php rafta.php demo` komutunu kullan. Gerekli eklentileri açık PHP 8.1 veya üstü kurulu olmalı.
- Demo sekiz örnek ürün, iki şube, satış ve transfer içerir. Her açılışta ayrı veritabanı, oluşturulan kullanıcı bilgileri ve ayrı oturumlar kullanılır; mevcut mağazana dokunulmaz.
- **Veritabanı yedeği:** Yönetici mağazayı durdurmadan Ayarlar sayfasından tutarlı SQLite yedeğini indirebilir. Personel ve oturumsuz ziyaretçiler indiremez. Yedekleri gizli tut.
- Türkçe ve İngilizce başlangıç ve geri yükleme kılavuzları, yedek bütünlüğü testleri ve Windows/Linux demo testleri eklendi.
- Bu özellikler mevcut mağaza veritabanında yeni bir şema güncellemesi gerektirmez. Her zamanki gibi güncelleme öncesinde yedek al.

## 0.4.0

- Products can have a VAT rate. Receipts then show the VAT included at each rate, and reports show totals with and without VAT. Prices include VAT, and the VAT follows the discount and returns. The rate is copied at the time of sale, so changing it later does not change old sales.
- The product CSV has a new VAT column, and the import understands it
- Existing databases are updated the first time Rafta opens. Make a backup first. Older sales have no VAT rate and are listed separately in the reports.

### Türkçe

- Ürüne KDV oranı yazılabilir. Fişte her orandaki KDV, raporlarda KDV dahil ve hariç tutarlar görünür. Fiyatlara KDV dahildir; KDV, indirim ve iadeye göre hesaplanır. Oran satış anında kaydedilir, sonradan değiştirmek eski satışları değiştirmez.
- Ürün CSV dosyasına KDV sütunu eklendi, içe aktarma da bu sütunu tanır
- Kayıtlı veritabanı Rafta ilk açıldığında güncellenir. Önce yedek al. Eski satışların KDV oranı yoktur, raporlarda ayrı satırda görünür.

## 0.3.0

- Search ignores accents in every language: "cafe" finds "Café" and "pinata" finds "Piñata". Existing products are updated the first time Rafta opens.
- Products: searching for a barcode with capital letters now finds the product
- Admins can take back single items from a sale. The refund follows the discount, is paid in cash or by card, and counts in the reports on the day of the return. The sales CSV has a new last column for it.

### Türkçe

- Arama bütün dillerde aksanları yok sayar: "cafe" yazınca "Café" bulunur. Kayıtlı ürünler Rafta ilk açıldığında güncellenir.
- Ürünler: büyük harf içeren barkod aranınca ürün artık bulunur
- Yönetici, satıştan tek ürün iade alabilir. İade tutarı indirime göre hesaplanır, nakit veya kartla ödenir ve raporlarda iadenin yapıldığı güne yazılır. Satış CSV dosyasının sonuna bunun için yeni bir sütun eklendi.

## 0.2.0

- Till: type the cash you received to see the change due
- Reports: shortcuts for today, this week and this month
- Reports: the page now says when it lists only the latest 200 sales
- German, Spanish and French, with the number format of each language
- Rafta opens in the first language of your browser that it speaks
- The language list is now a menu
- CSV import understands the headings of every language. Files exported from Rafta in English or Turkish had headings that the import did not recognise.

### Türkçe

- Satış: alınan nakdi yazınca para üstü görünür
- Raporlar: bugün, bu hafta ve bu ay kısayolları
- Raporlar: yalnızca en yeni 200 satış listeleniyorsa sayfa bunu söyler
- Almanca, İspanyolca ve Fransızca; her dilin kendi sayı biçimiyle
- Rafta, tarayıcının dil sırasında tanıdığı ilk dille açılır
- Dil listesi artık bir menü
- CSV yükleme her dilin başlıklarını tanır. Rafta'dan Türkçe veya İngilizce indirilen dosyalarda yüklemenin tanımadığı başlıklar vardı.

## 0.1.0

First public version.

- Products, with separate stock for each branch and a history of every change
- Till with barcode scanner support, discounts, voids, and cash, card or split payment
- Transfers between branches, approved by an admin
- Daily and date-range reports, CSV import and export
- Admin and staff accounts
- Turkish and English

Known limits: no VAT breakdown, whole-number quantities only, and receipts are for information only.

### Türkçe

Herkese açık ilk sürüm.

- Ürünler, her şube için ayrı stok ve her değişikliğin kaydı
- Barkod okuyucuyla çalışan satış ekranı; indirim, iptal, nakit, kart veya bölünmüş ödeme
- Şubeler arasında yönetici onaylı transfer
- Günlük ve tarih aralıklı raporlar, CSV yükleme ve indirme
- Yönetici ve personel hesapları
- Türkçe ve İngilizce

Bilinen sınırlar: KDV dökümü yok, adetler tam sayı, fişler yalnızca bilgi amaçlı.

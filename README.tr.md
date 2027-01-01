# Rafta

Tek veya çok şubeli küçük mağazalar için ücretsiz stok ve satış programı. Türkçe, İngilizce, Almanca, İspanyolca ve Fransızca. [English](README.md)

[![tests](https://github.com/hobeser/rafta/actions/workflows/tests.yml/badge.svg)](https://github.com/hobeser/rafta/actions/workflows/tests.yml)

![Satış ekranı](docs/till-tr.png)

- Barkod, kategori, fiyat, maliyet ve kritik stok bilgisiyle ürünler
- Her şube ve depo için ayrı stok, her değişikliğin kaydı
- Barkod okuyucuyla çalışan satış ekranı; nakit, kart veya bölünmüş ödeme; para üstü; indirim; iptal ve tek ürün iadesi
- Şubeler arasında yönetici onaylı transfer
- Günlük ve tarih aralıklı raporlar, CSV yükleme ve indirme
- Türkçe, İngilizce, Almanca, İspanyolca ve Fransızca; her dilin kendi sayı biçimiyle
- Yönetici ve personel hesapları. Personel yalnızca kendi şubesinin satışlarını görür, maliyeti görmez

## Dene

`pdo_sqlite` ve `mbstring` eklentileri açık PHP 8.1 veya üstü gerekir. Başka kurulum yok.

```
git clone https://github.com/hobeser/rafta.git
cd rafta
php rafta.php
```

Git yoksa [ZIP olarak indir](https://github.com/hobeser/rafta/archive/refs/heads/main.zip), aç ve son komutu klasörün içinde çalıştır.

http://127.0.0.1:8000 adresini aç, mağazanı oluştur, sonra Ürünler sayfasından `examples/urunler.csv` dosyasını yükle.

**Tek komutla hazır demo:**

```
php rafta.php demo
```

Demo, sekiz örnek ürün, iki şube, satış ve transfer içeren ayrı ve yeni bir örnek mağaza açar. Terminalde oluşturulan kullanıcı bilgilerini kullanarak gösterilen yerel adrese giriş yap. Mevcut mağaza verilerine ve oturumuna dokunulmaz. Ctrl+C ile durdur. Her demo yeni başlar; gerçek yerel mağazan için `php rafta.php` komutunu kullan. 8000 portu doluysa `--port=8080` ekle. PHP önceden bilgisayarında bulunmalı ve terminalden çalıştırılabilir olmalı; bu başlatıcı hiçbir şey indirmez veya kurmaz. Yalnızca kendi bilgisayarında erişilebilir.

## Sunucuya kur

1. Dosyaları yükle, sitenin kök klasörünü `public/` yap.
2. `data/` klasörüne web sunucusunun yazabilmesini sağla.
3. Siteyi HTTPS ile aç. Kurulum bir kod ister, `data/setup-code.txt` dosyasında yazar.

Kök klasörü değiştiremediğin Apache hostinglerde, paketteki `.htaccess` dosyaları ziyaretçiyi `public/` klasörüne yönlendirmek ve diğer klasörleri kapatmak içindir. Mutlaka kendin dene: `/data/rafta.sqlite` adresi dosya **indirmemeli**. nginx'te bu dosyalar çalışmaz, kök klasör `public/` olmalı.

## Yedekleme ve geri yükleme

Yönetici olarak giriş yap, Ayarlar sayfasından **Yedeği indir** seçeneğini kullan. Rafta, çalışmaya devam ederken tamamlanmış işlemlerin tutarlı SQLite kopyasını oluşturur. Dosyada hesap bilgileri ve parola özetleri de bulunur; gizli tut, mümkünse şifreli depolama kullan. Herkese açık depolara yükleme.

Geri yükleme için uygulamayı durdur, mevcut veri klasörünün tamamını güvenlik kopyası olarak sakla ve indirdiğin yedeği yeni yazılabilir veri klasörüne `rafta.sqlite` adıyla (veya yapılandırılmış `RAFTA_DB` konumuna) yerleştir. Eski WAL ve SHM dosyalarını yeni klasöre aktarma. Yeniden başlatıp satışa devam etmeden önce sonucu kontrol et. Mümkünse önce ayrı bir test ortamında dene.

## Sınırları

- Fişler bilgi amaçlıdır. Rafta yazarkasa değildir, fatura kesmez.
- KDV dökümü bilgi amaçlıdır, fiyatlara her zaman KDV dahildir. Adetler tam sayıdır.
- SQLite kullanır, küçük mağazaya uygundur. Aynı anda çok yoğun çalışan çok sayıda şube için tasarlanmadı.

## Geliştirme

`php tests/run.php` iş kurallarını denetler. Dil eklemek için `lang/en.php` dosyasını kopyalayıp çevir, `src/core.php` içindeki `LANGS` ve `NUMBERS` listelerine ekle. Eksik kalan metni testler yakalar. Çeviri düzeltmeleri de beklenir. Katkılar memnuniyetle karşılanır: [CONTRIBUTING.md](CONTRIBUTING.md) ve [SECURITY.md](SECURITY.md).

Sürümlerdeki değişiklikler [CHANGELOG.md](CHANGELOG.md) dosyasında.

MIT lisansı. Paketteki Archivo yazı tipi SIL Open Font License ile gelir (`public/assets/fonts/OFL.txt`).

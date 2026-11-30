# Bilet Satış Otomasyonu

Bu proje, PHP (frameworksüz) ve SQLite veritabanı kullanılarak geliştirilmiş basit bir otobüs bileti satış sistemidir. Sistem, kullanıcıların sefer aramasına, bilet almasına, firma yöneticilerinin sefer ve kupon yönetmesine, adminin ise tüm sistemi yönetmesine olanak tanır.
## Özellikler

* **Kullanıcılar:**
    * Kayıt olma (1000 TL hoş geldin bakiyesi ile)
    * Giriş yapma (Brute-force korumalı)
    * Sefer arama (Kalkış/Varış şehri, tarih; tarih şeridi, firma ve saat filtreleri, sıralama)
    * Koltuk seçerek bilet satın alma (Cüzdan bakiyesi ile)
    * İndirim kuponu kullanma
    * Satın alınan biletleri listeleme
    * PDF bilet indirme
    * Bilet iptali (Sefer saatinden 1 saat öncesine kadar, ücret iadeli)
    * Profil (Ad/Soyad, Şifre) güncelleme
    * Türkçe ve İngilizce (TR/EN) arayüz
* **Firma Yöneticileri (`firm_admin`):**
    * Kendi firmasına ait seferleri ekleme, listeleme, düzenleme, iptal etme (satılmış biletler yolcuların cüzdanına iade edilir)
    * Kendi firmasına ait kuponları oluşturma, yönetme (aktif/pasif, silme)
* **Site Yöneticisi (`admin`):**
    * Yeni firmalar ekleme, firmaları aktifleştirme/pasifleştirme
    * Kullanıcıları firma yöneticisi olarak atama/geri alma
    * Tüm kullanıcıları listeleme
    * Global (tüm firmalar için) veya firmaya özel kuponları yönetme

## Varsayılan Giriş Bilgileri
* SİSTEM ADMİNİ
* **E-posta:** `admin@gmail.com`
* **Şifre:** `123456789` 
*SİSTEMDE YÜKLÜ 2 ADET FİRMA ADMİNİ VAR
* `muhammedtemli@gmail.com` şifre:`123456789`
* `mehmetgursoy@gmail.com`  şifre:`123456789`


## Kullanılan Teknolojiler

* PHP 8.4 (Frameworksüz)
* Apache Web Sunucusu
* SQLite 3 (Veritabanı)
* Docker & Docker Compose
* HTML5 & CSS3
* JavaScript (Vanilla, minimal)
* [Dompdf](https://github.com/dompdf/dompdf) (PDF bilet oluşturma için - Composer ile yüklenir)

## Kurulum

```bash
composer install                      # Dompdf'i yükler (PDF bilet için)
php -S 127.0.0.1:8000 -t public       # http://127.0.0.1:8000
```

Docker ile:

```bash
docker compose up --build             # http://localhost:8080
```

XAMPP'ta `htdocs` için `AllowOverride All` ve `mod_rewrite` açık olmalıdır; aksi halde kod ve veritabanı dosyaları korunmaz.

Not: Depodaki örnek veritabanındaki seferlerin tarihi geçmiştir, bu yüzden ana sayfa boş görünür. Firma yöneticisi olarak girip yeni sefer ekleyebilirsiniz.

## Ortam Değişkenleri

| Değişken | Açıklama |
|----------|----------|
| `APP_ENV` | `dev` olursa hatalar ekranda gösterilir; varsayılan `prod`. |
| `BILET_DB` | SQLite dosyasının yolu (varsayılan: `var/bilet.sqlite`). |
| `BILET_LOG_DIR` | Güvenlik günlüklerinin yazıldığı klasör (varsayılan: `var/log`). |
| `APP_FORCE_HTTPS` | HTTPS'i sonlandıran bir proxy arkasında `1` yapılır; çerez `Secure` olur. |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Veritabanı boşsa ilk site yöneticisi bu bilgilerle oluşturulur. |

## Testleri Çalıştırma

```bash
php tests/security_test.php
```

Bu proje bir eğitim çalışmasıdır; herhangi bir güvenlik garantisi verilmez.

## English

A small bus ticket booking app built with plain PHP 8.4 (no framework) and SQLite. Passengers search trips, pick a seat, pay from a wallet (new accounts get 1000 TL), apply coupons, download a PDF ticket and cancel up to one hour before departure with a refund. Company admins add, edit, list and cancel their own trips (tickets sold are refunded to the passengers' wallets) and manage their coupons. The site admin manages companies, company admins, users and global coupons. The interface is available in Turkish and English, and the trip search has a date strip, company and time filters and sorting.

The trips in the bundled demo database are in the past, so the home page starts empty: log in as a company admin and add a trip.

Setup: run `composer install`, then `php -S 127.0.0.1:8000 -t public`, or use `docker compose up --build` and open http://localhost:8080. Configuration uses the `APP_ENV`, `BILET_DB`, `BILET_LOG_DIR`, `ADMIN_EMAIL` and `ADMIN_PASSWORD` environment variables. Run the tests with `php tests/security_test.php`. This is an educational project and makes no security guarantees.

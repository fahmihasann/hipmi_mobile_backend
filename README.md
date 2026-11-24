# Hipmi Mobile API

REST API backend untuk aplikasi Android "Hipmi Mobile". Dibangun dengan Laravel 12 dan Laravel Sanctum (personal access token). 

## Prasyarat

- PHP 8.2 atau lebih baru
- Composer
- MariaDB 10.4+ (XAMPP)
- Windows + PowerShell (perintah di bawah ditulis untuk PowerShell)

Cek versi:

```powershell
php -v
composer -V
```

## Setup lokal

1. Pasang dependency:

```powershell
composer install
```

2. Salin konfigurasi lingkungan, lalu buat application key:

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

3. Buat database development dan test (lewat phpMyAdmin atau klien MySQL):

```sql
CREATE DATABASE hipmi_mobile CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE hipmi_mobile_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

4. Sesuaikan `.env`:

```env
APP_NAME="Hipmi Mobile"
APP_URL=http://10.0.2.2:8000
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
APP_FALLBACK_LOCALE=en

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hipmi_mobile
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=sync
```

Catatan: driver `mysql` dipakai untuk MariaDB 10.4 di XAMPP.

5. Jalankan migration dan seeder:

```powershell
php artisan migrate --seed
```

6. Buat symlink storage untuk file publik (banner dan gambar produk):

```powershell
php artisan storage:link
```

Di Windows, symlink memerlukan terminal sebagai Administrator atau Developer Mode yang aktif.

## Setup SMTP Gmail (untuk OTP)

OTP dikirim lewat SMTP Gmail. Gmail menolak password akun biasa, jadi gunakan **App Password**:

1. Aktifkan **2-Step Verification** pada akun Google.
2. Buka <https://myaccount.google.com/apppasswords>.
3. Buat App Password baru (misalnya bernama "Hipmi Mobile"). Google menampilkan 16 karakter; salin tanpa spasi.
4. Isi `.env`:

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=alamat-email-anda@gmail.com
MAIL_PASSWORD="16-karakter-app-password"
MAIL_FROM_ADDRESS=alamat-email-anda@gmail.com
MAIL_FROM_NAME="${APP_NAME}"
```

Jangan pernah meng-commit `.env`. `.env.example` hanya berisi placeholder.

Jika belum ingin mengirim email sungguhan saat pengembangan:

```env
MAIL_MAILER=log
```

Dengan mode ini, isi email (termasuk kode OTP) tertulis di `storage/logs/laravel.log`.

## Konfigurasi `php.ini` (XAMPP)

Upload file dibatasi 5 MB per file, jadi batas PHP harus lebih besar dari itu. Buka `C:\xampp\php\php.ini`, ubah/nonaktifkan baris berikut:

```ini
file_uploads = On
upload_max_filesize = 10M
post_max_size = 12M
max_file_uploads = 20
```

Aktifkan juga ekstensi `gd` (dibutuhkan untuk pembuatan gambar pada test):

```ini
extension=gd
```

Setelah mengubah `php.ini`, restart Apache/PHP. Verifikasi:

```powershell
php -m | findstr gd
```

## Menjalankan server untuk emulator Android

Emulator Android Studio mengakses komputer host lewat `10.0.2.2`.

```powershell
php artisan serve --host=0.0.0.0 --port=8000
```

- Base URL Retrofit: `http://10.0.2.2:8000/api/` (diakhiri `/`).
- `APP_URL=http://10.0.2.2:8000` membentuk URL gambar `banner_url`, `image_url`, dan `document_url`.
- Untuk perangkat fisik, ganti `APP_URL` dengan IP LAN komputer (misalnya `http://192.168.1.10:8000`) dan izinkan port 8000 di Windows Firewall.
- Karena memakai HTTP, aplikasi Android perlu `android:usesCleartextTraffic="true"` di `AndroidManifest.xml` selama pengembangan.
- Cek koneksi: `GET http://10.0.2.2:8000/api/ping` mengembalikan envelope `{"success": true, "message": "pong", "data": {"time": "..."}}`.

## Perintah umum

```powershell
php artisan serve --host=0.0.0.0 --port=8000
php artisan migrate
php artisan db:seed
php artisan storage:link
php artisan route:list --path=api
php artisan test
vendor/bin/pint
```

Jangan menjalankan `migrate:fresh`, `migrate:refresh`, atau `db:wipe` pada database `hipmi_mobile`. Perintah tersebut hanya boleh dipakai dengan `--database=hipmi_mobile_test` pada database test.

## Pengujian dan format kode

```powershell
php artisan test
vendor/bin/pint
```

Test memakai database `hipmi_mobile_test` (lihat `phpunit.xml` dan `docs/08-testing.md`). Seeder dijalankan di dalam test, jadi database test tidak perlu diisi manual.

## Ringkasan endpoint

| Method | Path | Auth |
|---|---|---|
| GET | `/api/ping` | publik |
| POST | `/api/auth/register` | publik |
| POST | `/api/auth/otp/verify` | publik |
| POST | `/api/auth/otp/resend` | publik |
| POST | `/api/auth/login` | publik |
| POST | `/api/auth/forgot-password` | publik |
| POST | `/api/auth/forgot-password/verify` | publik |
| POST | `/api/auth/reset-password` | publik |
| POST | `/api/auth/logout` | token |
| GET | `/api/regions` | token |
| GET | `/api/categories` | token |
| GET | `/api/dashboard` | token |
| GET | `/api/profile` | token |
| PUT | `/api/profile` | token |
| GET | `/api/businesses` | token |
| POST | `/api/businesses` | token |
| GET | `/api/businesses/{business}` | token |
| POST | `/api/businesses/{business}` | token |
| DELETE | `/api/businesses/{business}` | token |
| GET | `/api/businesses/{business}/document` | token |
| POST | `/api/businesses/{business}/products` | token |
| POST | `/api/products/{product}` | token |
| DELETE | `/api/products/{product}` | token |
| GET | `/api/catalog` | token |
| GET | `/api/catalog/{business}` | token |

Endpoint bertanda token memerlukan header `Authorization: Bearer <token>` dan `Accept: application/json`. Kontrak lengkap tiap endpoint ada di [`docs/04-api-endpoints.md`](docs/04-api-endpoints.md).

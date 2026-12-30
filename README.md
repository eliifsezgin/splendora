this is a website we build with my teammates using php and mysql.

## Giriş kodu (iki adımlı doğrulama)

Panelde **Hesabım › Giriş Kodu** bölümünden açılır. Açıkken yönetici girişinde şifreden sonra e-postaya gelen 6 haneli kod istenir (10 dakika geçerli, 5 deneme). "Bu cihazı 30 gün hatırla" seçilirse o tarayıcıda 30 gün kod sorulmaz; şifre değişince hatırlanan cihazların hepsi unutulur.

E-posta gönderimi kapalıysa kod istenmez (kilitli kalmamanız için). E-posta ayarları bozulur ve kod gelmezse:
phpMyAdmin → `splendora_db` → `site_ayarlari` tablosunda `admin_iki_adim` satırının değerini `0` yapın; giriş yeniden yalnızca şifreyle olur.


## Kurulum (XAMPP)

1. Proje dosyalarını `C:\xampp\htdocs\splendora` klasörüne kopyalayın.
2. phpMyAdmin'de `splendora_db` adında, `utf8mb4_general_ci` karşılaştırmalı bir veritabanı oluşturun.
3. `splendora_db_kurulum.sql` dosyasını içe aktarın. `guncelleme_*.sql` dosyaları yalnızca eski kurulumlar içindir.
4. Mağazayı açın: `http://localhost/splendora/`

Veritabanı bağlantısı `baglan.php` dosyasındadır.

### Yönetici hesabı

Kurulum dosyasında yönetici hesabı yoktur. Şifrenizin özetini üretin:

```
php -r "echo password_hash('SIFRENIZ', PASSWORD_DEFAULT);"
```

Çıkan değerle phpMyAdmin'de şu sorguyu çalıştırın, sonra `login.php` sayfasından girin:

```sql
INSERT INTO yoneticiler (ad, soyad, email, telefon, sifre) VALUES ('Ad', 'Soyad', 'admin@example.com', '', 'URETILEN_OZET');
```

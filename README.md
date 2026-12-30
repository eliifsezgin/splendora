this is a website we build with my teammates using php and mysql.

## Giriş kodu (iki adımlı doğrulama)

Panelde **Hesabım › Giriş Kodu** bölümünden açılır. Açıkken yönetici girişinde şifreden sonra e-postaya gelen 6 haneli kod istenir (10 dakika geçerli, 5 deneme). "Bu cihazı 30 gün hatırla" seçilirse o tarayıcıda 30 gün kod sorulmaz; şifre değişince hatırlanan cihazların hepsi unutulur.

E-posta gönderimi kapalıysa kod istenmez (kilitli kalmamanız için). E-posta ayarları bozulur ve kod gelmezse:
phpMyAdmin → `splendora_db` → `site_ayarlari` tablosunda `admin_iki_adim` satırının değerini `0` yapın; giriş yeniden yalnızca şifreyle olur.

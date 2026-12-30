-- Splendora kurulum dosyası: tablolar ve örnek ürünler (yönetici hesabı hariç).

-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Anamakine: 127.0.0.1
-- Üretim Zamanı: 29 May 2026, 22:37:25
-- Sunucu sürümü: 10.4.32-MariaDB
-- PHP Sürümü: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Veritabanı: `splendora_db`
--

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `kategoriler`
--

CREATE TABLE `kategoriler` (
  `kategori_id` int(11) NOT NULL,
  `kategori_adi` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Tablo döküm verisi `kategoriler`
--

INSERT INTO `kategoriler` (`kategori_id`, `kategori_adi`) VALUES
(1, 'Yüzük'),
(2, 'Küpe'),
(3, 'Kolye'),
(4, 'Bileklik');

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `mesajlar`
--

CREATE TABLE `mesajlar` (
  `mesaj_id` int(11) NOT NULL AUTO_INCREMENT,
  `ad` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `konu` varchar(60) NOT NULL,
  `mesaj` text NOT NULL,
  `tarih` datetime NOT NULL DEFAULT current_timestamp(),
  `okundu` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`mesaj_id`),
  KEY `okundu` (`okundu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `musteriler`
--

CREATE TABLE `musteriler` (
  `musteri_id` int(11) NOT NULL,
  `ad` varchar(100) NOT NULL,
  `soyad` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `telefon` varchar(20) NOT NULL,
  `adres` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `siparisler`
--

CREATE TABLE `siparisler` (
  `siparis_id` int(11) NOT NULL,
  `musteri_id` int(11) NOT NULL,
  `siparis_tarihi` datetime NOT NULL DEFAULT current_timestamp(),
  `toplam_tutar` decimal(10,2) NOT NULL,
  `durum` varchar(20) NOT NULL DEFAULT 'Yeni',
  `odeme_yontemi` varchar(30) NOT NULL DEFAULT 'Kapıda Ödeme',
  `siparis_notu` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `siparis_detaylari`
--

CREATE TABLE `siparis_detaylari` (
  `detay_id` int(11) NOT NULL,
  `siparis_id` int(11) NOT NULL,
  `urun_id` int(11) NOT NULL,
  `adet` int(11) NOT NULL,
  `birim_fiyat` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `urunler`
--

CREATE TABLE `urunler` (
  `urun_id` int(11) NOT NULL,
  `urun_adi` varchar(100) NOT NULL,
  `fiyat` decimal(10,2) NOT NULL,
  `indirimli_fiyat` decimal(10,2) DEFAULT NULL,
  `stok` int(11) NOT NULL DEFAULT 1,
  `kategori_id` int(11) NOT NULL,
  `aciklama` text NOT NULL,
  `gorsel` varchar(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Tablo döküm verisi `urunler`
--

-- (Ürünler dosyanın sonunda ekleniyor.)

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `yoneticiler`
--

CREATE TABLE `yoneticiler` (
  `yonetici_id` int(11) NOT NULL,
  `ad` varchar(100) NOT NULL,
  `soyad` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `telefon` varchar(20) NOT NULL,
  `sifre` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Tablo döküm verisi `yoneticiler`
--

-- (Yönetici hesabı bu dosyada yok; README'deki adımla oluşturun.)

--
-- Dökümü yapılmış tablolar için indeksler
--

--
-- Tablo için indeksler `kategoriler`
--
ALTER TABLE `kategoriler`
  ADD PRIMARY KEY (`kategori_id`);

--
-- Tablo için indeksler `musteriler`
--
ALTER TABLE `musteriler`
  ADD PRIMARY KEY (`musteri_id`);

--
-- Tablo için indeksler `siparisler`
--
ALTER TABLE `siparisler`
  ADD PRIMARY KEY (`siparis_id`),
  ADD KEY `fk_musteri` (`musteri_id`);

--
-- Tablo için indeksler `siparis_detaylari`
--
ALTER TABLE `siparis_detaylari`
  ADD PRIMARY KEY (`detay_id`),
  ADD KEY `fk_siparis` (`siparis_id`),
  ADD KEY `fk_urun` (`urun_id`);

--
-- Tablo için indeksler `urunler`
--
ALTER TABLE `urunler`
  ADD PRIMARY KEY (`urun_id`),
  ADD KEY `fk_kategori` (`kategori_id`);

--
-- Tablo için indeksler `yoneticiler`
--
ALTER TABLE `yoneticiler`
  ADD PRIMARY KEY (`yonetici_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Dökümü yapılmış tablolar için AUTO_INCREMENT değeri
--

--
-- Tablo için AUTO_INCREMENT değeri `kategoriler`
--
ALTER TABLE `kategoriler`
  MODIFY `kategori_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Tablo için AUTO_INCREMENT değeri `musteriler`
--
ALTER TABLE `musteriler`
  MODIFY `musteri_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Tablo için AUTO_INCREMENT değeri `siparisler`
--
ALTER TABLE `siparisler`
  MODIFY `siparis_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Tablo için AUTO_INCREMENT değeri `siparis_detaylari`
--
ALTER TABLE `siparis_detaylari`
  MODIFY `detay_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Tablo için AUTO_INCREMENT değeri `urunler`
--
ALTER TABLE `urunler`
  MODIFY `urun_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- Tablo için AUTO_INCREMENT değeri `yoneticiler`
--
ALTER TABLE `yoneticiler`
  MODIFY `yonetici_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Dökümü yapılmış tablolar için kısıtlamalar
--

--
-- Tablo kısıtlamaları `siparisler`
--
ALTER TABLE `siparisler`
  ADD CONSTRAINT `fk_musteri` FOREIGN KEY (`musteri_id`) REFERENCES `musteriler` (`musteri_id`);

--
-- Tablo kısıtlamaları `siparis_detaylari`
--
ALTER TABLE `siparis_detaylari`
  ADD CONSTRAINT `fk_siparis` FOREIGN KEY (`siparis_id`) REFERENCES `siparisler` (`siparis_id`),
  ADD CONSTRAINT `fk_urun` FOREIGN KEY (`urun_id`) REFERENCES `urunler` (`urun_id`);

--
-- Tablo kısıtlamaları `urunler`
--
ALTER TABLE `urunler`
  ADD CONSTRAINT `fk_kategori` FOREIGN KEY (`kategori_id`) REFERENCES `kategoriler` (`kategori_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

-- ─── Güncelleme 4 (yorumlar, ek ürün görselleri, kuponlar) ───
-- Splendora — güncelleme 4: ürün yorumları, ek ürün görselleri, indirim kuponları
-- Bir kez çalıştırılır (tekrar çalıştırmak zararsızdır: IF NOT EXISTS).

-- 1) Ürün yorumları (admin onayından sonra yayınlanır)
CREATE TABLE IF NOT EXISTS `yorumlar` (
  `yorum_id` int(11) NOT NULL AUTO_INCREMENT,
  `urun_id` int(11) NOT NULL,
  `ad` varchar(60) NOT NULL,
  `puan` tinyint(1) NOT NULL,
  `yorum` text NOT NULL,
  `tarih` datetime NOT NULL DEFAULT current_timestamp(),
  `onayli` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`yorum_id`),
  KEY `urun_onay` (`urun_id`, `onayli`),
  CONSTRAINT `yorumlar_urun_fk` FOREIGN KEY (`urun_id`) REFERENCES `urunler` (`urun_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2) Ürünlerin ek fotoğrafları (ana görsel urunler.gorsel'de kalır)
CREATE TABLE IF NOT EXISTS `urun_gorselleri` (
  `gorsel_id` int(11) NOT NULL AUTO_INCREMENT,
  `urun_id` int(11) NOT NULL,
  `gorsel` varchar(255) NOT NULL,
  `sira` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`gorsel_id`),
  KEY `urun_sira` (`urun_id`, `sira`),
  CONSTRAINT `urun_gorselleri_urun_fk` FOREIGN KEY (`urun_id`) REFERENCES `urunler` (`urun_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3) İndirim kuponları
CREATE TABLE IF NOT EXISTS `kuponlar` (
  `kupon_id` int(11) NOT NULL AUTO_INCREMENT,
  `kod` varchar(30) NOT NULL,
  `tur` varchar(10) NOT NULL DEFAULT 'yuzde',          -- 'yuzde' veya 'tutar'
  `deger` decimal(10,2) NOT NULL,
  `min_tutar` decimal(10,2) NOT NULL DEFAULT 0,
  `kullanim_limiti` int(11) DEFAULT NULL,              -- NULL: sınırsız
  `kullanim_sayisi` int(11) NOT NULL DEFAULT 0,
  `bitis_tarihi` date DEFAULT NULL,                    -- NULL: süresiz (bu tarih dahil geçerli)
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `olusturma` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`kupon_id`),
  UNIQUE KEY `kod` (`kod`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Siparişte kullanılan kupon ve indirim (toplam_tutar indirim düşülmüş tutardır)
ALTER TABLE `siparisler`
  ADD COLUMN IF NOT EXISTS `kupon_kodu` varchar(30) DEFAULT NULL AFTER `siparis_notu`,
  ADD COLUMN IF NOT EXISTS `indirim_tutari` decimal(10,2) NOT NULL DEFAULT 0 AFTER `kupon_kodu`;

-- Splendora — güncelleme 5: ürün seçenekleri (yüzük ölçüsü, zincir uzunluğu vb.) ve seçenek başına stok
-- Bir kez çalıştırılır (tekrar çalıştırmak zararsızdır: IF NOT EXISTS).
--
-- Seçenekli bir üründe urunler.stok, seçeneklerin stoklarının toplamıdır (site bunu kendisi günceller).

-- 1) Ürünün seçenek türü (NULL: seçenek yok). Örn. 'Yüzük ölçüsü', 'Zincir uzunluğu'
ALTER TABLE `urunler`
  ADD COLUMN IF NOT EXISTS `secenek_turu` varchar(30) DEFAULT NULL AFTER `stok`;

-- 2) Seçenekler ve stokları
CREATE TABLE IF NOT EXISTS `urun_secenekleri` (
  `secenek_id` int(11) NOT NULL AUTO_INCREMENT,
  `urun_id` int(11) NOT NULL,
  `ad` varchar(30) NOT NULL,                 -- Örn. '52', '45 cm'
  `stok` int(11) NOT NULL DEFAULT 0,
  `sira` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`secenek_id`),
  UNIQUE KEY `urun_secenek_ad` (`urun_id`, `ad`),
  CONSTRAINT `urun_secenekleri_urun_fk` FOREIGN KEY (`urun_id`) REFERENCES `urunler` (`urun_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3) Siparişte seçilen seçenek (seçenek sonradan silinse de adı siparişte kalır)
ALTER TABLE `siparis_detaylari`
  ADD COLUMN IF NOT EXISTS `secenek_id` int(11) DEFAULT NULL AFTER `urun_id`,
  ADD COLUMN IF NOT EXISTS `secenek_adi` varchar(70) DEFAULT NULL AFTER `secenek_id`;

-- Splendora — güncelleme 6: ana sayfa kampanya alanı yönetim panelinden düzenlenir (kampanya.php)
-- Bir kez çalıştırılır (tekrar çalıştırmak zararsızdır: IF NOT EXISTS / INSERT IGNORE, mevcut değerlere dokunmaz).

CREATE TABLE IF NOT EXISTS `site_ayarlari` (
  `anahtar` varchar(100) NOT NULL,
  `deger` text NOT NULL,
  `etiket` varchar(150) NOT NULL COMMENT 'Admin panelinde gösterilecek Türkçe isim',
  `grup` varchar(50) NOT NULL DEFAULT 'genel',
  PRIMARY KEY (`anahtar`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `site_ayarlari` (`anahtar`, `deger`, `etiket`, `grup`) VALUES
  ('kampanya_aktif',      '1',                                       'Kampanya yayında',        'kampanya'),
  ('kampanya_ust',        'Sezon Sonu',                              'Üst yazı',                'kampanya'),
  ('kampanya_vurgu',      '%40',                                     'Vurgulu yazı',            'kampanya'),
  ('kampanya_baslik',     'İndirim',                                 'Başlık',                  'kampanya'),
  ('kampanya_aciklama',   'Seçili tasarımlarda sezon sonuna özel.',  'Açıklama',                'kampanya'),
  ('kampanya_buton_yazi', 'Koleksiyonu Keşfet',                      'Buton yazısı',            'kampanya'),
  ('kampanya_buton_link', 'otomatik',                                'Buton hedefi',            'kampanya'),
  ('kampanya_gorsel',     '',                                        'Kampanya fotoğrafı',      'kampanya'),
  ('kampanya_bitis',      '',                                        'Bitiş tarihi',            'kampanya');

-- Splendora — güncelleme 7: 360° ürün görüntüsü
-- Kareler uploads/360/<urun_id>/000.webp, 001.webp ... olarak saklanır; bu tablo yalnızca kaç kare olduğunu tutar.
-- Bir kez çalıştırılır (tekrar çalıştırmak zararsızdır: IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS `urun_360` (
  `urun_id` int(11) NOT NULL,
  `kare_sayisi` int(11) NOT NULL,
  `en` int(11) NOT NULL,
  `boy` int(11) NOT NULL,
  `surum` int(11) NOT NULL DEFAULT 0 COMMENT 'Önbellek kırıcı: her yüklemede değişir',
  `guncelleme` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`urun_id`),
  CONSTRAINT `urun_360_urun_fk` FOREIGN KEY (`urun_id`) REFERENCES `urunler` (`urun_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Splendora — güncelleme 8: müşteri hesapları (üyelik)
-- Bir kez çalıştırılır (tekrar çalıştırmak zararsızdır: IF NOT EXISTS).
-- Üye olmadan sipariş vermek yine mümkündür; üyenin siparişleri siparisler.uye_id ile hesabına bağlanır.

CREATE TABLE IF NOT EXISTS `uyeler` (
  `uye_id` int(11) NOT NULL AUTO_INCREMENT,
  `ad` varchar(100) NOT NULL,
  `soyad` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,              -- küçük harfle saklanır
  `telefon` varchar(20) NOT NULL DEFAULT '',
  `adres` text DEFAULT NULL,
  `sifre` varchar(255) NOT NULL,              -- password_hash()
  `kayit_tarihi` datetime NOT NULL DEFAULT current_timestamp(),
  `son_giris` datetime DEFAULT NULL,
  PRIMARY KEY (`uye_id`),
  UNIQUE KEY `uye_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `siparisler`
  ADD COLUMN IF NOT EXISTS `uye_id` int(11) DEFAULT NULL AFTER `musteri_id`,
  ADD INDEX IF NOT EXISTS `siparis_uye` (`uye_id`);

-- Splendora — güncelleme 9: ürün serisi (ör. "Sakura")
-- Aynı serideki ürünler ürün sayfasında "Setini Tamamla" olarak önerilir ve set indiriminde birlikte sayılır.
-- Bir kez çalıştırılır (tekrar çalıştırmak zararsızdır: IF NOT EXISTS).
ALTER TABLE `urunler`
  ADD COLUMN IF NOT EXISTS `seri` varchar(50) DEFAULT NULL AFTER `kategori_id`,
  ADD INDEX IF NOT EXISTS `urun_seri` (`seri`);

-- Splendora — güncelleme 10: set indirimi (aynı seriden birden fazla parça)
-- Bir kez çalıştırılır (tekrar çalıştırmak zararsızdır).
ALTER TABLE `siparisler`
  ADD COLUMN IF NOT EXISTS `set_indirimi` decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `indirim_tutari`;

INSERT IGNORE INTO `site_ayarlari` (`anahtar`, `deger`, `etiket`, `grup`) VALUES
  ('set_aktif', '1', 'Set indirimi açık', 'set'),
  ('set_iki_yuzde', '10', '2 parça indirimi (%)', 'set'),
  ('set_uc_yuzde', '15', '3+ parça indirimi (%)', 'set');

-- Splendora — güncelleme 11: "stok gelince haber ver" talepleri
-- secenek_id = 0: ürünün kendisi (seçeneksiz ya da tüm ürün tükenmiş). Bir e-posta aynı ürün/ölçü için bir kez kaydolur.
-- bildirildi: admin haber verdiğinde (ya da ileride otomatik e-postayla) doldurulur.
CREATE TABLE IF NOT EXISTS `stok_talepleri` (
  `talep_id` int(11) NOT NULL AUTO_INCREMENT,
  `urun_id` int(11) NOT NULL,
  `secenek_id` int(11) NOT NULL DEFAULT 0,
  `email` varchar(150) NOT NULL,
  `uye_id` int(11) DEFAULT NULL,
  `tarih` datetime NOT NULL DEFAULT current_timestamp(),
  `bildirildi` datetime DEFAULT NULL,
  PRIMARY KEY (`talep_id`),
  UNIQUE KEY `talep_tekil` (`urun_id`, `secenek_id`, `email`),
  CONSTRAINT `stok_talep_urun_fk` FOREIGN KEY (`urun_id`) REFERENCES `urunler` (`urun_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Splendora — güncelleme 12: hediye paketi ve hediye notu
-- hediye_ucreti: sipariş anındaki paket ücreti (toplam_tutar'a dahil). fiyatsiz: paketin içine fiyatlı fiş konmasın.
ALTER TABLE `siparisler`
  ADD COLUMN `hediye_paketi` tinyint(1) NOT NULL DEFAULT 0 AFTER `set_indirimi`,
  ADD COLUMN `hediye_ucreti` decimal(10,2) NOT NULL DEFAULT 0 AFTER `hediye_paketi`,
  ADD COLUMN `hediye_notu` varchar(250) DEFAULT NULL AFTER `hediye_ucreti`,
  ADD COLUMN `fiyatsiz` tinyint(1) NOT NULL DEFAULT 0 AFTER `hediye_notu`;

INSERT IGNORE INTO `site_ayarlari` (`anahtar`, `deger`, `etiket`, `grup`) VALUES
('hediye_aktif', '1', 'Hediye paketi seçeneği', 'hediye'),
('hediye_ucret', '0', 'Hediye paketi ücreti (TL)', 'hediye');

-- Splendora — güncelleme 13: ana sayfadaki Instagram galerisi (panelden yönetilir)
-- link: Instagram gönderisinin adresi (boşsa profil açılır). urun_id: fotoğraftaki ürün ("Ürünü gör").
CREATE TABLE IF NOT EXISTS `instagram_galeri` (
  `galeri_id` int(11) NOT NULL AUTO_INCREMENT,
  `gorsel` varchar(255) NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `aciklama` varchar(150) DEFAULT NULL,
  `urun_id` int(11) DEFAULT NULL,
  `sira` int(11) NOT NULL DEFAULT 0,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `tarih` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`galeri_id`),
  KEY `galeri_sira` (`aktif`, `sira`),
  CONSTRAINT `galeri_urun_fk` FOREIGN KEY (`urun_id`) REFERENCES `urunler` (`urun_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Splendora — güncelleme 14: kargo firması ve takip numarası
ALTER TABLE `siparisler`
  ADD COLUMN `kargo_firmasi` varchar(40) DEFAULT NULL AFTER `fiyatsiz`,
  ADD COLUMN `kargo_takip_no` varchar(60) DEFAULT NULL AFTER `kargo_firmasi`,
  ADD COLUMN `kargo_link` varchar(255) DEFAULT NULL AFTER `kargo_takip_no`,
  ADD COLUMN `kargo_tarihi` datetime DEFAULT NULL AFTER `kargo_link`;

-- Splendora — güncelleme 15: kargo ücreti ve ücretsiz kargo sınırı
-- kargo_ucreti: sipariş anındaki kargo bedeli (toplam_tutar'a dahil). Ayarlar 0 = kargo ücretsiz (önceki davranış).
ALTER TABLE `siparisler`
  ADD COLUMN `kargo_ucreti` decimal(10,2) NOT NULL DEFAULT 0 AFTER `fiyatsiz`;

INSERT IGNORE INTO `site_ayarlari` (`anahtar`, `deger`, `etiket`, `grup`) VALUES
('kargo_ucret', '0', 'Kargo ücreti (TL)', 'kargo'),
('kargo_esik', '0', 'Ücretsiz kargo sınırı (TL)', 'kargo');

-- Splendora — güncelleme 16: kişiye özel yazı (isim/harf/tarih)
-- Ürün bazında açılır; ücret 0 = ücretsiz. Sipariş satırındaki birim_fiyat yazı ücretini içerir.
ALTER TABLE `urunler`
  ADD COLUMN `kisisel_aktif` tinyint(1) NOT NULL DEFAULT 0 AFTER `seri`,
  ADD COLUMN `kisisel_ucret` decimal(10,2) NOT NULL DEFAULT 0 AFTER `kisisel_aktif`,
  ADD COLUMN `kisisel_sinir` tinyint(3) UNSIGNED NOT NULL DEFAULT 12 AFTER `kisisel_ucret`;

ALTER TABLE `siparis_detaylari`
  ADD COLUMN `kisisel_yazi` varchar(40) DEFAULT NULL AFTER `secenek_adi`,
  ADD COLUMN `kisisel_ucret` decimal(10,2) NOT NULL DEFAULT 0 AFTER `kisisel_yazi`;

-- Splendora — güncelleme 17: fotoğraflı yorumlar
CREATE TABLE IF NOT EXISTS `yorum_fotolari` (
  `foto_id` int(11) NOT NULL AUTO_INCREMENT,
  `yorum_id` int(11) NOT NULL,
  `gorsel` varchar(255) NOT NULL,
  `sira` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`foto_id`),
  KEY `yorum` (`yorum_id`),
  CONSTRAINT `yorum_fotolari_yorum_fk` FOREIGN KEY (`yorum_id`) REFERENCES `yorumlar` (`yorum_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Splendora — güncelleme 18: hediye çeki
CREATE TABLE IF NOT EXISTS `hediye_cekleri` (
  `cek_id` int(11) NOT NULL AUTO_INCREMENT,
  `kod` varchar(20) NOT NULL,
  `erisim` char(32) NOT NULL,
  `tutar` decimal(10,2) NOT NULL,
  `bakiye` decimal(10,2) NOT NULL,
  `durum` varchar(20) NOT NULL DEFAULT 'Ödeme bekliyor',
  `alici_ad` varchar(60) NOT NULL DEFAULT '',
  `gonderen_ad` varchar(60) NOT NULL DEFAULT '',
  `mesaj` varchar(250) DEFAULT NULL,
  `ad` varchar(50) DEFAULT NULL,
  `soyad` varchar(50) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `telefon` varchar(20) DEFAULT NULL,
  `odeme_yontemi` varchar(30) DEFAULT NULL,
  `yonetici_notu` varchar(200) DEFAULT NULL,
  `olusturma` datetime NOT NULL DEFAULT current_timestamp(),
  `aktiflesme` datetime DEFAULT NULL,
  `son_kullanma` date DEFAULT NULL,
  PRIMARY KEY (`cek_id`),
  UNIQUE KEY `kod` (`kod`),
  UNIQUE KEY `erisim` (`erisim`),
  KEY `durum` (`durum`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `hediye_ceki_hareketleri` (
  `hareket_id` int(11) NOT NULL AUTO_INCREMENT,
  `cek_id` int(11) NOT NULL,
  `siparis_id` int(11) DEFAULT NULL,
  `tutar` decimal(10,2) NOT NULL,
  `aciklama` varchar(100) NOT NULL DEFAULT '',
  `tarih` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`hareket_id`),
  KEY `cek` (`cek_id`),
  CONSTRAINT `hcek_hareket_fk` FOREIGN KEY (`cek_id`) REFERENCES `hediye_cekleri` (`cek_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `siparisler`
  ADD COLUMN `hediye_ceki_kodu` varchar(20) DEFAULT NULL AFTER `kargo_ucreti`,
  ADD COLUMN `hediye_ceki_tutari` decimal(10,2) NOT NULL DEFAULT 0 AFTER `hediye_ceki_kodu`;

INSERT IGNORE INTO `site_ayarlari` (`anahtar`, `deger`, `etiket`, `grup`) VALUES
('hcek_aktif', '1', 'Hediye çeki satışı açık', 'hcek');

-- Splendora güncelleme 19: e-bülten aboneleri (açık rıza ile; her abonenin kendi "abonelikten çık" anahtarı var)
CREATE TABLE IF NOT EXISTS bulten_aboneleri (
    abone_id     INT AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(150) NOT NULL UNIQUE,
    durum        ENUM('Aktif','Ayrıldı') NOT NULL DEFAULT 'Aktif',
    cikis_anahtari CHAR(32) NOT NULL UNIQUE,
    kaynak       VARCHAR(30) NOT NULL DEFAULT 'alt_bilgi',
    riza_metni   VARCHAR(255) NOT NULL DEFAULT '',
    kayit        DATETIME NOT NULL,
    ayrilma      DATETIME NULL,
    KEY (durum)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- Splendora güncelleme 20: kartla ödeme (iyzico) ve sipariş e-postaları
ALTER TABLE siparisler
    ADD COLUMN odeme_durumu VARCHAR(12) NOT NULL DEFAULT 'Yok',   -- Yok (kapıda/havale) | Bekliyor | Ödendi
    ADD COLUMN odeme_token VARCHAR(120) NULL,
    ADD COLUMN odeme_ref VARCHAR(40) NULL,                         -- iyzico paymentId
    ADD COLUMN odeme_tarihi DATETIME NULL,
    ADD COLUMN odeme_hata VARCHAR(255) NULL,
    ADD KEY odeme_token (odeme_token),
    ADD KEY odeme_durumu (odeme_durumu);

CREATE TABLE IF NOT EXISTS eposta_kayitlari (
    kayit_id INT AUTO_INCREMENT PRIMARY KEY,
    alici    VARCHAR(150) NOT NULL,
    konu     VARCHAR(200) NOT NULL,
    durum    VARCHAR(12) NOT NULL,          -- Gönderildi | Hata
    hata     VARCHAR(255) NULL,
    tarih    DATETIME NOT NULL,
    KEY (tarih)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- Varsayılan: ikisi de kapalı (anahtarlar ve SMTP bilgileri panelden girilir)
INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES
    ('iyzico_aktif', '0', 'Kartla ödeme açık', 'odeme'),
    ('eposta_aktif', '0', 'E-posta gönderimi açık', 'eposta')
ON DUPLICATE KEY UPDATE anahtar = anahtar;


-- Splendora — güncelleme 21: il/ilçe, fatura bilgisi, şifre sıfırlama, giriş deneme sınırı
ALTER TABLE `musteriler`
  ADD COLUMN `il` varchar(30) DEFAULT NULL,
  ADD COLUMN `ilce` varchar(40) DEFAULT NULL;

ALTER TABLE `uyeler`
  ADD COLUMN `il` varchar(30) DEFAULT NULL,
  ADD COLUMN `ilce` varchar(40) DEFAULT NULL;

ALTER TABLE `siparisler`
  ADD COLUMN `fatura_turu` varchar(10) NOT NULL DEFAULT 'Bireysel',
  ADD COLUMN `fatura_tckn` char(11) DEFAULT NULL,
  ADD COLUMN `fatura_unvan` varchar(150) DEFAULT NULL,
  ADD COLUMN `fatura_vergi_dairesi` varchar(80) DEFAULT NULL,
  ADD COLUMN `fatura_vergi_no` char(10) DEFAULT NULL,
  ADD COLUMN `fatura_adres` text DEFAULT NULL;          -- NULL: teslimat adresiyle aynı

CREATE TABLE IF NOT EXISTS `uye_sifre_sifirlama` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uye_id` int(11) NOT NULL,
  `token_ozet` char(64) NOT NULL,                       -- sha256(bağlantıdaki kod); kodun kendisi saklanmaz
  `son_gecerlilik` datetime NOT NULL,
  `olusturma` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_ozet` (`token_ozet`),
  KEY `uye_id` (`uye_id`),
  CONSTRAINT `sifirlama_uye` FOREIGN KEY (`uye_id`) REFERENCES `uyeler` (`uye_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `giris_denemeleri` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `anahtar` char(75) NOT NULL,                          -- tür + sha256(e-posta ya da IP)
  `tarih` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `anahtar_tarih` (`anahtar`, `tarih`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- Splendora — güncelleme 22: iade / değişim talepleri, teslim tarihi, hesaba bağlı favoriler
ALTER TABLE `siparisler`
  ADD COLUMN `teslim_tarihi` datetime DEFAULT NULL;     -- iade süresi buradan başlar

CREATE TABLE IF NOT EXISTS `iade_talepleri` (
  `talep_id` int(11) NOT NULL AUTO_INCREMENT,
  `siparis_id` int(11) NOT NULL,
  `tur` varchar(10) NOT NULL,                           -- İade | Değişim
  `neden` varchar(60) NOT NULL,
  `aciklama` text DEFAULT NULL,
  `iban` char(26) DEFAULT NULL,                         -- kart dışı ödemelerde para iadesi için
  `iban_ad` varchar(100) DEFAULT NULL,
  `durum` varchar(12) NOT NULL DEFAULT 'Bekliyor',      -- Bekliyor | Onaylandı | Reddedildi | Tamamlandı
  `yonetici_notu` text DEFAULT NULL,
  `stok_iade` tinyint(1) NOT NULL DEFAULT 0,
  `olusturma` datetime NOT NULL,
  `guncelleme` datetime NOT NULL,
  PRIMARY KEY (`talep_id`),
  KEY `siparis_id` (`siparis_id`),
  KEY `durum` (`durum`),
  CONSTRAINT `iade_siparis` FOREIGN KEY (`siparis_id`) REFERENCES `siparisler` (`siparis_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `iade_talep_kalemleri` (
  `talep_id` int(11) NOT NULL,
  `detay_id` int(11) NOT NULL,
  `adet` int(11) NOT NULL,
  PRIMARY KEY (`talep_id`, `detay_id`),
  CONSTRAINT `iade_kalem_talep` FOREIGN KEY (`talep_id`) REFERENCES `iade_talepleri` (`talep_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `uye_favoriler` (
  `uye_id` int(11) NOT NULL,
  `urun_id` int(11) NOT NULL,
  `eklenme` datetime NOT NULL,
  PRIMARY KEY (`uye_id`, `urun_id`),
  KEY `urun_id` (`urun_id`),
  CONSTRAINT `favori_uye` FOREIGN KEY (`uye_id`) REFERENCES `uyeler` (`uye_id`) ON DELETE CASCADE,
  CONSTRAINT `favori_urun` FOREIGN KEY (`urun_id`) REFERENCES `urunler` (`urun_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- güncelleme 23: siparişe iç not
ALTER TABLE `siparisler` ADD COLUMN IF NOT EXISTS `ic_not` text DEFAULT NULL;

-- güncelleme 24: çerezsiz ziyaret istatistiği + yönetici hatırlanan cihazlar
CREATE TABLE IF NOT EXISTS `ziyaret_istatistik` (
  `gun` date NOT NULL,
  `tur` varchar(20) NOT NULL,
  `anahtar` varchar(120) NOT NULL DEFAULT '',
  `adet` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`gun`, `tur`, `anahtar`),
  KEY `tur_gun` (`tur`, `gun`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `ziyaretci_izleri` (
  `gun` date NOT NULL,
  `iz` char(64) NOT NULL,
  PRIMARY KEY (`gun`, `iz`)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;

CREATE TABLE IF NOT EXISTS `yonetici_cihazlar` (
  `cihaz_id` int(11) NOT NULL AUTO_INCREMENT,
  `yonetici_id` int(11) NOT NULL,
  `anahtar_ozet` char(64) NOT NULL,
  `tarayici` varchar(200) DEFAULT NULL,
  `olusturma` datetime NOT NULL,
  `son_kullanim` datetime NOT NULL,
  `son_gecerlilik` datetime NOT NULL,
  PRIMARY KEY (`cihaz_id`),
  UNIQUE KEY `anahtar_ozet` (`anahtar_ozet`),
  KEY `yonetici` (`yonetici_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- Örnek ürün kataloğu

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

LOCK TABLES `urunler` WRITE;
/*!40000 ALTER TABLE `urunler` DISABLE KEYS */;
INSERT INTO `urunler` (`urun_id`, `urun_adi`, `fiyat`, `indirimli_fiyat`, `stok`, `secenek_turu`, `kategori_id`, `seri`, `kisisel_aktif`, `kisisel_ucret`, `kisisel_sinir`, `aciklama`, `gorsel`) VALUES (9,'Sakura Hilal Kolye',2450.00,NULL,10,NULL,3,'Sakura',0,0.00,12,'Altın kaplama hilal kolye; pembe mineli iki sakura çiçeği ve parıltılı zirkon taşlarla süslenmiştir. İnce zinciriyle hem günlük hem özel günlerde zarif bir tamamlayıcı.','urun_6b2c5619e1575.webp'),(10,'Sakura Çiçek Yüzük',1850.00,NULL,10,NULL,1,'Sakura',0,0.00,12,'Altın kaplama, sarmal formlu yüzük; pembe mineli iki sakura çiçeği ve dört zirkon taşla parmağınızda bir bahar dalı.','urun_6b2c561a68b44.webp'),(11,'Sakura Hilal Küpe',1950.00,NULL,10,NULL,2,'Sakura',0,0.00,12,'Sakura çiçeği vidalı tepe ve sallanan altın kaplama hilal; mineli çiçek ve zirkon taş detaylı, hafif ve zarif küpe.','urun_6b2c561acbf36.webp'),(12,'Sakura İnci Bileklik',1750.00,NULL,10,NULL,4,'Sakura',0,0.00,12,'İnci boncuklu ince altın kaplama zincir; pembe mineli çift sakura çiçeği ve minik hilal sallantıyla narin bir bileklik.','urun_6b2c561b449a4.webp'),(13,'Barok İnci Kolye',2850.00,NULL,10,NULL,3,'Barok İnci',0,0.00,12,'Altın kaplama dalga formlu kolye ucunu saran iri barok inci ve ince yılan zincir. Her incinin biçimi kendine özgü; güçlü ama zarif bir ifade.','urun_6b2d2329d6d82.webp'),(14,'Barok İnci Halka Küpe',2450.00,NULL,10,NULL,2,'Barok İnci',0,0.00,12,'Burgu desenli altın kaplama halka ve sallanan barok inci damlası. Gün boyu rahat, akşam şıklığına hazır.','urun_6b2d2329e7cc1.webp'),(15,'Barok İnci Yüzük',2250.00,NULL,10,NULL,1,'Barok İnci',0,0.00,12,'Altın kaplama akışkan bir yaprak gibi barok inciyi kucaklayan heykelsi yüzük; serinin en iddialı parçası.','urun_6b2d2329ef0ee.webp'),(16,'Barok İnci Kelepçe Bileklik',2650.00,NULL,10,NULL,4,'Barok İnci',0,0.00,12,'Ucu damla, diğer ucu barok inci ile biten açık uçlu altın kaplama kelepçe; bileğe kolayca takılır.','urun_6b2d232a00dc7.webp'),(17,'Kiraz Kolye',1650.00,NULL,10,NULL,3,'Kiraz',0,0.00,12,'İnce altın kaplama zincirde yapraklı minik kiraz ucu; bordo yuvarlak taşlarıyla neşeli ve narin.','urun_6b2d232a04ecc.webp'),(18,'Kiraz Çivi Küpe',1250.00,NULL,10,NULL,2,'Kiraz',0,0.00,12,'Yaprak detaylı ikiz kiraz çivi küpe; bordo yuvarlak taşlı, günlük kullanıma uygun minimal bir dokunuş.','urun_6b2d232a0b566.webp'),(19,'Kiraz Yüzük',1350.00,NULL,10,NULL,1,'Kiraz',0,0.00,12,'İnce altın kaplama halka üzerinde yapraklı ikiz kiraz; tek başına ya da diğer yüzüklerle kombinlenebilir.','urun_6b2d232a13d2a.webp'),(20,'Kiraz Bileklik',1450.00,NULL,10,NULL,4,'Kiraz',0,0.00,12,'Altın kaplama ince zincir, iki top boncuk ve ortada sallanan kiraz; bordo taşlarıyla bileğe renk katar.','urun_6b2d232a1c464.webp'),(21,'Kelebek Kolye',1850.00,NULL,10,NULL,3,'Kelebek',0,0.00,12,'Sedef görünümlü mineli kanatları ve pembe taşlı gövdesiyle kelebek kolye; ince altın kaplama zincirle.','urun_6b2d232a21c17.webp'),(22,'Kelebek Çivi Küpe',1450.00,NULL,10,NULL,2,'Kelebek',0,0.00,12,'Işıkla renk değiştiren sedef görünümlü kanatlar ve pembe markiz taş; hafif ve zarif çivi küpe.','urun_6b2d232a27d75.webp'),(23,'Kelebek Yüzük',1550.00,NULL,10,NULL,1,'Kelebek',0,0.00,12,'İnce altın kaplama halkaya konmuş sedef kanatlı kelebek; pembe markiz taşlı romantik bir yüzük.','urun_6b2d232a2d9c5.webp'),(24,'Kelebek İnci Bileklik',1650.00,NULL,10,NULL,4,'Kelebek',0,0.00,12,'Ortada sedef kanatlı kelebek, iki yanda minik inciler; ince altın kaplama zincirli narin bileklik.','urun_6b2d232a34106.webp'),(25,'Fiyonk İnci Kolye',1750.00,NULL,10,NULL,3,'Fiyonk',0,0.00,12,'Tel işi altın kaplama fiyonk, ortasında pembe taş ve sallanan minik inci; zamansız ve romantik.','urun_6b2d232a39eac.webp'),(26,'Fiyonk İnci Küpe',1550.00,NULL,10,NULL,2,'Fiyonk',0,0.00,12,'Pembe taşlı tel fiyonk ve altında sallanan inci; özel günlerin tatlı tamamlayıcısı.','urun_6b2d232a3e7db.webp'),(27,'Fiyonk Yüzük',1450.00,NULL,10,NULL,1,'Fiyonk',0,0.00,12,'İnce altın kaplama halka üzerinde tel fiyonk ve pembe taş; sade ama dikkat çekici.','urun_6b2d232a44eda.webp'),(28,'Fiyonk İnci Bileklik',1650.00,NULL,10,NULL,4,'Fiyonk',0,0.00,12,'Pembe taşlı minik fiyonk ve zincire dizili incilerle ince altın kaplama bileklik.','urun_6b2d232a4a52e.webp'),(29,'Zeytin Dalı Kolye',1950.00,NULL,10,NULL,3,'Zeytin Dalı',0,0.00,12,'Altın kaplama zeytin dalı; yeşil markiz taş yapraklar ve küçük bir inci tanesiyle doğadan ilham alan kolye.','urun_6b2d232a52677.webp'),(30,'Zeytin Dalı Küpe',1450.00,NULL,10,NULL,2,'Zeytin Dalı',0,0.00,12,'Yeşil markiz taş, dokulu altın yapraklar ve inci; asimetrik zeytin dalı çivi küpe.','urun_6b2d232a59156.webp'),(31,'Zeytin Dalı Yüzük',1550.00,NULL,10,NULL,1,'Zeytin Dalı',0,0.00,12,'Parmağı saran zeytin dalı formunda açık uçlu yüzük; yeşil taş ve inci detaylı, ölçüye göre hafifçe ayarlanabilir.','urun_6b2d232a5cdfd.webp'),(32,'Zeytin Dalı Bileklik',1650.00,NULL,10,NULL,4,'Zeytin Dalı',0,0.00,12,'İnce altın kaplama zincir ortasında yeşil taşlı zeytin dalı ve inci; günlük şıklık için.','urun_6b2d232a653d3.webp');
/*!40000 ALTER TABLE `urunler` ENABLE KEYS */;
UNLOCK TABLES;

LOCK TABLES `urun_gorselleri` WRITE;
/*!40000 ALTER TABLE `urun_gorselleri` DISABLE KEYS */;
INSERT INTO `urun_gorselleri` (`gorsel_id`, `urun_id`, `gorsel`, `sira`) VALUES (1,9,'urun_6b2c561a1d821.webp',1),(2,9,'urun_6b2c561a31fac.webp',2),(3,10,'urun_6b2c561a92ec1.webp',1),(4,10,'urun_6b2c561aa23e0.webp',2),(5,11,'urun_6b2c561b01f4c.webp',1),(6,11,'urun_6b2c561b0e462.webp',2),(7,12,'urun_6b2c561b70d2d.webp',1),(8,12,'urun_6b2c561b83573.webp',2),(9,13,'urun_6b2d2329e4a2b.webp',1),(10,14,'urun_6b2d2329ed2d4.webp',1),(11,15,'urun_6b2d2329f11c2.webp',1),(12,16,'urun_6b2d232a02ef2.webp',1),(13,17,'urun_6b2d232a08dca.webp',1),(14,18,'urun_6b2d232a115a2.webp',1),(15,19,'urun_6b2d232a19d83.webp',1),(16,20,'urun_6b2d232a1ee3e.webp',1),(17,21,'urun_6b2d232a25d49.webp',1),(18,22,'urun_6b2d232a2b8f4.webp',1),(19,23,'urun_6b2d232a318b7.webp',1),(20,24,'urun_6b2d232a36143.webp',1),(21,25,'urun_6b2d232a3c617.webp',1),(22,26,'urun_6b2d232a425c1.webp',1),(23,27,'urun_6b2d232a46a78.webp',1),(24,28,'urun_6b2d232a4d6bd.webp',1),(25,29,'urun_6b2d232a54511.webp',1),(26,30,'urun_6b2d232a5a40b.webp',1),(27,31,'urun_6b2d232a62e3f.webp',1),(28,32,'urun_6b2d232a67504.webp',1);
/*!40000 ALTER TABLE `urun_gorselleri` ENABLE KEYS */;
UNLOCK TABLES;

LOCK TABLES `urun_secenekleri` WRITE;
/*!40000 ALTER TABLE `urun_secenekleri` DISABLE KEYS */;
/*!40000 ALTER TABLE `urun_secenekleri` ENABLE KEYS */;
UNLOCK TABLES;

LOCK TABLES `urun_360` WRITE;
/*!40000 ALTER TABLE `urun_360` DISABLE KEYS */;
/*!40000 ALTER TABLE `urun_360` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;


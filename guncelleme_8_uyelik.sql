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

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

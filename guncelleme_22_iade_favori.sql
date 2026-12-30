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

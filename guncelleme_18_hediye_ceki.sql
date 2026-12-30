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

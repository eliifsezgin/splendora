-- Splendora — güncelleme 24: çerezsiz ziyaret istatistiği + yönetici girişinde hatırlanan cihazlar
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

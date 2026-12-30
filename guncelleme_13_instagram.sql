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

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

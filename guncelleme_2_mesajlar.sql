-- Splendora — İletişim formu mesajları tablosu
-- Mevcut splendora_db veritabanında BİR KEZ çalıştırın
-- (phpMyAdmin → splendora_db → SQL sekmesi → bu dosyanın içeriğini yapıştırıp "Git").
-- splendora_db.sql dosyasını sıfırdan içe aktaranların bunu çalıştırmasına gerek yok.

CREATE TABLE IF NOT EXISTS `mesajlar` (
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

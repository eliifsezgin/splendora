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

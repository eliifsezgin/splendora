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

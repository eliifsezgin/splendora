-- Splendora — güncelleme 5: ürün seçenekleri (yüzük ölçüsü, zincir uzunluğu vb.) ve seçenek başına stok
-- Bir kez çalıştırılır (tekrar çalıştırmak zararsızdır: IF NOT EXISTS).
--
-- Seçenekli bir üründe urunler.stok, seçeneklerin stoklarının toplamıdır (site bunu kendisi günceller).

-- 1) Ürünün seçenek türü (NULL: seçenek yok). Örn. 'Yüzük ölçüsü', 'Zincir uzunluğu'
ALTER TABLE `urunler`
  ADD COLUMN IF NOT EXISTS `secenek_turu` varchar(30) DEFAULT NULL AFTER `stok`;

-- 2) Seçenekler ve stokları
CREATE TABLE IF NOT EXISTS `urun_secenekleri` (
  `secenek_id` int(11) NOT NULL AUTO_INCREMENT,
  `urun_id` int(11) NOT NULL,
  `ad` varchar(30) NOT NULL,                 -- Örn. '52', '45 cm'
  `stok` int(11) NOT NULL DEFAULT 0,
  `sira` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`secenek_id`),
  UNIQUE KEY `urun_secenek_ad` (`urun_id`, `ad`),
  CONSTRAINT `urun_secenekleri_urun_fk` FOREIGN KEY (`urun_id`) REFERENCES `urunler` (`urun_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3) Siparişte seçilen seçenek (seçenek sonradan silinse de adı siparişte kalır)
ALTER TABLE `siparis_detaylari`
  ADD COLUMN IF NOT EXISTS `secenek_id` int(11) DEFAULT NULL AFTER `urun_id`,
  ADD COLUMN IF NOT EXISTS `secenek_adi` varchar(70) DEFAULT NULL AFTER `secenek_id`;

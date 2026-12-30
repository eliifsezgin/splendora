-- Splendora — güncelleme 12: hediye paketi ve hediye notu
-- hediye_ucreti: sipariş anındaki paket ücreti (toplam_tutar'a dahil). fiyatsiz: paketin içine fiyatlı fiş konmasın.
ALTER TABLE `siparisler`
  ADD COLUMN `hediye_paketi` tinyint(1) NOT NULL DEFAULT 0 AFTER `set_indirimi`,
  ADD COLUMN `hediye_ucreti` decimal(10,2) NOT NULL DEFAULT 0 AFTER `hediye_paketi`,
  ADD COLUMN `hediye_notu` varchar(250) DEFAULT NULL AFTER `hediye_ucreti`,
  ADD COLUMN `fiyatsiz` tinyint(1) NOT NULL DEFAULT 0 AFTER `hediye_notu`;

INSERT IGNORE INTO `site_ayarlari` (`anahtar`, `deger`, `etiket`, `grup`) VALUES
('hediye_aktif', '1', 'Hediye paketi seçeneği', 'hediye'),
('hediye_ucret', '0', 'Hediye paketi ücreti (TL)', 'hediye');

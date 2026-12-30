-- Splendora — güncelleme 15: kargo ücreti ve ücretsiz kargo sınırı
-- kargo_ucreti: sipariş anındaki kargo bedeli (toplam_tutar'a dahil). Ayarlar 0 = kargo ücretsiz (önceki davranış).
ALTER TABLE `siparisler`
  ADD COLUMN `kargo_ucreti` decimal(10,2) NOT NULL DEFAULT 0 AFTER `fiyatsiz`;

INSERT IGNORE INTO `site_ayarlari` (`anahtar`, `deger`, `etiket`, `grup`) VALUES
('kargo_ucret', '0', 'Kargo ücreti (TL)', 'kargo'),
('kargo_esik', '0', 'Ücretsiz kargo sınırı (TL)', 'kargo');

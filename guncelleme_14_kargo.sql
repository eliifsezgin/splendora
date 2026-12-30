-- Splendora — güncelleme 14: kargo firması ve takip numarası
ALTER TABLE `siparisler`
  ADD COLUMN `kargo_firmasi` varchar(40) DEFAULT NULL AFTER `fiyatsiz`,
  ADD COLUMN `kargo_takip_no` varchar(60) DEFAULT NULL AFTER `kargo_firmasi`,
  ADD COLUMN `kargo_link` varchar(255) DEFAULT NULL AFTER `kargo_takip_no`,
  ADD COLUMN `kargo_tarihi` datetime DEFAULT NULL AFTER `kargo_link`;

-- Splendora — güncelleme 16: kişiye özel yazı (isim/harf/tarih)
-- Ürün bazında açılır; ücret 0 = ücretsiz. Sipariş satırındaki birim_fiyat yazı ücretini içerir.
ALTER TABLE `urunler`
  ADD COLUMN `kisisel_aktif` tinyint(1) NOT NULL DEFAULT 0 AFTER `seri`,
  ADD COLUMN `kisisel_ucret` decimal(10,2) NOT NULL DEFAULT 0 AFTER `kisisel_aktif`,
  ADD COLUMN `kisisel_sinir` tinyint(3) UNSIGNED NOT NULL DEFAULT 12 AFTER `kisisel_ucret`;

ALTER TABLE `siparis_detaylari`
  ADD COLUMN `kisisel_yazi` varchar(40) DEFAULT NULL AFTER `secenek_adi`,
  ADD COLUMN `kisisel_ucret` decimal(10,2) NOT NULL DEFAULT 0 AFTER `kisisel_yazi`;

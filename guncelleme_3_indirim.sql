-- Splendora — indirimli fiyat
-- Boş (NULL) ise ürün normal fiyatından satılır; doluysa ve normal fiyattan düşükse bu fiyattan satılır.
ALTER TABLE `urunler`
  ADD COLUMN IF NOT EXISTS `indirimli_fiyat` decimal(10,2) DEFAULT NULL AFTER `fiyat`;

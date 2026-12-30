-- Splendora — güncelleme 9: ürün serisi (ör. "Sakura")
-- Aynı serideki ürünler ürün sayfasında "Setini Tamamla" olarak önerilir ve set indiriminde birlikte sayılır.
-- Bir kez çalıştırılır (tekrar çalıştırmak zararsızdır: IF NOT EXISTS).
ALTER TABLE `urunler`
  ADD COLUMN IF NOT EXISTS `seri` varchar(50) DEFAULT NULL AFTER `kategori_id`,
  ADD INDEX IF NOT EXISTS `urun_seri` (`seri`);

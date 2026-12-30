-- Splendora — güncelleme 23: siparişe yalnızca yöneticinin gördüğü iç not
ALTER TABLE `siparisler`
  ADD COLUMN `ic_not` text DEFAULT NULL;

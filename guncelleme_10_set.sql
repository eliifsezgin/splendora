-- Splendora — güncelleme 10: set indirimi (aynı seriden birden fazla parça)
-- Bir kez çalıştırılır (tekrar çalıştırmak zararsızdır).
ALTER TABLE `siparisler`
  ADD COLUMN IF NOT EXISTS `set_indirimi` decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `indirim_tutari`;

INSERT IGNORE INTO `site_ayarlari` (`anahtar`, `deger`, `etiket`, `grup`) VALUES
  ('set_aktif', '1', 'Set indirimi açık', 'set'),
  ('set_iki_yuzde', '10', '2 parça indirimi (%)', 'set'),
  ('set_uc_yuzde', '15', '3+ parça indirimi (%)', 'set');

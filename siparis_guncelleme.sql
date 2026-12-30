-- Splendora — Sipariş sistemi veritabanı güncellemesi
-- Mevcut splendora_db veritabanında BİR KEZ çalıştırın
-- (phpMyAdmin → splendora_db → SQL sekmesi → bu dosyanın içeriğini yapıştırıp "Git").
-- splendora_db.sql dosyasını sıfırdan içe aktaranların bunu çalıştırmasına gerek yok.

ALTER TABLE `siparisler`
  ADD COLUMN `durum` varchar(20) NOT NULL DEFAULT 'Yeni',
  ADD COLUMN `odeme_yontemi` varchar(30) NOT NULL DEFAULT 'Kapıda Ödeme',
  ADD COLUMN `siparis_notu` text DEFAULT NULL;

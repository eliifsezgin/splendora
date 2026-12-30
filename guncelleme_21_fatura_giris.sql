-- Splendora — güncelleme 21: il/ilçe, fatura bilgisi, şifre sıfırlama, giriş deneme sınırı
ALTER TABLE `musteriler`
  ADD COLUMN `il` varchar(30) DEFAULT NULL,
  ADD COLUMN `ilce` varchar(40) DEFAULT NULL;

ALTER TABLE `uyeler`
  ADD COLUMN `il` varchar(30) DEFAULT NULL,
  ADD COLUMN `ilce` varchar(40) DEFAULT NULL;

ALTER TABLE `siparisler`
  ADD COLUMN `fatura_turu` varchar(10) NOT NULL DEFAULT 'Bireysel',
  ADD COLUMN `fatura_tckn` char(11) DEFAULT NULL,
  ADD COLUMN `fatura_unvan` varchar(150) DEFAULT NULL,
  ADD COLUMN `fatura_vergi_dairesi` varchar(80) DEFAULT NULL,
  ADD COLUMN `fatura_vergi_no` char(10) DEFAULT NULL,
  ADD COLUMN `fatura_adres` text DEFAULT NULL;          -- NULL: teslimat adresiyle aynı

CREATE TABLE IF NOT EXISTS `uye_sifre_sifirlama` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uye_id` int(11) NOT NULL,
  `token_ozet` char(64) NOT NULL,                       -- sha256(bağlantıdaki kod); kodun kendisi saklanmaz
  `son_gecerlilik` datetime NOT NULL,
  `olusturma` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_ozet` (`token_ozet`),
  KEY `uye_id` (`uye_id`),
  CONSTRAINT `sifirlama_uye` FOREIGN KEY (`uye_id`) REFERENCES `uyeler` (`uye_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `giris_denemeleri` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `anahtar` char(75) NOT NULL,                          -- tür + sha256(e-posta ya da IP)
  `tarih` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `anahtar_tarih` (`anahtar`, `tarih`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

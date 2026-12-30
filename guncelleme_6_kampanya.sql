-- Splendora — güncelleme 6: ana sayfa kampanya alanı yönetim panelinden düzenlenir (kampanya.php)
-- Bir kez çalıştırılır (tekrar çalıştırmak zararsızdır: IF NOT EXISTS / INSERT IGNORE, mevcut değerlere dokunmaz).

CREATE TABLE IF NOT EXISTS `site_ayarlari` (
  `anahtar` varchar(100) NOT NULL,
  `deger` text NOT NULL,
  `etiket` varchar(150) NOT NULL COMMENT 'Admin panelinde gösterilecek Türkçe isim',
  `grup` varchar(50) NOT NULL DEFAULT 'genel',
  PRIMARY KEY (`anahtar`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `site_ayarlari` (`anahtar`, `deger`, `etiket`, `grup`) VALUES
  ('kampanya_aktif',      '1',                                       'Kampanya yayında',        'kampanya'),
  ('kampanya_ust',        'Sezon Sonu',                              'Üst yazı',                'kampanya'),
  ('kampanya_vurgu',      '%40',                                     'Vurgulu yazı',            'kampanya'),
  ('kampanya_baslik',     'İndirim',                                 'Başlık',                  'kampanya'),
  ('kampanya_aciklama',   'Seçili tasarımlarda sezon sonuna özel.',  'Açıklama',                'kampanya'),
  ('kampanya_buton_yazi', 'Koleksiyonu Keşfet',                      'Buton yazısı',            'kampanya'),
  ('kampanya_buton_link', 'otomatik',                                'Buton hedefi',            'kampanya'),
  ('kampanya_gorsel',     '',                                        'Kampanya fotoğrafı',      'kampanya'),
  ('kampanya_bitis',      '',                                        'Bitiş tarihi',            'kampanya');

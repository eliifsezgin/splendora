-- Splendora güncelleme 19: e-bülten aboneleri (açık rıza ile; her abonenin kendi "abonelikten çık" anahtarı var)
CREATE TABLE IF NOT EXISTS bulten_aboneleri (
    abone_id     INT AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(150) NOT NULL UNIQUE,
    durum        ENUM('Aktif','Ayrıldı') NOT NULL DEFAULT 'Aktif',
    cikis_anahtari CHAR(32) NOT NULL UNIQUE,
    kaynak       VARCHAR(30) NOT NULL DEFAULT 'alt_bilgi',
    riza_metni   VARCHAR(255) NOT NULL DEFAULT '',
    kayit        DATETIME NOT NULL,
    ayrilma      DATETIME NULL,
    KEY (durum)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

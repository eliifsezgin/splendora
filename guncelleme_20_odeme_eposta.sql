-- Splendora güncelleme 20: kartla ödeme (iyzico) ve sipariş e-postaları
ALTER TABLE siparisler
    ADD COLUMN odeme_durumu VARCHAR(12) NOT NULL DEFAULT 'Yok',   -- Yok (kapıda/havale) | Bekliyor | Ödendi
    ADD COLUMN odeme_token VARCHAR(120) NULL,
    ADD COLUMN odeme_ref VARCHAR(40) NULL,                         -- iyzico paymentId
    ADD COLUMN odeme_tarihi DATETIME NULL,
    ADD COLUMN odeme_hata VARCHAR(255) NULL,
    ADD KEY odeme_token (odeme_token),
    ADD KEY odeme_durumu (odeme_durumu);

CREATE TABLE IF NOT EXISTS eposta_kayitlari (
    kayit_id INT AUTO_INCREMENT PRIMARY KEY,
    alici    VARCHAR(150) NOT NULL,
    konu     VARCHAR(200) NOT NULL,
    durum    VARCHAR(12) NOT NULL,          -- Gönderildi | Hata
    hata     VARCHAR(255) NULL,
    tarih    DATETIME NOT NULL,
    KEY (tarih)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- Varsayılan: ikisi de kapalı (anahtarlar ve SMTP bilgileri panelden girilir)
INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES
    ('iyzico_aktif', '0', 'Kartla ödeme açık', 'odeme'),
    ('eposta_aktif', '0', 'E-posta gönderimi açık', 'eposta')
ON DUPLICATE KEY UPDATE anahtar = anahtar;

<?php
/**
 * Splendora — e-posta şablonları (sipariş alındı, yeni sipariş bildirimi, kargoya verildi, iptal, hediye çeki).
 * E-posta istemcileri harici CSS desteklemediği için stiller satır içidir; yazı tipleri yedekli (serif/sans-serif).
 */
require_once __DIR__ . '/eposta.php';
require_once __DIR__ . '/firma.php';
require_once __DIR__ . '/seo.php';
require_once __DIR__ . '/adres_fatura.php';

function e_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function e_tl($t): string { return number_format((float)$t, 2, ',', '.') . ' ₺'; }

/** Ortak çerçeve: üst logo yazısı, başlık, içerik, alt bilgi */
function eposta_sablonu(string $baslik, string $icerik): string
{
    $site = e_h(site_adresi());
    $logo = e_h(tam_adres('img/yeni/logo-hilal.png?v=5'));
    return '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width"></head>'
        . '<body style="margin:0;padding:0;background:#faf6f4;font-family:Poppins,Helvetica,Arial,sans-serif;color:#2e2222">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#faf6f4;padding:30px 12px"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#ffffff;border-radius:22px;border:1px solid #f0e2df;overflow:hidden">'
        . '<tr><td style="padding:28px 32px 18px;text-align:center;border-bottom:1px solid #f3e8e6">'
        . '<a href="' . $site . 'anasayfa.php" style="text-decoration:none;color:#c9a2a8;font-family:\'Playfair Display\',Georgia,serif;font-size:24px;letter-spacing:6px">'
        . '<img src="' . $logo . '" alt="" width="28" height="28" style="vertical-align:middle;margin-right:8px;border:0">SPLENDORA</a></td></tr>'
        . '<tr><td style="padding:30px 32px 8px"><h1 style="margin:0 0 14px;font-family:\'Playfair Display\',Georgia,serif;font-weight:400;font-size:24px;color:#2e2222">' . e_h($baslik) . '</h1>'
        . $icerik . '</td></tr>'
        . '<tr><td style="padding:22px 32px 28px;font-size:11px;line-height:1.7;color:#9a8486;text-align:center;border-top:1px solid #f3e8e6">'
        . 'Sorunuz olursa bu e-postayı yanıtlayabilir ya da <a href="' . $site . 'iletisim.php" style="color:#a0646c">iletişim sayfamızdan</a> bize yazabilirsiniz.<br>'
        . '© ' . date('Y') . ' Splendora · El yapımı takılar</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function e_paragraf(string $html): string
{
    return '<p style="margin:0 0 14px;font-size:14px;line-height:1.75;color:#4a3c3e">' . $html . '</p>';
}

function e_dugme(string $yazi, string $link): string
{
    return '<p style="margin:22px 0;text-align:center"><a href="' . e_h($link) . '" style="display:inline-block;background:#4a2f2c;color:#ffffff;text-decoration:none;padding:13px 30px;border-radius:30px;font-size:12px;font-weight:600;letter-spacing:2px">' . e_h($yazi) . '</a></p>';
}

function e_kutu(string $html): string
{
    return '<div style="background:#fbf3f1;border-radius:14px;padding:16px 18px;margin:0 0 16px;font-size:13px;line-height:1.7;color:#4a3c3e">' . $html . '</div>';
}

/** Sipariş + müşteri + kalemler */
function eposta_siparis_oku(PDO $db, int $id): ?array
{
    $s = $db->prepare("SELECT s.*, m.ad, m.soyad, m.email, m.telefon, m.adres FROM siparisler s JOIN musteriler m ON m.musteri_id = s.musteri_id WHERE s.siparis_id = ?");
    $s->execute([$id]);
    $sip = $s->fetch(PDO::FETCH_ASSOC);
    if (!$sip) return null;
    $d = $db->prepare("SELECT d.adet, d.birim_fiyat, d.secenek_adi, d.kisisel_yazi, u.urun_adi FROM siparis_detaylari d JOIN urunler u ON u.urun_id = d.urun_id WHERE d.siparis_id = ?");
    $d->execute([$id]);
    $sip['kalemler'] = $d->fetchAll(PDO::FETCH_ASSOC);
    return $sip;
}

/** Kalem tablosu + tutar özeti */
function eposta_siparis_tablosu(array $s): string
{
    $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:13px;margin:0 0 16px;border-collapse:collapse">';
    $ara = 0;
    foreach ($s['kalemler'] as $k) {
        $satir = $k['adet'] * $k['birim_fiyat'];
        $ara += $satir;
        $alt = [];
        if ($k['secenek_adi']) $alt[] = e_h($k['secenek_adi']);
        if ($k['kisisel_yazi']) $alt[] = 'Yazı: “' . e_h($k['kisisel_yazi']) . '”';
        $h .= '<tr><td style="padding:10px 0;border-bottom:1px solid #f3e8e6">' . e_h($k['urun_adi'])
            . ($alt ? '<br><span style="font-size:11px;color:#9a8486">' . implode(' · ', $alt) . '</span>' : '')
            . '<br><span style="font-size:11px;color:#9a8486">' . (int)$k['adet'] . ' × ' . e_tl($k['birim_fiyat']) . '</span></td>'
            . '<td style="padding:10px 0;border-bottom:1px solid #f3e8e6;text-align:right;white-space:nowrap">' . e_tl($satir) . '</td></tr>';
    }
    $satir = fn($ad, $tutar, $renk = '#6b5a5c') => '<tr><td style="padding:5px 0;color:' . $renk . '">' . $ad . '</td><td style="padding:5px 0;text-align:right;color:' . $renk . '">' . $tutar . '</td></tr>';
    $h .= $satir('Ara toplam', e_tl($ara));
    if ((float)$s['set_indirimi'] > 0)   $h .= $satir('Set indirimi', '−' . e_tl($s['set_indirimi']), '#2f7a55');
    if ((float)$s['indirim_tutari'] > 0) $h .= $satir('İndirim (' . e_h($s['kupon_kodu']) . ')', '−' . e_tl($s['indirim_tutari']), '#2f7a55');
    if ((float)$s['hediye_ucreti'] > 0)  $h .= $satir('Hediye paketi', '+' . e_tl($s['hediye_ucreti']));
    $h .= $satir('Kargo', (float)$s['kargo_ucreti'] > 0 ? '+' . e_tl($s['kargo_ucreti']) : 'Ücretsiz');
    if ((float)($s['hediye_ceki_tutari'] ?? 0) > 0) $h .= $satir('Hediye çeki', '−' . e_tl($s['hediye_ceki_tutari']), '#2f7a55');
    $h .= '<tr><td style="padding:12px 0 0;font-size:15px;font-weight:600;border-top:1px solid #ead7d4">Toplam</td><td style="padding:12px 0 0;font-size:15px;font-weight:600;text-align:right;border-top:1px solid #ead7d4">' . e_tl($s['toplam_tutar']) . '</td></tr>';
    return $h . '</table>';
}

/** Ödeme yöntemine göre müşteriye düşen not */
function eposta_odeme_notu(array $s): string
{
    if ((float)$s['toplam_tutar'] <= 0) return 'Siparişinizin tamamı hediye çekiyle ödendi.';
    if ($s['odeme_yontemi'] === 'Havale / EFT') {
        $iban = FIRMA['iban'] ?? '';
        if ($iban === '' || str_contains($iban, '[')) return '<strong>Havale / EFT:</strong> Hesap bilgilerimizi kısa süre içinde ayrıca ileteceğiz. Ödemeniz hesabımıza geçince siparişiniz hazırlanır.';
        return '<strong>Havale / EFT ile ödeme</strong><br>Alıcı: ' . e_h(FIRMA['hesap_sahibi'] ?? FIRMA['unvan']) . '<br>IBAN: <strong>' . e_h($iban) . '</strong><br>Tutar: <strong>' . e_tl($s['toplam_tutar']) . '</strong><br>'
            . 'Açıklama kısmına sipariş numaranızı (<strong>#' . (int)$s['siparis_id'] . '</strong>) yazmayı unutmayın. Ödemeniz hesabımıza geçince siparişiniz hazırlanır.';
    }
    if (($s['odeme_durumu'] ?? '') === 'Ödendi') return '<strong>Kartla ödeme alındı.</strong> Teşekkür ederiz!';
    return '<strong>Kapıda ödeme:</strong> Ürünü teslim alırken kargo görevlisine nakit veya kartla ödeyebilirsiniz.';
}

/** Müşteriye: siparişiniz alındı */
function siparis_eposta_musteri(PDO $db, int $id): bool
{
    $s = eposta_siparis_oku($db, $id);
    if (!$s) return false;
    $takip = tam_adres('siparis_takip.php?no=' . $id);
    $icerik = e_paragraf('Merhaba ' . e_h($s['ad']) . ', siparişiniz için teşekkür ederiz! Siparişiniz özenle hazırlanmak üzere bize ulaştı.')
        . e_kutu('Sipariş numarası: <strong>#' . $id . '</strong><br>Tarih: ' . e_h(date('d.m.Y H:i', strtotime($s['siparis_tarihi']))))
        . eposta_siparis_tablosu($s)
        . e_kutu(eposta_odeme_notu($s))
        . e_paragraf('<strong>Teslimat adresi</strong><br>' . nl2br(e_h($s['adres'])))
        . (!empty($s['hediye_paketi']) ? e_paragraf('🎁 Siparişiniz hediye paketiyle hazırlanacak.') : '')
        . e_dugme('SİPARİŞİMİ TAKİP ET', $takip)
        . e_paragraf('<span style="font-size:12px;color:#9a8486">Takip sayfasında sipariş numaranız ve bu e-posta adresinizle durumunu görebilirsiniz.</span>');
    return eposta_gonder($db, $s['email'], "Siparişiniz alındı (#$id) — Splendora", eposta_sablonu('Siparişiniz alındı', $icerik));
}

/** Mağazaya: yeni sipariş bildirimi */
function siparis_eposta_yonetici(PDO $db, int $id): bool
{
    $ayar = eposta_ayarlari($db);
    if (!filter_var($ayar['bildirim'], FILTER_VALIDATE_EMAIL)) return false;
    $s = eposta_siparis_oku($db, $id);
    if (!$s) return false;
    $odeme = e_h($s['odeme_yontemi']) . (($s['odeme_durumu'] ?? '') === 'Ödendi' ? ' · <strong style="color:#2f7a55">ödendi</strong>' : '');
    $icerik = e_kutu('<strong>#' . $id . '</strong> · ' . e_h($s['ad'] . ' ' . $s['soyad']) . '<br>' . e_h($s['email']) . ' · ' . e_h($s['telefon']) . '<br>Ödeme: ' . $odeme)
        . eposta_siparis_tablosu($s)
        . e_kutu('<strong>Fatura</strong><br>' . fatura_ozet_html($s))
        . ($s['siparis_notu'] ? e_paragraf('<strong>Sipariş notu:</strong> ' . e_h($s['siparis_notu'])) : '')
        . (!empty($s['hediye_paketi']) ? e_paragraf('<strong>Hediye paketi</strong>' . ($s['hediye_notu'] ? ': “' . e_h($s['hediye_notu']) . '”' : '')) : '')
        . e_dugme('PANELDE AÇ', tam_adres('siparisler.php#siparis-' . $id));
    return eposta_gonder($db, $ayar['bildirim'], "Yeni sipariş #$id — " . e_tl($s['toplam_tutar']), eposta_sablonu('Yeni sipariş geldi', $icerik));
}

/** Müşteriye: kargoya verildi / iptal edildi */
function siparis_durum_eposta(PDO $db, int $id, string $durum): bool
{
    $s = eposta_siparis_oku($db, $id);
    if (!$s) return false;
    $takip = tam_adres('siparis_takip.php?no=' . $id);
    if ($durum === 'Kargoda') {
        require_once __DIR__ . '/kargo.php';
        $kargo = '';
        if ($s['kargo_takip_no']) {
            $link = kargo_takip_adresi($s);
            $kargo = e_kutu('Kargo firması: <strong>' . e_h($s['kargo_firmasi']) . '</strong><br>Takip numarası: <strong>' . e_h($s['kargo_takip_no']) . '</strong>'
                . ($link ? '<br><a href="' . e_h($link) . '" style="color:#a0646c">Kargonu takip et →</a>' : ''));
        } else {
            $kargo = e_paragraf('Kargo takip numaranız eklendiğinde sipariş takip sayfasında görünecek.');
        }
        $icerik = e_paragraf('Merhaba ' . e_h($s['ad']) . ', güzel haber: <strong>#' . $id . '</strong> numaralı siparişiniz kargoya verildi! ✨')
            . $kargo . e_dugme('SİPARİŞİMİ TAKİP ET', $takip);
        return eposta_gonder($db, $s['email'], "Siparişiniz kargoda (#$id) — Splendora", eposta_sablonu('Siparişiniz yola çıktı', $icerik));
    }
    if ($durum === 'İptal') {
        $neden = ($s['odeme_hata'] ?? '') !== '' && ($s['odeme_durumu'] ?? '') === 'Bekliyor'
            ? 'Kartla ödeme belirlenen süre içinde tamamlanmadığı için siparişiniz iptal edildi; kartınızdan herhangi bir tutar çekilmedi.'
            : 'Siparişiniz iptal edildi.';
        $iade = ($s['odeme_durumu'] ?? '') === 'Ödendi' ? e_kutu('Kartla ödediğiniz tutar kartınıza iade edilecek; yansıma süresi bankanıza bağlıdır.') : '';
        $cek = (float)($s['hediye_ceki_tutari'] ?? 0) > 0 ? e_paragraf('Kullandığınız ' . e_tl($s['hediye_ceki_tutari']) . ' hediye çeki bakiyesi çekinize geri yüklendi.') : '';
        $icerik = e_paragraf('Merhaba ' . e_h($s['ad']) . ', <strong>#' . $id . '</strong> numaralı ' . $neden) . $iade . $cek
            . e_paragraf('Bir yanlışlık olduğunu düşünüyorsanız bizimle iletişime geçin.');
        return eposta_gonder($db, $s['email'], "Siparişiniz iptal edildi (#$id) — Splendora", eposta_sablonu('Siparişiniz iptal edildi', $icerik));
    }
    return false;
}

/** Hediye çeki aktifleşince alıcıya (satın alan kişiye) kod sayfası bağlantısı */
function hediye_ceki_eposta(PDO $db, array $cek): bool
{
    if (!filter_var($cek['email'] ?? '', FILTER_VALIDATE_EMAIL)) return false;
    require_once __DIR__ . '/hediye_ceki_ayar.php';
    $icerik = e_paragraf('Merhaba ' . e_h($cek['ad']) . ', ödemeniz alındı ve <strong>' . e_tl($cek['tutar']) . '</strong> değerindeki hediye çekiniz kullanıma hazır! 🎁')
        . e_kutu('Kod: <strong style="font-size:16px;letter-spacing:2px">' . e_h(hcek_kod_yaz($cek['kod'])) . '</strong><br>Son kullanma: ' . e_h(date('d.m.Y', strtotime($cek['son_kullanma']))))
        . e_paragraf('Kartı yazdırmak veya sevdiklerinize iletmek için aşağıdaki sayfayı kullanabilirsiniz.')
        . e_dugme('HEDİYE ÇEKİMİ GÖR', tam_adres('hediye_ceki.php?t=' . $cek['erisim']));
    return eposta_gonder($db, $cek['email'], 'Hediye çekiniz hazır — Splendora', eposta_sablonu('Hediye çekiniz hazır', $icerik));
}

/** Panelden deneme e-postası */
function deneme_epostasi(PDO $db, string $alici): bool
{
    $icerik = e_paragraf('Bu bir deneme e-postasıdır. Bunu görüyorsanız Splendora e-posta ayarları doğru çalışıyor. 🌙');
    return eposta_gonder($db, $alici, 'Deneme e-postası — Splendora', eposta_sablonu('E-posta ayarları çalışıyor', $icerik), true);
}

/** Üye şifre sıfırlama bağlantısı (1 saat geçerli) */
function sifre_sifirlama_eposta(PDO $db, string $alici, string $ad, string $link): bool
{
    $icerik = e_paragraf('Merhaba ' . e_h($ad) . ',')
        . e_paragraf('Splendora hesabınız için şifre sıfırlama isteği aldık. Yeni şifrenizi belirlemek için aşağıdaki düğmeye tıklayın.')
        . e_dugme('Yeni şifre belirle', $link)
        . e_paragraf('<span style="font-size:12px;color:#8a7a7b">Bağlantı <strong>1 saat</strong> geçerlidir ve yalnızca bir kez kullanılabilir. Bu isteği siz yapmadıysanız e-postayı görmezden gelin; şifreniz değişmez.</span>');
    return eposta_gonder($db, $alici, 'Şifre sıfırlama — Splendora', eposta_sablonu('Şifrenizi sıfırlayın', $icerik));
}

/** İade / değişim talebi: müşteriye alındı ya da durum değişti bilgisi, mağazaya yeni talep bildirimi */
function iade_eposta(PDO $db, int $talep_id, bool $yeni = false): bool
{
    require_once __DIR__ . '/iade.php';
    $q = $db->prepare("SELECT t.*, m.ad, m.soyad, m.email FROM iade_talepleri t JOIN siparisler s ON s.siparis_id = t.siparis_id
                       JOIN musteriler m ON m.musteri_id = s.musteri_id WHERE t.talep_id = ?");
    $q->execute([$talep_id]);
    if (!$t = $q->fetch(PDO::FETCH_ASSOC)) return false;
    $satirlar = '';
    foreach (iade_kalemleri($db, $talep_id) as $k) {
        $satirlar .= e_h(($k['urun_adi'] ?? 'Ürün') . ($k['secenek_adi'] ? ' (' . $k['secenek_adi'] . ')' : '')) . ' × ' . (int)$k['adet'] . '<br>';
    }
    $ozet = e_kutu('<strong>' . e_h($t['tur']) . ' talebi · Sipariş #' . (int)$t['siparis_id'] . '</strong><br>' . $satirlar . 'Neden: ' . e_h($t['neden']));
    $not = $t['yonetici_notu'] ? e_kutu('<strong>Mağazanın notu</strong><br>' . nl2br(e_h($t['yonetici_notu']))) : '';
    $link = tam_adres('iade_talep.php?no=' . (int)$t['siparis_id']);

    $tamam = true;
    if ($yeni) {
        $ayar = eposta_ayarlari($db);
        if (filter_var($ayar['bildirim'], FILTER_VALIDATE_EMAIL)) {
            $tamam = eposta_gonder($db, $ayar['bildirim'], "Yeni {$t['tur']} talebi — sipariş #{$t['siparis_id']}",
                eposta_sablonu('Yeni ' . mb_strtolower($t['tur']) . ' talebi', e_paragraf(e_h($t['ad'] . ' ' . $t['soyad']) . ' bir talep oluşturdu.') . $ozet
                . ($t['aciklama'] ? e_paragraf('“' . nl2br(e_h($t['aciklama'])) . '”') : '') . e_dugme('PANELDE AÇ', tam_adres('iade_talepleri.php?id=' . $talep_id))));
        }
        $baslik = 'Talebinizi aldık';
    } else {
        $baslik = ['Onaylandı' => 'Talebiniz onaylandı', 'Reddedildi' => 'Talebiniz hakkında', 'Tamamlandı' => $t['tur'] === 'İade' ? 'İadeniz tamamlandı' : 'Değişiminiz tamamlandı'][$t['durum']] ?? 'Talebiniz güncellendi';
    }
    $icerik = e_paragraf('Merhaba ' . e_h($t['ad']) . ',') . e_paragraf(e_h(iade_durum_aciklama($t))) . $ozet . $not . e_dugme('TALEBİ GÖR', $link);
    return eposta_gonder($db, $t['email'], "$baslik — sipariş #{$t['siparis_id']} — Splendora", eposta_sablonu($baslik, $icerik)) && $tamam;
}

/** Hesap silindi bilgisi (silmeden hemen önce gönderilir) */
function hesap_silindi_eposta(PDO $db, string $alici, string $ad): bool
{
    $icerik = e_paragraf('Merhaba ' . e_h($ad) . ',')
        . e_paragraf('İsteğiniz üzerine Splendora üyeliğiniz silindi. Hesap bilgileriniz, kayıtlı adresiniz ve favorileriniz kaldırıldı; e-bülten aboneliğiniz varsa sonlandırıldı.')
        . e_kutu('Daha önce verdiğiniz siparişlerin fatura ve teslimat kayıtları, Türk Ticaret Kanunu ve Vergi Usul Kanunu gereği <strong>10 yıl</strong> saklanır ve yalnızca bu amaçla kullanılır.')
        . e_paragraf('Bu işlemi siz yapmadıysanız lütfen hemen bize yazın.');
    return eposta_gonder($db, $alici, 'Üyeliğiniz silindi — Splendora', eposta_sablonu('Üyeliğiniz silindi', $icerik));
}

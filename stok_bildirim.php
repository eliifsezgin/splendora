<?php
/**
 * Splendora — "Stok gelince haber ver" taleplerine otomatik e-posta.
 * Stok değiştiren her işlemden sonra (ürün düzenleme, toplu düzenleme, sipariş iptali) çağrılır.
 * Stoğu sıfırın üstüne çıkan ürün/ölçü için bekleyen her kişiye ayrı e-posta gider ve talep "haber verildi" olur.
 * E-posta ayarları kapalıysa hiçbir şey yapmaz (panelden elle haber verme yöntemi geçerli kalır).
 */
require_once __DIR__ . '/eposta.php';
require_once __DIR__ . '/eposta_sablon.php';
require_once __DIR__ . '/yardimci.php';

const STOK_BILDIRIM_PARTI = 40;   // bir seferde en fazla bu kadar e-posta; kalanlar sonraki işlemde gider

/** Gönderilmeyi bekleyen (stoğu gelmiş) talepler */
function stok_bildirim_bekleyenler(PDO $db, int $sinir = 0): array
{
    $sql = "SELECT t.talep_id, t.email, t.urun_id, t.secenek_id, u.urun_adi, u.fiyat, u.indirimli_fiyat, u.gorsel, s.ad AS secenek_adi
            FROM stok_talepleri t
            JOIN urunler u ON u.urun_id = t.urun_id
            LEFT JOIN urun_secenekleri s ON s.secenek_id = t.secenek_id
            WHERE t.bildirildi IS NULL
              AND ((t.secenek_id = 0 AND u.stok > 0) OR (t.secenek_id > 0 AND s.stok > 0))
            ORDER BY t.tarih" . ($sinir > 0 ? " LIMIT $sinir" : '');
    try { return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC); } catch (PDOException $e) { return []; }
}

/** Gönderir; dönüş: [gönderilen, kalan]. SMTP hata verirse durur, talepler bekler. */
function stok_talepleri_gonder(PDO $db): array
{
    if (!eposta_acik(eposta_ayarlari($db))) return [0, 0];
    $liste = stok_bildirim_bekleyenler($db, STOK_BILDIRIM_PARTI + 1);
    $gonderilen = 0;
    $isaretle = $db->prepare("UPDATE stok_talepleri SET bildirildi = ? WHERE talep_id = ? AND bildirildi IS NULL");
    foreach (array_slice($liste, 0, STOK_BILDIRIM_PARTI) as $t) {
        // aynı anda iki işlem çalışırsa kişi iki e-posta almasın: önce işaretle, gönderilemezse geri al
        $isaretle->execute([date('Y-m-d H:i:s'), $t['talep_id']]);
        if ($isaretle->rowCount() !== 1) continue;
        if (!stok_geldi_eposta($db, $t)) {
            $db->prepare("UPDATE stok_talepleri SET bildirildi = NULL WHERE talep_id = ?")->execute([$t['talep_id']]);
            break;
        }
        $gonderilen++;
    }
    $kalan = count(stok_bildirim_bekleyenler($db));
    return [$gonderilen, $kalan];
}

function stok_geldi_eposta(PDO $db, array $t): bool
{
    if (!filter_var($t['email'], FILTER_VALIDATE_EMAIL)) return false;
    $ad = $t['urun_adi'] . ($t['secenek_adi'] ? ' (' . $t['secenek_adi'] . ')' : '');
    $gorsel = $t['gorsel'] ? '<p style="text-align:center;margin:0 0 18px"><img src="' . e_h(tam_adres('uploads/' . rawurlencode($t['gorsel']))) . '" alt="" width="220" style="border-radius:14px;max-width:100%"></p>' : '';
    $icerik = $gorsel
        . e_paragraf('Merhaba,')
        . e_paragraf('Haber vermemizi istediğiniz <strong>' . e_h($ad) . '</strong> yeniden stoklarımızda! 🌙')
        . e_kutu('<strong>' . e_h($ad) . '</strong><br>' . e_tl(satis_fiyati($t)))
        . e_paragraf('Stoklarımız sınırlı; dilerseniz hemen inceleyebilirsiniz.')
        . e_dugme('ÜRÜNÜ İNCELE', tam_adres('urun.php?id=' . (int)$t['urun_id']))
        . e_paragraf('<span style="font-size:12px;color:#8a7a7b">Bu e-postayı, ürün sayfasında “Stok gelince haber ver” dediğiniz için aldınız. Bu tek seferlik bir bildirimdir; size başka e-posta göndermeyiz.</span>');
    return eposta_gonder($db, $t['email'], "$ad yeniden stokta — Splendora", eposta_sablonu('Beklediğiniz ürün geldi', $icerik));
}

/**
 * Siparişten sonra: stoğu bu siparişle AZ_STOK_SINIRI'nın altına inen ürün/ölçüler için mağazaya tek e-posta.
 * Yalnızca sınırı bu siparişle geçenler bildirilir (her siparişte aynı ürün için tekrar tekrar e-posta gitmez).
 * $satirlar: [['id' => urun_id, 'sid' => secenek_id|0, 'adet' => n], ...]
 */
function stok_azaldi_bildir(PDO $db, array $satirlar): bool
{
    require_once __DIR__ . '/stok_uyari.php';
    $ayar = eposta_ayarlari($db);
    if (!eposta_acik($ayar) || !filter_var($ayar['bildirim'], FILTER_VALIDATE_EMAIL) || !$satirlar) return false;
    $urun_adet = $secenek_adet = [];
    foreach ($satirlar as $s) {
        $urun_adet[(int)$s['id']] = ($urun_adet[(int)$s['id']] ?? 0) + (int)$s['adet'];
        if (!empty($s['sid'])) $secenek_adet[(int)$s['sid']] = ($secenek_adet[(int)$s['sid']] ?? 0) + (int)$s['adet'];
    }
    $liste = [];
    $su = $db->prepare("SELECT urun_adi, stok, secenek_turu FROM urunler WHERE urun_id = ?");
    $ss = $db->prepare("SELECT s.ad, s.stok, u.urun_adi FROM urun_secenekleri s JOIN urunler u ON u.urun_id = s.urun_id WHERE s.secenek_id = ?");
    foreach ($secenek_adet as $sid => $adet) {
        $ss->execute([$sid]);
        if (($r = $ss->fetch(PDO::FETCH_ASSOC)) && (int)$r['stok'] <= AZ_STOK_SINIRI && (int)$r['stok'] + $adet > AZ_STOK_SINIRI) {
            $liste[] = [$r['urun_adi'] . ' (' . $r['ad'] . ')', (int)$r['stok']];
        }
    }
    foreach ($urun_adet as $uid => $adet) {
        $su->execute([$uid]);
        if (($r = $su->fetch(PDO::FETCH_ASSOC)) && (int)$r['stok'] <= AZ_STOK_SINIRI && (int)$r['stok'] + $adet > AZ_STOK_SINIRI) {
            $liste[] = [$r['urun_adi'] . ($r['secenek_turu'] ? ' (tüm ölçüler)' : ''), (int)$r['stok']];
        }
    }
    if (!$liste) return false;
    $satir_html = '';
    foreach ($liste as [$ad, $stok]) {
        $satir_html .= '<tr><td style="padding:8px 0;border-bottom:1px solid #f0e4e4">' . e_h($ad) . '</td><td style="padding:8px 0;border-bottom:1px solid #f0e4e4;text-align:right;color:' . ($stok <= 0 ? '#b54848' : '#9a6b13') . '"><strong>' . ($stok <= 0 ? 'Tükendi' : "Son $stok adet") . '</strong></td></tr>';
    }
    $icerik = e_paragraf('Son siparişle birlikte aşağıdaki ürünlerin stoğu azaldı:')
        . '<table style="width:100%;border-collapse:collapse;font-size:14px;margin:0 0 16px">' . $satir_html . '</table>'
        . e_paragraf('Yeniden üretim ya da stok girişi için hatırlatma. Stok girdiğinizde, haber bekleyen müşterilere e-posta kendiliğinden gider.')
        . e_dugme('STOĞU GÜNCELLE', tam_adres('toplu_duzenle.php'));
    $baslik = count($liste) === 1 ? $liste[0][0] . ($liste[0][1] <= 0 ? ' tükendi' : ' azalıyor') : count($liste) . ' üründe stok azalıyor';
    return eposta_gonder($db, $ayar['bildirim'], "Stok uyarısı: $baslik — Splendora", eposta_sablonu('Stok azalıyor', $icerik));
}

<?php
/**
 * Splendora — site haritası (Google Search Console'a bu adres verilir: .../sitemap.php)
 * Ürünler ve kategoriler veritabanından otomatik eklenir.
 */
include 'baglan.php';
include 'seo.php';

header('Content-Type: application/xml; charset=UTF-8');

$adresler = [
    ['anasayfa.php',          '1.0', 'daily'],
    ['koleksiyon.php',        '0.9', 'daily'],
    ['koleksiyon.php?indirim=1', '0.6', 'weekly'],
    ['hakkimizda.php',        '0.4', 'monthly'],
    ['iletisim.php',          '0.4', 'monthly'],
    ['olcu_rehberi.php',      '0.4', 'yearly'],
    ['hediye_ceki.php',       '0.5', 'monthly'],
    ['sss.php',               '0.5', 'monthly'],
    ['yasal.php?belge=iade',  '0.3', 'yearly'],
    ['yasal.php?belge=mesafeli-satis', '0.2', 'yearly'],
    ['yasal.php?belge=kvkk',  '0.2', 'yearly'],
];
foreach ($db->query("SELECT kategori_id FROM kategoriler ORDER BY kategori_id")->fetchAll(PDO::FETCH_COLUMN) as $k) {
    $adresler[] = ['koleksiyon.php?kat=' . (int)$k, '0.8', 'weekly'];
}
foreach ($db->query("SELECT urun_id FROM urunler WHERE stok > 0 ORDER BY urun_id DESC")->fetchAll(PDO::FETCH_COLUMN) as $id) {
    $adresler[] = ['urun.php?id=' . (int)$id, '0.7', 'weekly'];
}

echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach ($adresler as [$yol, $oncelik, $siklik]) {
    echo "  <url><loc>", htmlspecialchars(tam_adres($yol), ENT_XML1), "</loc><changefreq>$siklik</changefreq><priority>$oncelik</priority></url>\n";
}
echo "</urlset>\n";

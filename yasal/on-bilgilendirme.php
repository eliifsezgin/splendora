<?php defined('YASAL_SAYFA') or exit; ?>
<p>Bu form, 6502 sayılı Tüketicinin Korunması Hakkında Kanun ve Mesafeli Sözleşmeler Yönetmeliği uyarınca,
siparişinizi onaylamadan önce sizi bilgilendirmek amacıyla hazırlanmıştır. Siparişi onaylamanız, bu formu
okuduğunuz ve anladığınız anlamına gelir.</p>

<h2>1. Satıcı Bilgileri</h2>
<?php include __DIR__ . '/_satici.php'; ?>

<h2>2. Sözleşme Konusu Ürünler</h2>
<p>Satın alınan ürünlerin adı, adedi, KDV dahil satış fiyatı, varsa indirim tutarı ve toplam ödenecek tutar,
sipariş sayfasındaki <strong>sipariş özetinde</strong> gösterilir. Ürünlerin temel özellikleri ilgili ürün sayfasında yer alır.
Fiyatlar Türk Lirası cinsindendir ve KDV dahildir. Sitede ilan edilen fiyatlar güncellenene kadar geçerlidir;
sipariş verildiği andaki fiyat esas alınır.</p>
<p>El yapımı ürünlerde renk, doğal taş dokusu ve ölçülerde fotoğraflara göre küçük farklılıklar olabilir;
bu durum ayıp sayılmaz.</p>

<h2>3. Ödeme Şekilleri</h2>
<ul>
    <li><strong>Kapıda Ödeme:</strong> Ürün tesliminde kargo görevlisine nakit veya kartla ödenir.</li>
    <li><strong>Kredi / Banka Kartı:</strong> Ödeme, lisanslı ödeme kuruluşu iyzico’nun güvenli ödeme sayfasında 3D Secure ile alınır; kart bilgileri Satıcı’ya iletilmez ve Satıcı tarafından saklanmaz. Bu seçenek, ödeme sayfasında gösterildiği sürece kullanılabilir.</li>
    <li><strong>Havale / EFT:</strong> Hesap bilgileri sipariş sonrasında iletilir. Ödeme hesaba geçtikten sonra sipariş hazırlanır.</li>
</ul>

<h2>4. Teslimat</h2>
<p>Ürünler, siparişte belirttiğiniz teslimat adresine kargo ile gönderilir. Siparişler <?= firma('teslim_suresi') ?>.
Yasal teslim süresi, siparişin satıcıya ulaştığı tarihten itibaren en fazla <strong>30 gündür</strong>.
Kişiye özel tasarımlarda hazırlık süresi siparişten önce ayrıca bildirilir.</p>
<p>Siparişinizin durumunu <a href="siparis_takip.php">Sipariş Takibi</a> sayfasından izleyebilirsiniz.</p>

<h2>5. Cayma Hakkı</h2>
<p>Ürünü teslim aldığınız günden itibaren <strong>14 gün</strong> içinde hiçbir gerekçe göstermeden ve cezai şart
ödemeden sözleşmeden cayabilirsiniz. Cayma bildirimini bu süre içinde <?= firma('eposta') ?> adresine
e-posta ile veya yazılı olarak iletmeniz yeterlidir.</p>
<p>Cayma hakkının kullanılması, kullanılamayan ürünler ve para iadesinin nasıl yapılacağı
<a href="yasal.php?belge=iade">İade ve Değişim Koşulları</a> sayfasında ayrıntılı olarak açıklanmıştır.</p>

<h2>6. Cayma Hakkının Kullanılamayacağı Durumlar</h2>
<ul>
    <li>Tüketicinin istekleri veya kişisel ihtiyaçları doğrultusunda hazırlanan ürünler
        (isim/harf yazdırma, özel ölçü, özel tasarım siparişleri).</li>
    <li>Teslimden sonra ambalajı, bandı veya koruyucu kapağı açılmış olup sağlık ve hijyen açısından
        iadesi uygun olmayan ürünler (örneğin kulağa takılan küpeler).</li>
</ul>

<h2>7. Şikâyet ve İtirazlar</h2>
<p>Şikâyetlerinizi yukarıdaki iletişim bilgileri üzerinden satıcıya iletebilirsiniz. Uyuşmazlık hâlinde,
Ticaret Bakanlığınca her yıl ilan edilen parasal sınırlar dâhilinde, yerleşim yerinizdeki veya işlemin
yapıldığı yerdeki <strong>Tüketici Hakem Heyetine</strong> veya <strong>Tüketici Mahkemesine</strong> başvurabilirsiniz.
Başvurular e-Devlet üzerinden Tüketici Bilgi Sistemi (TÜBİS) ile de yapılabilir.</p>

<?php defined('YASAL_SAYFA') or exit; ?>
<h2>Madde 1 — Taraflar</h2>
<p><strong>1.1. Satıcı</strong></p>
<?php include __DIR__ . '/_satici.php'; ?>
<p><strong>1.2. Alıcı:</strong> Sipariş formunda adı, soyadı, e-posta adresi, telefonu ve teslimat adresi yer alan kişi
(bundan sonra “Alıcı” olarak anılacaktır).</p>

<h2>Madde 2 — Sözleşmenin Konusu</h2>
<p>Bu sözleşmenin konusu, Alıcının Satıcıya ait <?= firma('web') ?> internet sitesi üzerinden elektronik ortamda
siparişini verdiği, sipariş özetinde nitelikleri ve satış fiyatı belirtilen ürünlerin satışı ve teslimi ile ilgili olarak
6502 sayılı Tüketicinin Korunması Hakkında Kanun ve Mesafeli Sözleşmeler Yönetmeliği hükümleri gereğince
tarafların hak ve yükümlülüklerinin belirlenmesidir.</p>

<h2>Madde 3 — Ürün, Fiyat ve Ödeme</h2>
<p>3.1. Ürünlerin türü, adedi, KDV dahil satış fiyatı, varsa indirim tutarı, ödeme şekli ve toplam tutar,
siparişin onaylandığı anda sipariş özetinde ve sipariş onay sayfasında gösterildiği gibidir.</p>
<p>3.2. Ödeme, Alıcının siparişte seçtiği yöntemle (Kapıda Ödeme, Havale / EFT veya sunulduğu durumda Kredi / Banka Kartı) yapılır. Kartla ödemeler lisanslı ödeme kuruluşu iyzico aracılığıyla alınır; kart bilgileri Satıcı’ya iletilmez.
Havale / EFT ile ödemelerde sipariş, ödemenin Satıcı hesabına geçmesinden sonra hazırlanır.</p>
<p>3.3. İndirim kodları yalnızca belirtilen koşullar ve süre içinde geçerlidir; nakde çevrilemez.</p>

<h2>Madde 4 — Teslimat</h2>
<p>4.1. Ürünler, Alıcının sipariş formunda belirttiği adrese kargo ile teslim edilir. Siparişler
<?= firma('teslim_suresi') ?>. Bu süre, yasal 30 günlük süreyi aşamaz.</p>
<p>4.2. Ürünün teslim alınması sırasında kargo paketinde hasar fark edilirse, Alıcının kargo görevlisine
tutanak tutturması önerilir.</p>
<p>4.3. Satıcı, sipariş konusu ürünün tedarikinin imkânsızlaşması hâlinde bu durumu öğrendiği tarihten itibaren
3 gün içinde Alıcıya bildirir ve varsa tahsil edilen bedeli en geç 14 gün içinde iade eder.</p>

<h2>Madde 5 — Cayma Hakkı</h2>
<p>5.1. Alıcı, ürünü teslim aldığı tarihten itibaren <strong>14 gün</strong> içinde hiçbir gerekçe göstermeksizin ve
cezai şart ödemeksizin sözleşmeden cayma hakkına sahiptir. Cayma bildirimi bu süre içinde
<?= firma('eposta') ?> adresine yazılı olarak iletilir.</p>
<p>5.2. Alıcı, cayma bildiriminden itibaren 10 gün içinde ürünü Satıcıya geri gönderir. Satıcı, cayma bildiriminin
kendisine ulaştığı tarihten itibaren 14 gün içinde ürün bedelini, Alıcının ödeme yaptığı yönteme uygun şekilde iade eder.</p>
<p>5.3. Cayma hakkının kullanılamayacağı ürünler ve iade sürecinin ayrıntıları
<a href="yasal.php?belge=iade">İade ve Değişim Koşulları</a> sayfasında yer alır ve bu sözleşmenin parçasıdır.</p>

<h2>Madde 6 — Tarafların Yükümlülükleri</h2>
<p>6.1. Satıcı, ürünü siparişte belirtilen niteliklere uygun, sağlam ve eksiksiz olarak teslim etmekle yükümlüdür.</p>
<p>6.2. Alıcı, sipariş formundaki bilgilerin doğru olduğunu kabul eder. Yanlış adres veya iletişim bilgisi nedeniyle
teslim edilemeyen siparişlerden doğan gecikmelerden Satıcı sorumlu tutulamaz.</p>
<p>6.3. El yapımı ürünlerde renk, doku ve ölçülerde fotoğraflara göre oluşabilecek küçük farklılıklar ayıp sayılmaz.</p>

<h2>Madde 7 — Ayıplı Ürün</h2>
<p>Teslim edilen ürünün ayıplı olması hâlinde Alıcı, 6502 sayılı Kanun’un 11. maddesindeki seçimlik haklarını
(sözleşmeden dönme, bedelden indirim, ücretsiz onarım veya ayıpsız misli ile değişim) kullanabilir.</p>

<h2>Madde 8 — Kişisel Veriler</h2>
<p>Alıcının kişisel verileri, <a href="yasal.php?belge=kvkk">KVKK Aydınlatma Metni</a>’nde açıklandığı şekilde,
siparişin yerine getirilmesi ve yasal yükümlülükler amacıyla işlenir.</p>

<h2>Madde 9 — Uyuşmazlıkların Çözümü</h2>
<p>Bu sözleşmeden doğan uyuşmazlıklarda, Ticaret Bakanlığınca ilan edilen parasal sınırlar dâhilinde Alıcının
yerleşim yerindeki veya işlemin yapıldığı yerdeki Tüketici Hakem Heyetleri ile Tüketici Mahkemeleri yetkilidir.</p>

<h2>Madde 10 — Yürürlük</h2>
<p>Alıcı, siparişi onaylamadan önce <a href="yasal.php?belge=on-bilgilendirme">Ön Bilgilendirme Formu</a>’nu ve
bu sözleşmeyi okuduğunu, elektronik ortamda onayladığını kabul eder. Sözleşme, Alıcının siparişi onaylamasıyla yürürlüğe girer.
Satıcı, sözleşmenin bir örneğini Alıcıya e-posta ile veya kalıcı veri saklayıcısıyla iletir.</p>

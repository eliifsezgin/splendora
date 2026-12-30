<?php defined('YASAL_SAYFA') or exit; ?>
<p>6698 sayılı Kişisel Verilerin Korunması Kanunu (“KVKK”) uyarınca, veri sorumlusu sıfatıyla
<?= firma('unvan') ?> (“Splendora”) olarak kişisel verilerinizi aşağıda açıklanan şekilde işliyoruz.</p>

<h2>1. Veri Sorumlusu</h2>
<?php include __DIR__ . '/_satici.php'; ?>

<h2>2. İşlenen Kişisel Veriler</h2>
<table>
    <tr><th>Kimlik</th><td>Ad, soyad; fatura için yazmayı seçerseniz T.C. kimlik numarası</td></tr>
    <tr><th>İletişim</th><td>E-posta adresi, telefon numarası, teslimat adresi (il, ilçe, açık adres), farklıysa fatura adresi</td></tr>
    <tr><th>Müşteri işlem</th><td>Sipariş içeriği, tutarı, ödeme yöntemi, sipariş notu, kullanılan indirim kodu, sipariş durumu; kurumsal faturada firma unvanı, vergi dairesi ve vergi numarası</td></tr>
    <tr><th>İletişim formu</th><td>Ad, e-posta, konu ve mesaj içeriği</td></tr>
    <tr><th>Ürün yorumu</th><td>Yorumda yazdığınız ad, puan ve yorum metni</td></tr>
    <tr><th>İşlem güvenliği</th><td>Oturum çerezi; hatalı giriş ve şifre sıfırlama denemelerinin kısa süreli kaydı (e-posta ve IP adresi tek yönlü özetlenerek, en fazla 24 saat)</td></tr>
</table>
<p>Sitemizde kart bilgisi alınmaz ve saklanmaz: kartla ödemede kart bilgileriniz doğrudan lisanslı ödeme kuruluşu iyzico’nun sayfasında girilir.</p>

<h2>3. İşleme Amaçları ve Hukuki Sebepler</h2>
<table>
    <tr><th>Siparişin alınması, hazırlanması, teslimi, iade ve değişim</th><td>Sözleşmenin kurulması ve ifası (KVKK m. 5/2-c)</td></tr>
    <tr><th>Fatura düzenlenmesi, ticari kayıtların tutulması</th><td>Kanuni yükümlülüğün yerine getirilmesi (m. 5/2-ç)</td></tr>
    <tr><th>Soru, talep ve şikâyetlerin yanıtlanması</th><td>Sözleşmenin ifası ve meşru menfaat (m. 5/2-c, f)</td></tr>
    <tr><th>Ürün yorumlarının yayımlanması</th><td>İlgili kişinin kendisi tarafından alenileştirilmesi (m. 5/2-d)</td></tr>
    <tr><th>Site güvenliği, kötüye kullanımın önlenmesi</th><td>Meşru menfaat (m. 5/2-f)</td></tr>
    <tr><th>Ziyaret istatistikleri (çerezsiz; IP saklanmadan yalnızca günlük toplam sayılar)</th><td>Meşru menfaat (m. 5/2-f)</td></tr>
</table>
<p>E-bültenimize katılırsanız e-posta adresiniz, yalnızca bu konuda verdiğiniz <strong>açık rızaya</strong> dayanarak (KVKK m. 5/1, 6563 sayılı Kanun m. 6)
yeni koleksiyon ve kampanya duyuruları göndermek için işlenir. Her e-postadaki “abonelikten çık” bağlantısıyla veya bize yazarak
rızanızı istediğiniz an geri alabilirsiniz. Bunun dışında kişisel verileriniz pazarlama veya reklam amacıyla kullanılmaz.</p>

<h2>4. Verilerin Aktarılması</h2>
<p>Kişisel verileriniz yalnızca yukarıdaki amaçlar için gerekli olduğu ölçüde şu taraflara aktarılabilir:</p>
<ul>
    <li><strong>Ödeme kuruluşu (iyzico):</strong> Kartla ödemeyi seçerseniz ad, soyad, e-posta, telefon, adres, fatura için yazdıysanız T.C. kimlik numarası ve sipariş tutarı (ödemenin alınması ve dolandırıcılık önleme için).</li>
    <li><strong>E-posta hizmet sağlayıcısı:</strong> Sipariş bilgilendirme e-postalarının iletilmesi için e-posta adresiniz ve sipariş özeti.</li>
    <li><strong>Kargo şirketleri:</strong> Ad, soyad, telefon ve teslimat adresi (teslimat için).</li>
    <li><strong>Barındırma (hosting) ve teknik hizmet sağlayıcıları:</strong> Sitenin çalışması için.</li>
    <li><strong>Mali müşavir / muhasebe:</strong> Fatura ve yasal kayıtlar için.</li>
    <li><strong>Yetkili kamu kurum ve kuruluşları:</strong> Kanunen talep edilmesi hâlinde.</li>
</ul>
<p>Sitede yazı tipleri (Google Fonts) ve simgeler (cdnjs) yurt dışındaki sunuculardan yüklenir; bu sırada
tarayıcınızın IP adresi bu hizmet sağlayıcılara iletilir. Bu konuda ayrıntı için
<a href="yasal.php?belge=cerez">Çerez Politikası</a>’na bakabilirsiniz.</p>

<h2>5. Toplama Yöntemi</h2>
<p>Verileriniz; sipariş formu, iletişim formu, ürün yorum formu ve sipariş takibi aracılığıyla elektronik ortamda,
doğrudan sizden toplanır.</p>

<h2>6. Saklama Süresi</h2>
<p>Sipariş ve fatura kayıtları, Türk Ticaret Kanunu ve Vergi Usul Kanunu gereği <strong>10 yıl</strong> saklanır.
İletişim formu mesajları, talebiniz sonuçlandıktan sonra makul bir süre içinde silinir. Süresi dolan veriler
silinir, yok edilir veya anonim hâle getirilir.</p>

<h2>7. Haklarınız (KVKK m. 11)</h2>
<ul>
    <li>Kişisel verilerinizin işlenip işlenmediğini öğrenme ve işlenmişse buna ilişkin bilgi talep etme,</li>
    <li>İşlenme amacını ve amacına uygun kullanılıp kullanılmadığını öğrenme,</li>
    <li>Yurt içinde veya yurt dışında aktarıldığı üçüncü kişileri bilme,</li>
    <li>Eksik veya yanlış işlenmişse düzeltilmesini isteme,</li>
    <li>KVKK m. 7’deki şartlar çerçevesinde silinmesini veya yok edilmesini isteme (üyeliğinizi <a href="hesap.php?sekme=sifre">Hesabım › Şifre</a> sayfasından kendiniz silebilirsiniz),</li>
    <li>Düzeltme ve silme işlemlerinin, verilerin aktarıldığı üçüncü kişilere bildirilmesini isteme,</li>
    <li>Otomatik sistemlerle analiz edilmesi sonucu aleyhinize bir sonucun ortaya çıkmasına itiraz etme,</li>
    <li>Kanuna aykırı işleme nedeniyle zarara uğramanız hâlinde zararın giderilmesini talep etme.</li>
</ul>

<h2>8. Başvuru</h2>
<p>Haklarınızı kullanmak için başvurunuzu kimliğinizi doğrulayacak bilgilerle birlikte <?= firma('eposta') ?>
adresine (sistemimizde kayıtlı e-posta adresinizden), <?= firma('kep') ?> KEP adresine veya
<?= firma('adres') ?> adresine yazılı olarak iletebilirsiniz. Başvurunuz en geç <strong>30 gün</strong> içinde
ücretsiz olarak sonuçlandırılır.</p>

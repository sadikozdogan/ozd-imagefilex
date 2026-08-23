# OZD ImageFileX

[English README](README.md)

OZD ImageFileX, WordPress yönetim alanı için geliştirilmiş, gizlilik odaklı bir görsel dönüştürme ve metinden görsel oluşturma eklentisidir. Medya Kütüphanesinden seçilen veya bilgisayardan yüklenen görselleri WordPress sunucusu üzerinde yerel olarak işler.

Eklentiyi [resmî WordPress.org eklenti dizininden](https://wordpress.org/plugins/ozd-imagefilex/) kurabilirsiniz. ImageFileX araçlarını WordPress kurulumu olmadan kullanmak isterseniz [ImageFileX web uygulamasını](https://www.imagefilex.com/) ziyaret edebilirsiniz.

## Özellikler

- Sunucunun desteklediği durumlarda görselleri JPEG, PNG, WebP veya AVIF biçimine dönüştürme
- WordPress Medya Kütüphanesinden veya bilgisayardan görsel seçme
- En-boy oranını koruyarak yeniden boyutlandırma veya tam ölçüye kırpma
- Tek istekte en fazla 30 görseli toplu işleme
- Sonuçları Medya Kütüphanesine kaydetme, indirme veya her iki işlemi birlikte yapma
- ZipArchive kullanılabiliyorsa birden fazla sonucu ZIP arşivi olarak indirme
- Instagram, Facebook ve LinkedIn için hazır görsel ölçüleri
- Paketle birlikte gelen açık kaynak yazı tipleriyle metinden görsel oluşturma
- Eklenti arayüzünü Türkçe, İngilizce veya geçerli WordPress dilinde kullanma
- Sistem Durumu ekranından görsel motoru ve biçim desteğini inceleme

OZD ImageFileX kısa kod veya herkese açık bir yükleme formu oluşturmaz. Araçlar yalnızca WordPress yönetim alanında, `upload_files` yetkisine sahip oturum açmış kullanıcılar tarafından kullanılabilir.

## Sistem gereksinimleri

- WordPress 6.4 veya üzeri
- PHP 7.4 veya üzeri
- Görsel işleme için GD veya Imagick
- WebP ve AVIF çıktısı için sunucuda ilgili biçim desteği
- Metinden görsel oluşturmak için FreeType veya Imagick
- ZIP indirmeleri için ZipArchive

## Kurulum

### WordPress.org üzerinden

1. WordPress yönetim alanında **Eklentiler > Yeni Eklenti Ekle** bölümünü açın.
2. **OZD ImageFileX** araması yapın.
3. Eklentiyi kurup etkinleştirin.
4. Yönetim menüsündeki **OZD ImageFileX** bağlantısını açın.

### GitHub ZIP paketiyle

1. Depoyu ZIP biçiminde indirin.
2. Arşiv içindeki eklenti klasörünün `ozd-imagefilex` adını taşıdığından emin olun.
3. WordPress yönetim alanında **Eklentiler > Yeni Eklenti Ekle > Eklenti Yükle** bölümünü açın.
4. ZIP dosyasını yükleyin, kurun ve etkinleştirin.
5. WebP, AVIF, ZIP veya metinden görsel özelliklerini kullanmadan önce **OZD ImageFileX > Sistem Durumu** ekranını inceleyin.

## Gizlilik ve güvenlik

Görsel ve metin işlemleri WordPress sunucusunda gerçekleştirilir. Eklenti harici API gerektirmez; kullanıcıları izlemez ve işlenen görselleri, girilen metinleri, site bilgilerini veya kullanım verilerini ImageFileX'e ya da başka bir harici hizmete göndermez.

Yönetim işlemlerinde WordPress yetki kontrolleri ve nonce doğrulaması kullanılır. Geçici indirme bağlantıları rastgele oluşturulur, kullanıcıya bağlanır, tek kullanımlıktır ve otomatik olarak sona erer. Kaynak tüketimini sınırlandırmak için dosya boyutu, görsel ölçüleri, piksel sayısı ve toplu işlem sayısı denetlenir.

Eklenti içinde ImageFileX yardım, belge ve destek sayfalarına isteğe bağlı bağlantılar bulunur. Bir yönetici bu bağlantılardan birini açmadıkça web sitesiyle bağlantı kurulmaz.

## Dil desteği

Kaynak dil İngilizcedir ve pakette Türkçe çeviri bulunur. Yeni çeviriler [WordPress.org çeviri projesi](https://translate.wordpress.org/projects/wp-plugins/ozd-imagefilex/) üzerinden katkı olarak sunulabilir.

## Belgeler ve destek

- [WordPress.org eklenti sayfası](https://wordpress.org/plugins/ozd-imagefilex/)
- [ImageFileX web uygulaması](https://www.imagefilex.com/)
- [Yardım](https://www.imagefilex.com/sayfa.php?sayfa=yardim)
- [Sık sorulan sorular](https://www.imagefilex.com/sayfa.php?sayfa=sss)
- [İletişim](https://www.imagefilex.com/sayfa.php?sayfa=iletisim)
- [WordPress.org destek forumu](https://wordpress.org/support/plugin/ozd-imagefilex/)

Hata bildirimi ve güvenlik açığı bildirimi hakkında bilgi için [CONTRIBUTING.md](CONTRIBUTING.md) ve [SECURITY.md](SECURITY.md) dosyalarını inceleyin.

## Lisans

OZD ImageFileX, GNU General Public License v2.0 veya üzeri ile lisanslanmıştır. Ayrıntılar için [LICENSE](LICENSE) dosyasını inceleyin.

Paketle birlikte sunulan yazı tiplerinin kaynak ve lisans bilgileri [THIRD-PARTY-LICENSES.txt](THIRD-PARTY-LICENSES.txt) dosyasında açıklanmıştır.

Telif hakkı (c) Sadık Özdoğan.

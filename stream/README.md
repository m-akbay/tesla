# TeslaStream

HTML, CSS, JavaScript ve Xtream isteklerini aynı alan adından ileten küçük bir PHP proxy'si kullanır. PHP curl eklentisi gerekir.

## Kurulum
1. ZIP içeriğini açın.
2. Dosyaları HTTPS sunan statik web alanınıza kopyalayın (ör. Apache document root altında `/teslastream/`).
3. Tesla tarayıcısında `https://alanadiniz/teslastream/` adresini açın.
4. Xtream sunucu adresi, kullanıcı adı ve şifrenizle bağlanın.

Veritabanı veya build adımı gerekmez. HLS.js CDN üzerinden yüklenir.

## CORS sınırlaması
Xtream API ve HLS/medya istekleri `proxy.php` üzerinden sunucudan sağlayıcıya gider; sağlayıcının tarayıcıya CORS izni vermesi gerekmez. Proxy aynı sağlayıcı alan adına giden istekleri kabul eder. Sağlayıcının kendisi erişimi engelliyorsa, TLS veya kimlik doğrulama şartları uyuşmuyorsa proxy bunu aşamaz.

## Güvenlik
Xtream bilgileri ve favoriler localStorage içinde tutulur; tarayıcı verileri silinene veya uygulama oturumu kapatana kadar kalır. Canlı TV listesi sağlayıcının `get.php` M3U playlist'inden alınır; kanalın playlist'te verilen doğrudan yayın URL'si PHP session içinde tutulur. Proxy oturumu PHP session çereziyle yönetilir. Yalnızca kişisel cihazda, HTTPS ile kullanın ve ortak cihazlarda oturumu kapatın.

## Kapsam
- Xtream login doğrulaması
- Canlı TV, film ve dizi katalogları
- Kategori filtreleme, arama, favoriler
- Dizi sezon/bölüm seçimi
- HLS.js ile m3u8 ve mpegts.js ile MPEG-TS canlı yayın oynatma
- Responsive, yatay Tesla ekranına uygun koyu arayüz

Sağlayıcıların Xtream API uyumluluğu, CORS ayarları ve stream uzantıları değişebilir. EPG ekranı, kanal zapping ve alternatif uzantı seçimi sonraki geliştirme adımlarıdır. Yalnızca erişim hakkınız olan yayınları kullanın; DRM koruması aşılmaz.

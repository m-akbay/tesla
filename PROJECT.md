# Tesla

Kişisel Tesla dashboard'u ve Xtream uyumlu medya sağlayıcıları için Stream arayüzü. Ana sayfa koyu temalıdır; Stream kataloğa canlı TV, film ve dizi başlıklarını getirir.

## Özellikler

- Tesla wordmark SVG'siyle kişisel ana sayfa
- Ana sayfadan Stream uygulamasına ve Stream'den ana sayfaya geçiş
- Canlı TV, film ve dizi katalogları
- Kategori filtreleme, arama ve favoriler
- Dizi sezonu ve bölüm seçimi
- HLS.js tabanlı video oynatma
- Xtream API ve medya isteklerini aynı alan adından ileten PHP proxy
- Xtream hesap bilgilerinin `localStorage` içinde kalıcı saklanması
- Mobil ve yatay ekranlar için koyu, uyumlu arayüz

## Gereksinimler

- DDEV ve Docker
- DDEV web konteynerinde PHP cURL eklentisi
- Xtream API bilgileri veren ve kullanım izniniz olan bir sağlayıcı

Uygulamada veritabanı veya derleme adımı kullanılmaz. HLS.js CDN'den yüklenir.

## Yerelde çalıştırma

Proje kökünde:

```bash
ddev start
```

- Ana sayfa: `https://tesla.ddev.site/`
- Stream: `https://tesla.ddev.site/stream/`

## Stream bağlantısı

Stream sayfasında sağlayıcının sunucu adresini, kullanıcı adını ve şifresini girin. Başarılı bağlantıdan sonra bilgiler bu tarayıcıdaki `localStorage` içinde saklanır ve sonraki açılışta yeniden bağlanmak için kullanılır. Oturumu kapatma düğmesi saklanan hesap bilgisini siler.

## CORS ve PHP proxy

Tarayıcı Xtream API'sine ve yayınlara doğrudan bağlanmadığı için sağlayıcının tarayıcıya CORS izni vermesi gerekmez. İstekler `stream/proxy.php` üzerinden sunucudan sağlayıcıya iletilir. Proxy kaynak adreslerini oturumdaki sağlayıcı sunucusuyla sınırlar ve HLS manifestlerindeki medya adreslerini de proxy üzerinden geçirir.

Proxy, sağlayıcı erişim kısıtlamalarını veya DRM korumasını aşmaz. Sağlayıcı sunucu tarafındaki bağlantıyı reddederse, TLS/kimlik doğrulama şartları uyuşmazsa ya da akış biçimi uyumlu değilse oynatma çalışmayabilir. Proxy yayın verisini sunucudan geçirir; kendi sunucunuzun bant genişliği kullanılır.

## Güvenlik ve gizlilik

- Xtream kullanıcı adı ve şifresi `localStorage`'da saklanır; uygulama oturumu PHP session çereziyle yönetilir.
- Yalnızca kişisel cihazınızda ve HTTPS üzerinden kullanın. Ortak cihazlarda oturumu kapatın ve gerekirse tarayıcı verilerini temizleyin.
- Proxy sağlayıcı adresine ve hesabınıza erişim için kullanılır; projeyi herkese açık bir sunucuya koymadan önce erişimi kısıtlamayı değerlendirin.
- Yalnızca erişim hakkınız olan yayınları kullanın. DRM koruması aşılmaz.

## Dosya yapısı

```text
.
├── index.html          # Kişisel ana sayfa
├── home.css            # Ana sayfa tasarımı
├── .ddev/config.yaml   # DDEV proje ayarları
└── stream/
    ├── index.html      # Stream arayüzü
    ├── style.css       # Stream arayüzü stilleri
    ├── app.js          # Katalog, favoriler ve oynatıcı davranışı
    └── proxy.php       # Xtream API ve medya proxy'si
```

# 2. Adım Adım Kurulum ve Yapılandırma

Bu rehber, mevcut bir Symfony 8.2 (veya 7.4+) projesine `LiveUX\PosBundle` paketini sıfırdan kurmanız için gereken tüm adımları sırasıyla anlatır.

---

## Gereksinimler

- **PHP:** 8.4 veya üzeri
- **PHP Eklentileri:** `openssl`, `json`, `mbstring`, `simplexml`, `dom`, `libxml`, `filter`
- **Symfony:** 7.4 veya 8.2+
- **Veritabanı:** Doctrine ORM 3.8+ ve Doctrine DBAL 4.0+ (MySQL, MariaDB, PostgreSQL veya testlerde SQLite)
- **Ön Yüz:** Symfony AssetMapper + Stimulus Bundle + Twig Component (Tailwind v4 / Shadcn ile uyumlu)

---

## Adım 1: Paketi Projeye Ekleyin

### Seçenek A: Yerel Klasörden Geliştirme (Monorepo / WAMP ortamı)

Ana projenizin `composer.json` dosyasında `repositories` bölümüne yerel yolu ekleyin:

```json
{
    "repositories": [
        {
            "type": "path",
            "url": "../../liveux/pos-bundle",
            "options": {
                "symlink": true
            }
        }
    ]
}
```

Ardından Composer ile kurun:

```bash
composer require liveux/pos-bundle:@dev
```

### Seçenek B: Doğrudan PSR-4 Autoload ile (Mevcut LiveUX projeleri gibi)

`composer.json` içindeki `autoload.psr-4` alanına ekleyin ve gerekli bağımlılıkları (`mews/pos`, `nyholm/psr7`) kurun:

```json
{
    "autoload": {
        "psr-4": {
            "LiveUX\\PosBundle\\": "../../liveux/pos-bundle/src/"
        }
    }
}
```

```bash
composer require mews/pos:^2.0 nyholm/psr7:^1.8
composer dump-autoload
```

---

## Adım 2: Bundle'ı Kaydedin

`config/bundles.php` dosyasını açın ve `PosBundle` satırını ekleyin:

```php
<?php

return [
    // ... diğer bundle'lar
    LiveUX\PosBundle\PosBundle::class => ['all' => true],
];
```

---

## Adım 3: Ortam Değişkenlerini Tanımlayın (`.env.local`)

POS kimlik bilgilerini AES-256-GCM ile şifrelemek ve 3D Secure callback URL'lerini imzalamak için `.env.local` dosyanıza en az 32 karakterlik rastgele gizli anahtarlar ekleyin:

```dotenv
# POS kimlik bilgilerini AES-256-GCM ile şifrelemek için anahtar
# ÖNEMLİ: Bu anahtarı yedekleyin. Değiştirirseniz veritabanındaki şifreli POS şifreleri çözülemez.
POS_ENCRYPTION_KEY="buraya-en-az-32-karakterlik-rastgele-gizli-anahtar-yazin"

# 3D Secure callback URL HMAC-SHA256 imza anahtarı
POS_CALLBACK_SECRET="buraya-farkli-32-karakterlik-callback-imza-anahtari-yazin"
```

> **İpucu:** Yeni rastgele anahtar üretmek için terminalde şu komutu çalıştırabilirsiniz:
> ```bash
> php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
> ```
> Bu iki değişken tanımlanmazsa paket varsayılan olarak Symfony'nin `%kernel.secret%` (`APP_SECRET`) değerini kullanır. Üretim ortamında ayrı anahtar kullanmanız önerilir.

---

## Adım 4: Paket Yapılandırmasını Oluşturun

`config/packages/liveux_pos.yaml` dosyasını oluşturun:

```yaml
liveux_pos:
    # Şifreleme ve callback imzalama anahtarları
    encryption_key: '%env(default:kernel.secret:POS_ENCRYPTION_KEY)%'
    callback_secret: '%env(default:kernel.secret:POS_CALLBACK_SECRET)%'

    # Host uygulamanızdaki sipariş tutar doğrulayıcı servis (Adım 5'te yazacağız)
    order_context_provider: App\Odeme\SiparisBaglamSaglayici

    # Önbellek, dağıtık kilit ve HTTP istemcisi
    cache_pool: cache.app
    lock_factory: lock.default.factory
    http_client: http_client

    # İsteğe bağlı hız sınırlayıcı (BIN sorgusu ve ödeme başlatma koruması)
    # rate_limiter: limiter.pos_odeme

    # Opsiyonel Admin Paneli rotaları için gereken rol
    admin_role: ROLE_ADMIN

    # Doctrine ORM 3.8 otomatik entity eşlemesi (5 tablo otomatik tanınır)
    doctrine:
        auto_mapping: true

    # PayTR, iyzico ve ParamPOS aracı sürücüleri (yalnızca fallback isterseniz true yapın)
    intermediaries:
        enabled: false

    # Geliştirme/test ortamında yerel simülatörü etkinleştirir (prod ortamında false kalmalıdır)
    enable_mock_adapter: '%kernel.debug%'

    # Taksit ve B2B ticari kart genel anahtarları
    installments:
        enabled: true
        commercial_enabled: true

    # 3D Secure ayarları
    three_ds:
        default_mode: auto         # auto | modal_iframe | full_page
        attempt_ttl: 900           # Ödeme denemesi ömrü (saniye - 15 dk)
        ephemeral_card_ttl: 300    # PayFlex V4 uçucu şifreli kart kasası (saniye - 5 dk)
        mobile_breakpoint_px: 640  # Bu genişliğin altında otomatik Tam Sayfa 3DS açılır
        iframe_timeout_ms: 15000   # Iframe açılmazsa "Tam Sayfada Devam Et" çubuğunu gösterme süresi

    # Aynı gün iptal (Void) gün sonu kesimi
    settlement:
        timezone: Europe/Istanbul
        cutoff_time: '23:55'

    # BIN önbellek süresi (saniye)
    bin:
        cache_ttl: 3600

    # Ödeme bileşeni görsel teması
    widget:
        skin: shadcn               # shadcn | default | minimal | unstyled
        theme: auto                # auto | light | dark
```

### Tüm Yapılandırma Anahtarları Özeti

| Anahtar | Varsayılan | Açıklama |
| :--- | :--- | :--- |
| `encryption_key` | `%kernel.secret%` | POS kimlik bilgilerini AES-256-GCM ile şifreler. En az 16 karakter olmalıdır. |
| `callback_secret` | `%kernel.secret%` | 3DS dönüş URL'sini HMAC-SHA256 ile imzalar. |
| `order_context_provider` | `null` | Sipariş referansını yetkili tutara çeviren servisiniz (`OrderContextProviderInterface`). |
| `account_provider` | `DoctrinePosAccountProvider` | POS hesaplarını okuyan sağlayıcı. İstenirse kendi sağlayıcınızla değiştirilebilir. |
| `cache_pool` | `cache.app` | BIN önbelleği ve PayFlex V4 uçucu kart kasası havuzu. |
| `lock_factory` | `lock.default.factory` | Callback replay ve eşzamanlı çift iade kilidi. |
| `rate_limiter` | `null` | BIN sorgusu ve ödeme başlatma için isteğe bağlı `RateLimiterFactory`. |
| `intermediaries.enabled` | `false` | `true` yapılırsa PayTR, iyzico ve ParamPOS adaptörleri kaydedilir. |
| `enable_mock_adapter` | `%kernel.debug%` | Yerel geliştirme simülatörünü açar. Canlı ortamda mutlaka `false` olmalıdır. |
| `installments.enabled` | `true` | Tüm taksit motorunun ana şalteri. |
| `installments.commercial_enabled` | `true` | B2B ticari kart taksit kurallarının ana şalteri. |

---

## Adım 5: Rotaları Ekleyin

`config/routes/liveux_pos.yaml` dosyasını oluşturun:

```yaml
# Zorunlu genel ödeme uç noktaları (BIN sorgu, 3DS başlatma ve session-bağımsız callback)
liveux_pos_public:
    resource: '@PosBundle/config/routes.php'
    prefix: /_pos

# İsteğe bağlı: Hazır Shadcn Admin Paneli ekranları
liveux_pos_admin:
    resource: '@PosBundle/config/routes_admin.php'
    prefix: /panel/pos
```

Bu tanımlama ile açılan adresler:
- `POST /_pos/bin-sorgula` (`liveux_pos_bin_sorgula`)
- `POST /_pos/baslat` (`liveux_pos_odeme_baslat`)
- `POST|GET /_pos/callback/{token}/{imza}` (`liveux_pos_3ds_callback`, `stateless`)
- Opsiyonel admin rotaları: `/panel/pos/hesaplar`, `/panel/pos/hesaplar/yeni`, `/panel/pos/hesaplar/{id}/taksitler`, `/panel/pos/islemler`

---

## Adım 6: Güvenlik (Firewall) Kurallarını Ayarlayın

**Kritik kural:** Banka sunucusu 3D Secure doğrulaması bitince `/_pos/callback/...` adresine **giriş yapmamış (cookie'siz)** bir `POST` isteği gönderir. Bu yolun oturum veya login yönlendirmesi olmadan erişilebilir olması şarttır.

`config/packages/security.yaml` dosyanızda:

```yaml
security:
    firewalls:
        # 3D Secure banka dönüşü tamamen oturumsuz (stateless) çalışmalıdır
        pos_callback:
            pattern: ^/_pos/callback/
            security: false

        # ... diğer firewall'larınız (panel, main vb.)

    access_control:
        # Opsiyonel Admin Paneli rotaları yalnızca yöneticilere açık olsun
        - { path: ^/panel/pos, roles: ROLE_ADMIN }
        # BIN sorgulama ve ödeme başlatma (misafir alışveriş varsa PUBLIC_ACCESS, sadece üye ise ROLE_USER)
        - { path: ^/_pos/bin-sorgula, roles: PUBLIC_ACCESS }
        - { path: ^/_pos/baslat, roles: PUBLIC_ACCESS }
```

---

## Adım 7: Veritabanı Tablolarını Oluşturun (Migration)

`liveux_pos.doctrine.auto_mapping: true` ayarı sayesinde Doctrine şu 5 tabloyu otomatik tanır:
- `liveux_pos_hesap`: POS hesapları ve AES-256-GCM şifreli kimlik bilgileri
- `liveux_pos_taksit_oran`: Taksit oranları, vade farkı ve ticari kart kuralları
- `liveux_pos_bin`: 6 ve 8 haneli yerel Türkiye BIN tablosu
- `liveux_pos_odeme_deneme`: Ödeme denemeleri (UUIDv7, HMAC imza, durum, iade tutarları)
- `liveux_pos_islem_log`: Değişmez (append-only) işlem denetim günlüğü

Migration dosyasını üretip veritabanına uygulayın:

```bash
php bin/console make:migration
php bin/console doctrine:migrations:migrate
```

---

## Adım 8: Yerel BIN Tablosunu Doldurun ve Kurulumu Doğrulayın

Yerleşik Türkiye banka BIN kataloğunu veritabanına yükleyin:

```bash
php bin/console liveux:pos:bin-sync
```

Tüm kurulumun eksiksiz çalıştığını tek komutla denetleyin:

```bash
php bin/console liveux:pos:doctor
```

`AES-256-GCM Şifreleme: Tamam` ve `Yerel BIN Kayıtları` satırlarını yeşil gördüğünüzde kurulum tamamlanmıştır.

---

Sonraki bölüm: [3. Desteklenen Bankalar, Kimlik Bilgileri ve Şifreleme](03-bankalar-ve-kimlik-bilgileri.md)

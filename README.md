<p align="center">
  <a href="https://github.com/LiveUX/PosBundle/actions/workflows/ci.yml"><img src="https://img.shields.io/github/actions/workflow/status/LiveUX/PosBundle/ci.yml?style=for-the-badge&logo=githubactions&logoColor=white&label=CI%20Durumu" alt="CI Durumu"></a>
  <a href="https://symfony.com"><img src="https://img.shields.io/badge/Symfony-7.4%20%7C%208.2%2B-000000?style=for-the-badge&logo=symfony" alt="Symfony 7.4 | 8.2+"></a>
  <a href="https://www.php.net"><img src="https://img.shields.io/badge/PHP-8.4%2B-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.4+"></a>
  <a href="https://www.doctrine-project.org"><img src="https://img.shields.io/badge/Doctrine_ORM-3.8%2B-FC6A31?style=for-the-badge&logo=doctrine&logoColor=white" alt="Doctrine ORM 3.8+"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/Lisans-MIT-10B981?style=for-the-badge" alt="MIT Lisansı"></a>
</p>

# LiveUX PosBundle

**Symfony 8.2+**, **PHP 8.4+**, **Doctrine ORM 3.8+** ve **AssetMapper / Stimulus / Tailwind v4 (Shadcn tasarım dili)** için geliştirilmiş yerel Türkiye Çoklu Sanal POS, Akıllı BIN Yönlendirme ve Taksit paketidir.

> **Detaylı Adım Adım Kılavuz:** Hiç bilmeyenler için sıfırdan hazırlanan tüm Türkçe rehberlere [docs/README.md](docs/README.md) sayfasından ulaşabilirsiniz.

---

## Temel Özellikler

- **Doğrudan Banka Sanal POS (%0 Aracı Komisyonu):** `mews/pos` 2.0 çekirdeğini `PosGatewayAdapterInterface` arkasında sarmalar. Garanti BBVA (GVPS), İş Bankası, Akbank (Yeni POS ve EST), Ziraat Bankası (EST ve PayFlex), Halkbank, TEB, QNB Bank (PayFor ve EST), Yapı Kredi (PosNet), VakıfBank (PayFlex VPOS 7/24 ve Ortak Ödeme), Kuveyt Türk, DenizBank (InterVPOS), Şekerbank, Albaraka, Vakıf Katılım ve Ziraat Katılım desteklenir.
- **Opsiyonel Aracı Yedek (Fallback) Desteği:** `liveux_pos.intermediaries.enabled: true` ayarı açıldığında PayTR, iyzico ve ParamPOS sürücüleri yedek POS olarak kullanılabilir.
- **AES-256-GCM Şifreli Dinamik Yönetim:** Tüm POS kimlik bilgileri (`merchantId`, `terminalId`, `username`, `password`, `storeKey`) hesap koduna bağlı AAD ile OpenSSL AES-256-GCM olarak `liveux_pos_hesap` tablosunda saklanır.
- **6 ve 8 Haneli Yerel BIN + Akıllı Yönlendirme:** Kartın ilk 6 veya 8 hanesinden banka, kart ailesi (Bonus, World, Maximum, Axess, Paraf, CardFinans, Sağlam Kart, Bankkart Combo), kart tipi (`CREDIT` / `DEBIT` / `PREPAID`) ve ticari kart (`ticariKart`) bilgisi çözülür. Eşleşen aktif banka POS'una, yoksa varsayılan yedek POS'a yönlendirilir.
- **Kuruş Hassasiyetli Taksit, Vade Farkı ve B2B Ticari Kart Motoru:** Tüm hesaplamalar `int` kuruş üzerinden yapılır. Taksit açık/kapalı, minimum tutar, vade farkını müşteriye yansıtma veya firmanın karşılaması ve ticari kart kuralları POS bazlı yönetilir.
- **3D Secure Modal (Iframe) + Otomatik Tam Sayfa Fallback:** Masaüstünde Shadcn `<dialog>` içinde `<iframe name="pos_3ds_frame">` ve sıkı same-origin `window.parent.postMessage` köprüsü kullanılır. Dar mobil ekranlarda veya iframe kısıtı olan bankalarda otomatik tam sayfa yönlendirmesine geçilir.
- **Session/Cookie Bağımsız 3DS Callback:** Callback uç noktası `stateless` olarak tanımlıdır. Chrome `SameSite=Lax` nedeniyle oturum çerezi düşse bile `OdemeDeneme` UUIDv7 anahtarı, HMAC-SHA256 imza doğrulaması (`hash_equals`) ve `symfony/lock` idempotency kilidi üzerinden işlem tamamlanır.
- **Kart ve CVV Koruması:** Kart numarası ve CVV yalnızca bellek içinde işlenir, veritabanına ve loglara asla yazılmaz. Veritabanında yalnızca maskeli ilk 6 + son 4 hane (`454360******1234`) saklanır.
- **Tek Tıkla İptal (Void), Tam İade ve Kısmi İade:** Aynı gün içindeki tam tutarlı işlemlerde otomatik `Void`, gün sonu sonrasında veya kısmi tutarlarda `Refund` / `Partial Refund` çalışır. Tüm hareketler değişmez (`readOnly`) `PosIslemLog` tablosuna yazılır ve Symfony olayları (`PosOdemeBasariliEvent`, `PosOdemeBasarisizEvent`, `PosIadeTamamlandiEvent`) fırlatılır.

---

## Hızlı Kurulum

```bash
composer require liveux/pos-bundle
```

> Packagist yayını öncesinde doğrudan GitHub deposundan kurmak için `composer.json` dosyanıza `repositories` kaydı ekleyebilirsiniz:
> ```json
> {
>     "repositories": [
>         { "type": "vcs", "url": "https://github.com/LiveUX/PosBundle" }
>     ]
> }
> ```

Kurulum sonrası migration oluşturup yerel BIN tablosunu doldurun ve sistemi denetleyin:

```bash
php bin/console make:migration
php bin/console doctrine:migrations:migrate
php bin/console liveux:pos:bin-sync
php bin/console liveux:pos:doctor
```

Ödeme sayfasına Shadcn ödeme bileşenini ekleyin:

```twig
<twig:LiveUX:Pos:CheckoutForm
    siparisReferansi="{{ siparis.siparisNo }}"
    :tutarKurus="siparis.toplamTutarKurus"
    paraBirimi="TRY"
/>
```

---

## Dokümantasyon Bölümleri

| Bölüm | İçerik |
| :--- | :--- |
| [1. Temel Kavramlar](docs/01-temel-kavramlar.md) | Hiç bilmeyenler için Sanal POS, BIN, 3D Secure akış şeması, `SameSite=Lax`, kuruş hesabı ve Void/İade farkları |
| [2. Kurulum ve Yapılandırma](docs/02-kurulum-ve-yapilandirma.md) | Sıfırdan kurulum, `liveux_pos.yaml`, rotalar, `security.yaml` firewall, migration ve `liveux:pos:doctor` |
| [3. Bankalar ve Kimlik Bilgileri](docs/03-bankalar-ve-kimlik-bilgileri.md) | 19 banka için alan adı eşleştirme tablosu, PayTR/iyzico/ParamPOS fallback, `mock` test kartları ve AES-256-GCM |
| [4. Akıllı Yönlendirme, BIN ve Taksit](docs/04-akilli-yonlendirme-bin-ve-taksit.md) | 6-8 haneli BIN, harici JSON içe aktarma, yönlendirme karar ağacı, vade farkı ve ticari kart kuralları |
| [5. Ödeme Ekranı ve 3DS Modal](docs/05-odeme-ekrani-ve-3ds-modal.md) | `OrderContextProviderInterface`, AssetMapper/Stimulus, `<twig:LiveUX:Pos:CheckoutForm>`, fallback ve JSON API |
| [6. Olaylar, İptal/İade ve Loglar](docs/06-olaylar-iptal-iade-ve-loglar.md) | `PosOdemeBasariliEvent`, `PosOdemeBasarisizEvent`, `PosIadeTamamlandiEvent`, `PosTransactionManager` ve `PosIslemLog` |
| [7. Admin Paneli, CLI, Profiler ve Sorun Giderme](docs/07-admin-paneli-cli-profiler-ve-sorun-giderme.md) | Admin ekranları, şablon ezme, 4 CLI komutu, Web Profiler ve 10 yaygın sorunun çözümü |

---

## Kalite Doğrulama Komutları

```bash
composer qa
```

`composer qa` sırasıyla `composer validate --strict`, PHP-CS-Fixer, PHPStan Seviye 10, PHPUnit ve Node.js Stimulus birim testlerini çalıştırır.

## Lisans

Bu paket [MIT Lisansı](LICENSE) ile lisanslanmıştır.

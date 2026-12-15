# 5. Ödeme Ekranı, 3D Secure Modal ve Otomatik Fallback

Bu rehber, sitenizin ödeme (checkout) sayfasına Shadcn tasarım diline uyumlu kart formunu nasıl ekleyeceğinizi ve 3D Secure doğrulama akışını nasıl yöneteceğinizi gösterir.

---

## Adım 1: Sunucu Tarafı Sipariş Doğrulayıcısı (`OrderContextProviderInterface`)

Güvenlik gereği ödeme tutarı asla tarayıcıdaki HTML input'undan okunmaz. Kötü niyetli bir kullanıcı tarayıcıda tutarı `1 TL` olarak değiştirse bile sunucu tutarı doğrudan veritabanındaki siparişten alır.

Uygulamanızda `OrderContextProviderInterface` sözleşmesini uygulayan bir servis oluşturun:

```php
<?php

declare(strict_types=1);

namespace App\Odeme;

use App\Repository\SiparisRepository;
use LiveUX\PosBundle\Contract\OrderContextProviderInterface;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Model\OrderContext;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class SiparisBaglamSaglayici implements OrderContextProviderInterface
{
    public function __construct(
        private SiparisRepository $siparisRepository,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function resolveOrderContext(string $orderReference): ?OrderContext
    {
        $siparis = $this->siparisRepository->findOneBy(['siparisNo' => $orderReference]);

        // Sipariş yoksa veya zaten ödendiyse null döndürerek ödemeyi reddedin
        if ($siparis === null || $siparis->odendiMi()) {
            return null;
        }

        return new OrderContext(
            orderReference: $siparis->getSiparisNo(),
            amountMinor: $siparis->getToplamTutarKurus(), // Örn: 149900 (1.499,00 TL)
            currency: Currency::TRY,
            customerEmail: $siparis->getMusteriEposta(),
            customerName: $siparis->getMusteriAdSoyad(),
            customerPhone: $siparis->getMusteriTelefon(),
            customerAddress: $siparis->getFaturaAdresi(),
            successReturnUrl: $this->urlGenerator->generate('odeme_basarili', ['siparisNo' => $siparis->getSiparisNo()]),
            failReturnUrl: $this->urlGenerator->generate('odeme_basarisiz', ['siparisNo' => $siparis->getSiparisNo()]),
            basketItems: [
                [
                    'name' => 'Sipariş #' . $siparis->getSiparisNo(),
                    'unitPriceMinor' => $siparis->getToplamTutarKurus(),
                    'quantity' => 1,
                    'category' => 'Genel',
                ],
            ],
            metadata: [
                'siparisId' => $siparis->getId(),
            ],
        );
    }
}
```

Bu servisi `config/packages/liveux_pos.yaml` dosyasına tanıtın:

```yaml
liveux_pos:
    order_context_provider: App\Odeme\SiparisBaglamSaglayici
```

---

## Adım 2: Ön Yüz Varlıklarını (AssetMapper + Stimulus) Etkinleştirin

Paket `PosBundle::prependExtension()` içinde AssetMapper yollarını (`@liveux/pos-bundle/controllers` ve `@liveux/pos-bundle/styles`) otomatik olarak kaydeder.

Projenizde Stimulus denetleyicisi `assets/controllers.json` üzerinden otomatik keşfedilmiyorsa `assets/stimulus_bootstrap.js` içine şu satırı eklemeniz yeterlidir:

```javascript
import PosCheckoutController from '@liveux/pos-bundle/controllers/pos_checkout_controller.js';
import '@liveux/pos-bundle/styles/pos.css';

app.register('liveux--pos-checkout', PosCheckoutController);
```

---

## Adım 3: Twig Bileşenini Ödeme Sayfanıza Yerleştirin

```twig
{# templates/odeme/sayfa.html.twig #}
{% extends 'base.html.twig' %}

{% block body %}
    <div class="mx-auto max-w-xl py-8">
        <twig:LiveUX:Pos:CheckoutForm
            siparisReferansi="{{ siparis.siparisNo }}"
            :tutarKurus="siparis.toplamTutarKurus"
            paraBirimi="TRY"
            skin="shadcn"
            theme="auto"
            butonMetni="Güvenli Ödeme Yap"
        />
    </div>
{% endblock %}
```

### Bileşen Parametreleri

| Parametre | Zorunlu | Varsayılan | Açıklama |
| :--- | :---: | :--- | :--- |
| `siparisReferansi` | Evet | `''` | `OrderContextProviderInterface` tarafında doğrulanacak sipariş kodu. |
| `tutarKurus` | Evet | `0` | Ekranda gösterilen ve BIN taksit tablosunu hesaplayan kuruş tutarı. (Gerçek çekim sunucudaki tutardan yapılır.) |
| `paraBirimi` | Hayır | `'TRY'` | `TRY`, `USD`, `EUR` veya `GBP`. |
| `posKodu` | Hayır | `null` | Akıllı BIN yönlendirmesini atlayıp belirli bir POS hesabını zorlamak için (genelde boş bırakılır). |
| `skin` | Hayır | `'shadcn'` | `shadcn`, `default`, `minimal`, `unstyled`. `shadcn` modu projenizdeki `--card`, `--border`, `--primary`, `--foreground`, `--radius` Tailwind v4 değişkenlerini otomatik devralır. |
| `theme` | Hayır | `'auto'` | `auto`, `light`, `dark`. `auto` modunda `.dark` sınıfına otomatik uyum sağlar. |
| `butonMetni` | Hayır | `'Güvenli Ödeme Yap'` | Ödeme butonunun metni. |

---

## 3D Secure Modal (Iframe) ve Otomatik Tam Sayfa Fallback Nasıl Çalışır?

1. **Masaüstü (`MODAL_IFRAME` veya `AUTO`):**
   - Kullanıcı "Güvenli Ödeme Yap" butonuna bastığında tarayıcıdaki `<dialog>` penceresi açılır ve içindeki `<iframe name="pos_3ds_frame">` hedefine bankanın 3D Secure formu gönderilir.
   - Kullanıcı SMS şifresini onayladığında banka `/_pos/callback/{token}/{imza}` adresine döner.
   - Bu adres, yalnızca kesin `window.location.origin` hedefine `window.parent.postMessage` gönderen hafif bir köprü sayfası (`iframe_bridge.html.twig`) döner.
   - Stimulus denetleyicisi gelen mesajın hem `origin` değerini hem de aktif `denemeId` anahtarını doğrular, modalı kapatır, `liveux:pos:sonuc` DOM olayını yayınlar ve `successReturnUrl` / `failReturnUrl` adresine yönlendirir.
2. **Dar Mobil Ekran Fallback:**
   - Ekran genişliği `mobile_breakpoint_px` (varsayılan `640px`) altındaysa hem sunucu hem istemci otomatik olarak **Tam Sayfa (`FULL_PAGE`)** moduna geçer.
3. **Banka `X-Frame-Options` Engeli Koruması:**
   - Bazı bankaların 3D sayfaları iframe içinde açılmayı engelleyebilir. POS hesabının ayarından **"3D Secure Modu: Tam Sayfa Yönlendirme"** seçilebilir.
   - Modal modunda dahi banka ekranı `iframe_timeout_ms` (varsayılan 15 saniye) içinde yanıt vermezse pencerenin altında **"Banka ekranı açılmadıysa tam sayfada devam et"** çubuğu belirir ve kullanıcı tek tıkla tam sayfadan devam edebilir.

### JavaScript Tarafında Ödeme Sonucunu Dinleme

Eğer `successReturnUrl` tanımlamadıysanız veya yönlendirmeden önce özel bir arayüz güncellemesi yapmak istiyorsanız `liveux:pos:sonuc` olayını dinleyebilirsiniz:

```javascript
document.addEventListener('liveux:pos:sonuc', (event) => {
    const { basarili, denemeId, siparisReferansi, mesaj } = event.detail;
    if (basarili) {
        console.info('Ödeme tamamlandı:', siparisReferansi, denemeId);
    } else {
        console.warn('Ödeme başarısız:', mesaj);
    }
});
```

---

## Kendi Özel Ödeme Formunuzla JSON API Kullanımı

Hazır Twig bileşenini kullanmak istemiyorsanız aynı JSON uç noktalarını kendi Vue/React/LiveComponent ekranınızdan doğrudan çağırabilirsiniz:

1. **BIN ve Taksit Sorgusu (`POST /_pos/bin-sorgula`):**
   ```json
   {
       "bin": "42822010",
       "tutar_kurus": 149900,
       "para_birimi": "TRY"
   }
   ```
2. **Ödeme Başlatma (`POST /_pos/baslat`):**
   - `X-CSRF-Token` başlığına (veya `_token` alanına) `liveux_pos_checkout` kimlikli Symfony CSRF token'ı eklenir.
   - Gövde: `siparis_referansi`, `kart_no`, `kart_sahibi`, `son_kullanma_ay`, `son_kullanma_yil`, `cvv`, `taksit`, `ekran_genisligi`.
   - Dönen `ucDs` nesnesindeki `resolvedMode`, `gatewayUrl`, `method`, `inputs` (veya `rawHtml`) alanlarıyla banka 3D formunu açarsınız.

---

Sonraki bölüm: [6. Symfony Olayları, İptal (Void), İade ve İşlem Günlüğü](06-olaylar-iptal-iade-ve-loglar.md)

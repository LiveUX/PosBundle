# 4. Akıllı BIN Yönlendirme, Taksit ve Ticari Kart Motoru

Bu rehber, müşterinin girdiği kart numarasından hangi banka POS'unun seçildiğini, yerel BIN tablosunun nasıl güncelleneceğini ve taksit / vade farkı / ticari kart kurallarının nasıl çalıştığını açıklar.

---

## 1. Yerel 6 ve 8 Haneli BIN Çözümleme

`BinResolver` servisi kartın ilk 6 veya 8 hanesini şu sırayla çözer:

1. **PSR-6 Önbellek (`cache.app`):** Aynı BIN daha önce sorgulandıysa veritabanına gitmeden milisaniyeler içinde döner.
2. **Yerel Veritabanı (`liveux_pos_bin`):** Önce tam **8 haneli** eşleşme aranır (ör. `42822010`), bulunmazsa **6 haneli** öneke (`428220`) düşülür.
3. **Özel Dış Sağlayıcılar (isteğe bağlı):** `BinProviderInterface` uygulayan kendi servisiniz varsa otomatik olarak zincire katılır.
4. **Yerleşik Türkiye Kataloğu:** Veritabanı boşsa veya kayıt yoksa yerleşik çekirdek Türkiye BIN kataloğuna bakılır.
5. **Eşleşmeme Durumu:** Kart yabancı veya bilinmeyen bir BIN ise ödeme kesilmez; kart şeması (`VISA`, `MASTERCARD`, `TROY`, `AMEX`) algılanır ve varsayılan yedek POS'a yönlendirilir.

### Yerel BIN Tablosunu Harici JSON Dosyasından Güncelleme

Bankanızdan veya BKM'den aldığınız güncel BIN listesini JSON formatında veritabanına aktarabilirsiniz:

```json
[
    {
        "bin": "45436010",
        "banka_kodu": "0064",
        "banka_adi": "Türkiye İş Bankası",
        "kart_ailesi": "maximum",
        "kart_tipi": "CREDIT",
        "kart_markasi": "VISA",
        "ticari_kart": true,
        "ulke_kodu": "TR"
    },
    {
        "bin": "540061",
        "banka_kodu": "0067",
        "banka_adi": "Yapı Kredi",
        "kart_ailesi": "world",
        "kart_tipi": "CREDIT",
        "kart_markasi": "MASTERCARD",
        "ticari_kart": false,
        "ulke_kodu": "TR"
    }
]
```

İçe aktarma komutu:

```bash
php bin/console liveux:pos:bin-sync --dosya=/yol/guncel-bin-listesi.json
```

### Özel Harici BIN Sağlayıcısı Yazmak

Kendi API veya banka BIN sorgu servisinizi zincire eklemek için `BinProviderInterface` uygulamanız yeterlidir. Paket bunu otomatik algılar (`liveux_pos.bin_provider` etiketi):

```php
<?php

declare(strict_types=1);

namespace App\Odeme;

use LiveUX\PosBundle\Contract\BinProviderInterface;
use LiveUX\PosBundle\Model\BinInfo;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('liveux_pos.bin_provider', ['priority' => 50])]
final readonly class HariciBinSaglayici implements BinProviderInterface
{
    public function lookup(string $bin): ?BinInfo
    {
        // Dış servisinizden yanıt alın; bulamazsanız null döndürün
        return null;
    }
}
```

---

## 2. Akıllı POS Yönlendirme Karar Ağacı (`SmartPosRouter`)

```mermaid
flowchart TD
    A["BIN Bilgisi Geldi (Banka, Kart Ailesi, Tip, Ticari)"] --> B{"Açık POS kodu istendi mi?"}
    B -- Evet --> C["İstenen aktif POS hesabını seç"]
    B -- Hayır --> D{"Kart ailesiyle eşleşen aktif POS var mı?"}
    D -- Evet --> E["Önceliği en yüksek POS'u seç (Doğrudan banka öncelikli)"]
    D -- Hayır --> F{"TCMB banka koduyla eşleşen aktif POS var mı?"}
    F -- Evet --> E
    F -- Hayır --> G{"Varsayılan Yedek (Fallback) POS tanımlı mı?"}
    G -- Evet --> H["Varsayılan yedek POS'u seç"]
    G -- Hayır --> I["PosRoutingException fırlat"]
```

**Önemli Kural:** Aynı öncelik değerine (`oncelik`) sahip iki aday POS varsa `SmartPosRouter`, `%0` aracı komisyonlu **doğrudan banka POS'unu** aracı POS'a (PayTR/iyzico/ParamPOS) göre her zaman öne alır.

---

## 3. Taksit, Vade Farkı ve B2B Ticari Kart Motoru (`InstallmentCalculator`)

Taksit motoru her zaman önce **Tek Çekim (1 Taksit, %0 vade farkı)** seçeneğini ekler, ardından şu kontrolleri sırayla uygular:

1. **Genel ve POS Şalteri:** `liveux_pos.installments.enabled` veya ilgili `PosHesap::$taksitAktif` değeri `false` ise yalnızca Tek Çekim döner.
2. **Kart Tipi Kontrolü:** Kart `DEBIT` (banka kartı) veya `PREPAID` (ön ödemeli) ise taksit otomatik kapatılır ve kullanıcıya açıklayıcı bilgi metni gösterilir.
3. **Minimum Taksit Tutarı:** Sepet tutarı `PosHesap::$minTaksitTutariKurus` değerinin altındaysa (ör. 100,00 TL = `10000` kuruş) yalnızca Tek Çekim döner.
4. **Vade Farkı Paylaşımı (`vadeFarkiMusteriyeYansit`):**
   - `false` (**Firma Karşılasın**): Müşteri sepet tutarını vade farksız öder (`toplamTutarKurus = bazTutarKurus`), komisyon `merchantFeeMinor` olarak raporlanır.
   - `true` (**Müşteriye Yansıt**): Komisyon tutarı sepet tutarına eklenir (`toplamTutarKurus = bazTutarKurus + customerFeeMinor`).
   - Her taksit satırında (`PosTaksitOran::$vadeFarkiMusteriyeYansitOverride`) bu ayarı tekil olarak ezebilirsiniz. Örneğin 2 ve 3 taksiti firma karşılayıp ("Vade Farksız"), 6 ve 9 taksitte vade farkını müşteriye yansıtabilirsiniz.

### Örnek Hesaplama (`100,00 ₺` = `10000` kuruş)

| Taksit | Komisyon Oranı | Ayar | Müşteri Vade Farkı | Firma Maliyeti | Toplam Çekim | Aylık Taksit |
| :---: | :---: | :--- | :---: | :---: | :---: | :---: |
| 1 | `%0,00` | Tek Çekim | `0,00 ₺` | `0,00 ₺` | `100,00 ₺` | `100,00 ₺` |
| 3 | `%2,45` | Firma Karşılasın | `0,00 ₺` | `2,45 ₺` | `100,00 ₺` | `33,33 ₺` |
| 3 | `%2,45` | Müşteriye Yansıt | `2,45 ₺` | `0,00 ₺` | `102,45 ₺` | `34,15 ₺` |

### B2B Ticari Kart Kuralları

Bir `PosHesap` altında aynı taksit sayısı için hem genel hem ticari kart kuralı tanımlanabilir:
- `bireyselGecerli = true, ticariGecerli = true, sadeceTicari = false`: Hem bireysel hem ticari kartlara uygulanır.
- `sadeceTicari = true`: Yalnızca BIN çözümünde `isCommercial === true` çıkan ticari kartlara uygulanır. Aynı taksit sayısında (ör. 3 taksit) hem genel hem `sadeceTicari` kuralı varsa **ticari kartta `sadeceTicari` kuralı öncelikli olarak genel kuralı ezer**.
- Ticari kart taksitlerini tamamen kapatmak için `liveux_pos.installments.commercial_enabled: false` veya POS bazında `PosHesap::$ticariKartTaksitAktif = false` ayarı yeterlidir.

---

Sonraki bölüm: [5. Ödeme Ekranı, 3D Secure Modal ve Otomatik Fallback](05-odeme-ekrani-ve-3ds-modal.md)

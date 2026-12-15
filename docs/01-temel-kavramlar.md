# 1. Temel Kavramlar (Hiç Bilmeyenler İçin)

Bu bölüm, daha önce hiç Türkiye banka Sanal POS entegrasyonu veya 3D Secure geliştirmesi yapmamış geliştiriciler için tüm kavramları sıfırdan ve günlük örneklerle açıklar.

---

## Sanal POS Nedir? Doğrudan Banka POS'u ile Ödeme Aracısı Farkı Nedir?

Fiziksel mağazadaki POS cihazının web sitenizdeki karşılığı **Sanal POS** sistemidir. Türkiye'de kredi veya banka kartıyla tahsilat yapmanın iki yolu vardır:

| Özellik | Doğrudan Banka Sanal POS'u | Ödeme Aracısı (PayTR, iyzico, ParamPOS) |
| :--- | :--- | :--- |
| **Aracı Komisyonu** | **%0** (yalnızca bankayla anlaştığınız oran ödenir) | Banka oranına ek aracı komisyonu uygulanır |
| **Para Hesaba Geçişi** | Doğrudan şirketinizin banka hesabına yatar | Aracı kuruluşun belirlediği valör sonunda aktarılır |
| **Teknik Zorluk** | Her bankanın kendi XML/JSON/Hash/3DS protokolü vardır | Tek bir ortak API sunar |
| **Bu Paketteki Rolü** | **Birincil hedef** (`mews/pos` çekirdeği üzerinde doğrudan bağlanır) | **Opsiyonel yedek (fallback)** olarak tek ayarla açılabilir |

`LiveUX\PosBundle`, farklı bankaların karmaşık XML ve hash protokollerini tek bir standart arayüz (`PosGatewayAdapterInterface`) arkasında toplar. Böylece aracı komisyonu ödemeden doğrudan kendi banka Sanal POS'larınıza bağlanabilir, isterseniz anlaşmanız olmayan kart aileleri için bir aracı POS'u yedek olarak tanımlayabilirsiniz.

---

## BIN Numarası, Kart Ailesi, Kart Tipi ve Ticari Kart Nedir?

Müşteri ödeme formuna kart numarasını yazmaya başladığında ilk **6 veya 8 hane** o kartın kimlik kartı gibidir. Bu öneke **BIN (Bank Identification Number)** denir.

> **Neden 6-8 hane?** Uluslararası kart şemaları (Visa, Mastercard, TROY) 2022 sonrasında 6 haneli BIN'lerden 8 haneli BIN'lere geçiş yaptı. Örneğin aynı bankanın `428220` ile başlayan kartları bireysel kredi kartı iken, `42822010` ile başlayan alt aralığı ticari kart olabilir. Bu paket önce tam 8 haneyi, eşleşmezse ilk 6 haneyi arar.

BIN çözümlendiğinde şu 4 bilgi ortaya çıkar:

1. **Banka:** Kartı çıkaran banka (ör. Garanti BBVA, Türkiye İş Bankası, Yapı Kredi, Akbank, Halkbank, QNB, Kuveyt Türk, Ziraat Bankası, VakıfBank, TEB, DenizBank).
2. **Kart Ailesi (Programı):** Türkiye'de taksit kampanyaları bankadan çok kart ailesine bağlıdır:
   - **Bonus** (Garanti BBVA, TEB, DenizBank, Şekerbank)
   - **World** (Yapı Kredi, VakıfBank, Albaraka)
   - **Maximum** (Türkiye İş Bankası)
   - **Axess** (Akbank)
   - **Paraf** (Halkbank)
   - **CardFinans** (QNB Bank)
   - **Sağlam Kart** (Kuveyt Türk)
   - **Bankkart Combo** (Ziraat Bankası)
3. **Kart Tipi:**
   - `CREDIT` (Kredi Kartı): Taksit yapılabilir.
   - `DEBIT` (Banka Kartı): Yalnızca tek çekim yapılabilir.
   - `PREPAID` (Ön Ödemeli Kart): Yalnızca tek çekim yapılabilir.
4. **Ticari Kart (`ticariKart` / `is_commercial`):** Şirket kredi kartıdır. Türkiye'de BDDK düzenlemeleri gereği bireysel ve ticari kartların taksit limitleri ile oranları farklı olabilir. Paket, ticari kartlar için ayrı kurallar tanımlamanıza izin verir.

### Akıllı BIN Yönlendirme Ne İşe Yarar?

Sitenizde hem Garanti POS'u (Bonus) hem İş Bankası POS'u (Maximum) tanımlıysa:
- Müşteri Bonus kart girdiğinde paket otomatik olarak **Garanti POS'unu** seçer ve Bonus taksitlerini gösterir.
- Müşteri Maximum kart girdiğinde paket otomatik olarak **İş Bankası POS'unu** seçer ve Maximum taksitlerini gösterir.
- Müşteri sizde POS'u bulunmayan bir bankanın kartını (örneğin Paraf) girerse paket ödemeyi **Varsayılan Yedek (Fallback) POS** olarak işaretlediğiniz hesaba yönlendirir.

---

## 3D Secure Nasıl Çalışır?

**3D Secure (3DS)**, kart sahibinin cep telefonuna gelen SMS şifresi veya mobil bankacılık onayıyla işlemin gerçek kart sahibi tarafından yapıldığını kanıtlayan güvenlik protokolüdür.

```mermaid
sequenceDiagram
    actor Musteri as Müşteri (Tarayıcı)
    participant Site as Siteniz (PosBundle)
    participant DB as Veritabanı (OdemeDeneme)
    participant Banka as Banka 3DS / Sanal POS

    Musteri->>Site: 1. Kartın ilk 6-8 hanesini girer
    Site-->>Musteri: 2. Banka, kart ailesi ve taksit tablosu döner
    Musteri->>Site: 3. Kart bilgisi + seçili taksitle "Öde" butonuna basar
    Note over Site: Kart numarası ve CVV yalnızca bellekte işlenir.<br/>Veritabanına ve loglara asla yazılmaz.
    Site->>DB: 4. OdemeDeneme kaydı oluşturur (UUIDv7 + HMAC imza + maskeli kart)
    Site->>Banka: 5. 3DS form verisi hazırlanır
    Site-->>Musteri: 6. Modal (Iframe) açılır veya dar ekranda Tam Sayfa yönlendirilir
    Musteri->>Banka: 7. SMS / Mobil onay kodunu girer
    Banka->>Site: 8. POST /_pos/callback/{token}/{imza} (Session bağımsız)
    Site->>DB: 9. UUID + HMAC doğrulanır, Lock kilidi alınır
    Site->>Banka: 10. Nihai provizyon tamamlanır
    Site->>DB: 11. OdemeDeneme = COMPLETED, PosIslemLog yazılır
    Site-->>Musteri: 12. postMessage veya yönlendirme ile sonuç bildirilir
```

---

## Chrome `SameSite=Lax` Çerez Sorunu Nedir?

Modern tarayıcılar (Chrome, Edge, Safari) kullanıcı güvenliği için oturum çerezlerini (`PHPSESSID`) varsayılan olarak `SameSite=Lax` kuralıyla korur. Bankanın 3D Secure sayfası farklı bir alan adından (ör. `sanalposprov.garanti.com.tr`) sitenize `POST` isteğiyle geri döndüğünde tarayıcı `PHPSESSID` çerezini **göndermeyebilir**.

Eğer ödeme kodu sepet tutarını veya sipariş numarasını PHP `$_SESSION` içinde saklıyorsa banka dönüşünde oturum boş gelir ve ödeme patlar.

**LiveUX PosBundle bunu nasıl çözer?**
1. Ödeme başlarken tüm yetkili sipariş bilgisi veritabanında `OdemeDeneme` tablosuna benzersiz bir **UUIDv7 anahtarı** ve **HMAC-SHA256 güvenlik imzası** ile kaydedilir.
2. Bankaya verilen dönüş adresi (`/_pos/callback/{token}/{imza}`) Symfony seviyesinde `stateless` olarak çalışır ve oturum çerezine hiç ihtiyaç duymaz.
3. Banka geri döndüğünde sistem `token` ile `OdemeDeneme` kaydını bulur, `hash_equals()` ile imzayı doğrular ve `symfony/lock` kilidiyle aynı işlemin iki kez çekilmesini (idempotency) engeller.

---

## Tutarlar Neden Kuruş (`int`) Olarak Tutulur?

Bilgisayarlarda ondalıklı sayılar (`float`) ikili sistemde yuvarlama hatası üretir. Örneğin PHP'de `0.1 + 0.2 === 0.3` sonucu `false` döner. Finansal sistemlerde kuruş kaybı yaşamamak için tüm tutarlar **tam sayı kuruş (minor unit)** olarak saklanır:

- `100,00 ₺` = `10000`
- `1.499,90 ₺` = `149990`
- `25,50 USD` = `2550`

Taksit ve vade farkı hesaplamaları da tam sayı ölçekli matematikle yapılır; ekranda gösterilirken Twig'de `{{ tutarKurus|pos_tutar('TRY') }}` filtresi bunu otomatik olarak `1.499,90 ₺` biçimine çevirir.

---

## İptal (Void), Tam İade ve Kısmi İade Farkı Nedir?

Bankacılıkta karttan çekilen bir tutarı geri vermenin üç yolu vardır:

1. **Aynı Gün İptal (`Void`):** Ödeme yapıldığı gün henüz bankanın gün sonu (genellikle `23:55`) alınmadan tüm tutar iptal edilir. Kart ekstresine hiç yansımadan provizyon silinir. Yalnızca **tam tutar** için geçerlidir.
2. **Tam İade (`Full Refund`):** Gün sonu geçtikten sonra ödemenin tamamı kart sahibine geri gönderilir.
3. **Kısmi İade (`Partial Refund`):** Örneğin 3 ürünlü `1.000,00 ₺` siparişte müşteri yalnızca `350,00 ₺` tutarındaki tek ürünü iade ettiyse yalnızca `35000` kuruş iade edilir. Kalan `65000` kuruş daha sonra tekrar kısmi veya tam olarak iade edilebilir.

`PosTransactionManager::cancelOrRefund()` metodu Türkiye saatine (`Europe/Istanbul`) ve gün sonu kesim saatine bakarak aynı gün tam iadede otomatik `Void`, aksi durumda `Refund` / `Partial Refund` uygular.

---

Sonraki bölüm: [2. Adım Adım Kurulum ve Yapılandırma](02-kurulum-ve-yapilandirma.md)

# 3. Desteklenen Bankalar, Kimlik Bilgileri ve AES-256-GCM Güvenliği

Her Türk bankası Sanal POS panelinde aynı kavrama farklı isim verebilir (örneğin bir banka "Mağaza No" derken diğeri "ClientId" veya "ShopCode" der). Bu rehber, hangi banka bilgisini admin panelindeki hangi alana yazmanız gerektiğini net biçimde gösterir.

---

## Doğrudan Banka Sanal POS'ları (%0 Aracı Komisyonu)

Aşağıdaki tüm bankalar `mews/pos` 2.0 çekirdeği üzerinden doğrudan bankanın kendi sunucularına bağlanır:

| Sağlayıcı Kodu (`PosProvider`) | Banka / Altyapı | Varsayılan Kart Ailesi | TCMB Kodu | Gerekli Kimlik Alanları |
| :--- | :--- | :--- | :---: | :--- |
| `garanti_gvps` | **Garanti BBVA** (GVPS) | Bonus | `0062` | `merchantId`, `terminalId`, `username`, `password`, `storeKey` (opsiyonel: `refundUsername`, `refundPassword`) |
| `isbank_est` | **Türkiye İş Bankası** (EST / Asseco) | Maximum | `0064` | `merchantId`, `username`, `password`, `storeKey` |
| `akbank_pos` | **Akbank** (Yeni Sanal POS) | Axess | `0046` | `merchantId`, `terminalId`, `storeKey` |
| `akbank_est` | **Akbank** (Eski EST / Asseco) | Axess | `0046` | `merchantId`, `username`, `password`, `storeKey` |
| `ziraat_est` | **Ziraat Bankası** (EST / Asseco) | Bankkart Combo | `0010` | `merchantId`, `username`, `password`, `storeKey` |
| `ziraat_payflex` | **Ziraat Bankası** (PayFlex VPOS) | Bankkart Combo | `0010` | `merchantId`, `terminalId`, `password` |
| `halkbank_est` | **Halkbank** (EST / Asseco) | Paraf | `0012` | `merchantId`, `username`, `password`, `storeKey` |
| `teb_est` | **TEB** (EST / Asseco) | Bonus | `0032` | `merchantId`, `username`, `password`, `storeKey` |
| `qnb_payfor` | **QNB Bank** (PayFor) | CardFinans | `0111` | `merchantId`, `username`, `password`, `storeKey` |
| `qnb_est` | **QNB Bank** (EST / Asseco) | CardFinans | `0111` | `merchantId`, `username`, `password`, `storeKey` |
| `yapikredi_posnet` | **Yapı Kredi** (PosNet) | World | `0067` | `merchantId`, `terminalId`, `username`, `storeKey` |
| `vakifbank_vpos` | **VakıfBank** (PayFlex VPOS 7/24) | World | `0015` | `merchantId`, `terminalId`, `password` |
| `vakifbank_cp` | **VakıfBank** (Ortak Ödeme / CP) | World | `0015` | `merchantId`, `terminalId`, `password` |
| `kuveytturk` | **Kuveyt Türk** (Sanal POS) | Sağlam Kart | `0205` | `merchantId`, `terminalId`, `username`, `storeKey` |
| `denizbank_intervpos` | **DenizBank** (InterVPOS) | Bonus | `0134` | `merchantId`, `username`, `password`, `storeKey` |
| `sekerbank_est` | **Şekerbank** (EST / Asseco) | Bonus | `0059` | `merchantId`, `username`, `password`, `storeKey` |
| `albaraka_posnet` | **Albaraka Türk** (PosNet v1) | World | `0203` | `merchantId`, `terminalId`, `username`, `storeKey` |
| `vakifkatilim` | **Vakıf Katılım** (Sanal POS) | - | `0210` | `merchantId`, `terminalId`, `username`, `storeKey` |
| `ziraatkatilim_payfor` | **Ziraat Katılım** (PayFor) | Bankkart Combo | `0209` | `merchantId`, `username`, `password`, `storeKey` |

---

## Banka Paneli Alan Adı Eşleştirme Sözlüğü

Bankanızın gönderdiği e-posta veya paneldeki terimleri form alanlarına şu şekilde eşleyin:

### 1. Garanti BBVA (`garanti_gvps`)
- **merchantId:** Üye İşyeri Numarası (`MerchantID`)
- **terminalId:** Terminal Numarası (`TerminalID`, ör. `30691297`)
- **username:** Provizyon Kullanıcı Adı (`PROVAUT`)
- **password:** Provizyon Şifresi (`ProvisionPassword`)
- **storeKey:** 3D Güvenlik Anahtarı (`StoreKey`)
- **refundUsername / refundPassword (opsiyonel):** İptal ve iade işlemleri için Garanti ayrı kullanıcı (`PROVRFN`) verdiyse bu alanları doldurun.

### 2. EST / Asseco Bankaları (`isbank_est`, `ziraat_est`, `halkbank_est`, `teb_est`, `akbank_est`, `qnb_est`, `sekerbank_est`)
- **merchantId:** Mağaza / Müşteri No (`ClientId`)
- **username:** API Kullanıcı Adı (`Name`)
- **password:** API Parolası (`Password`)
- **storeKey:** 3D Güvenlik Anahtarı (`StoreKey`)

### 3. Akbank Yeni Sanal POS (`akbank_pos`)
- **merchantId:** `MerchantSafeId` (32 karakter)
- **terminalId:** `TerminalSafeId` (32 karakter)
- **storeKey:** `SecretKey`

### 4. Yapı Kredi PosNet (`yapikredi_posnet`) ve Albaraka (`albaraka_posnet`)
- **merchantId:** Üye İşyeri No (`Mid`)
- **terminalId:** Terminal No (`Tid`)
- **username:** PosNet ID (`PosNetId`)
- **storeKey:** Şifreleme Anahtarı (`EncKey`, ör. `10,10,10,10,10,10,10,10`)

### 5. VakıfBank (`vakifbank_vpos`, `vakifbank_cp`) ve Ziraat PayFlex (`ziraat_payflex`)
- **merchantId:** Üye İşyeri No (`MerchantId`)
- **terminalId:** Terminal No (`HostTerminalId` / `TerminalNo`, ör. `VP000579`)
- **password:** Üye İşyeri Şifresi (`MerchantPassword`)

> **VakıfBank PayFlex V4 Notu:** PayFlex V4 protokolü 3DS tamamlanırken kart verisini yeniden gerektirir. Paket bu veriyi asla veritabanına veya loglara yazmaz; `EphemeralCardVault` ile yalnızca uçucu önbellekte AES-256-GCM şifreli, 5 dakika ömürlü ve tek kullanımlık olarak tutar; ilk callback okumasında anında siler.

### 6. Kuveyt Türk (`kuveytturk`) ve Vakıf Katılım (`vakifkatilim`)
- **merchantId:** Mağaza Numarası (`MerchantId`, 15 haneli Üye İş Yeri No değil kısa Mağaza No kullanılır)
- **terminalId:** Müşteri Numarası (`CustomerId`)
- **username:** API Rolündeki Kullanıcı Adı (`UserName`, panel yöneticisi `VP...` değil POS panelinden oluşturulan API kullanıcısı)
- **storeKey:** API Kullanıcısının Şifresi (`Password` / `StoreKey`)

> **Kuveyt Türk TDV2.0.0 Notu:** `MewsPosGatewayAdapter`, Kuveyt Türk 3DS 2.0 için zorunlu olan `DeviceData` (`DeviceChannel=02`) ve `CardHolderData` (adres, e-posta, cep telefonu) düğümlerini `OrderContext` üzerinden otomatik üretir. Kimlik doğrulamasını kart çekmeden canlı test etmek için `php bin/console liveux:pos:test-connection <kod> --canli` komutunu çalıştırabilirsiniz.

### 7. QNB PayFor (`qnb_payfor`) ve DenizBank (`denizbank_intervpos`)
- **merchantId:** Üye İşyeri No (`MbrId` içi `MerchantId` / `ShopCode`)
- **username:** Kullanıcı Kodu (`UserCode`)
- **password:** Kullanıcı Şifresi (`UserPass`)
- **storeKey:** 3D Şifresi (`MerchantPass`)

---

## Opsiyonel Ödeme Aracıları (Fallback POS)

Doğrudan anlaşmanız olmayan kartlar veya tüm bankaları tek çatıdan yedeklemek için **PayTR**, **iyzico** veya **ParamPOS** sürücülerini tek ayarla etkinleştirebilirsiniz:

```yaml
# config/packages/liveux_pos.yaml
liveux_pos:
    intermediaries:
        enabled: true
```

| Sağlayıcı Kodu | `merchantId` | `username` | `password` | `storeKey` |
| :--- | :--- | :--- | :--- | :--- |
| `paytr` | `merchant_id` | - | `merchant_salt` | `merchant_key` |
| `iyzico` | `api_key` | - | - | `secret_key` |
| `parampos` | `CLIENT_CODE` | `CLIENT_USERNAME` | `CLIENT_PASSWORD` | `GUID` |

Admin panelinde bu hesabı oluştururken **"Varsayılan Yedek (Fallback) POS"** kutusunu işaretlemeniz yeterlidir. Kendi anlaşmalı bankalarınız öncelikli olarak `%0` komisyonla çalışmaya devam eder, yalnızca anlaşmasız kartlar yedek aracı POS'a gider.

---

## Yerel Test Simülatörü (`mock`)

Gerçek banka test hesabı almadan tüm ödeme, 3D Secure modal, callback, iptal ve kısmi iade akışını yerel bilgisayarınızda test edebilirsiniz:

1. `liveux_pos.enable_mock_adapter: true` olduğundan emin olun (`dev` ortamında varsayılan açıktır).
2. Admin panelinden sağlayıcısı **Yerel Test Simülatörü (`mock`)** olan bir hesap oluşturup **"Varsayılan Yedek (Fallback) POS"** olarak işaretleyin.
3. Ödeme formunda şu Luhn geçerli test kartlarını kullanın:

| Test Kart Numarası | Tür / Aile | Beklenen Sonuç |
| :--- | :--- | :--- |
| `4282 2000 0000 0007` | Garanti Bonus Bireysel Kredi Kartı | **Onaylanır** (3DS + provizyon başarılı) |
| `4282 2000 0005 0002` | Garanti Bonus Kredi Kartı (sonu `0002`) | **Reddedilir** (`MOCK_DECLINED` hatası) |
| `4282 2010 0000 0005` | Garanti Bonus **Ticari Kart** (8 haneli BIN) | Ticari kart taksit kuralları tetiklenir |
| `4894 5500 0000 0005` | Garanti **Banka Kartı (Debit)** | Taksitler otomatik kapatılır, tek çekim yapılır |

---

## AES-256-GCM Şifreleme ve Güvenlik İlkeleri

- **Şifreleme:** Tüm kimlik alanları `PosCredentialManager` tarafından JSON olarak paketlenir ve `Aes256GcmEncryptor` ile OpenSSL `aes-256-gcm` algoritmasıyla şifrelenir.
- **AAD Bağlamı:** Her şifreli veri ilgili `PosHesap` koduna (`pos_hesap:garanti-bonus`) bağlanır. Veritabanından bir satırın şifreli sütunu başka bir hesaba kopyalansa dahi şifre çözülemez.
- **Form Güvenliği:** `PosHesapType` formundaki tüm gizli alanlar `mapped: false` olarak tanımlıdır. Kayıtlı şifreler asla HTML kaynak koduna geri basılmaz; yönetici yalnızca değiştirmek istediği alanı doldurur, boş bıraktığı alanlar mevcut şifreli değerini korur.
- **VarDumper & Log Redaksiyonu:** `VarDumperRedactor` ve `SensitiveDataSanitizer` sayesinde `dump()`, Symfony hata sayfaları veya Monolog loglarında kart numarası, CVV, `StoreKey` veya parola düz metin olarak görünmez.

---

Sonraki bölüm: [4. Akıllı BIN Yönlendirme, Taksit ve Ticari Kart Motoru](04-akilli-yonlendirme-bin-ve-taksit.md)

# 7. Admin Paneli, CLI Komutları, Web Profiler ve Sorun Giderme

Bu bölümde POS hesaplarını admin panelinden nasıl yöneteceğinizi, CLI bakım komutlarını, Web Profiler panelini ve canlıda en sık karşılaşılan sorunların çözümlerini bulabilirsiniz.

---

## 1. Admin Paneli Kullanımı

Paketin yönetim ekranlarını iki farklı şekilde kullanabilirsiniz:

### Seçenek A: Hazır Admin Rotalarını Doğrudan Bağlamak

`config/routes/liveux_pos.yaml` dosyasına `routes_admin.php` eklendiğinde şu ekranlar otomatik açılır (erişim `liveux_pos.admin_role`, varsayılan `ROLE_ADMIN` ile sınırlıdır):

- `/panel/pos/hesaplar`: POS hesapları listesi, aktif/pasif durumları ve **"Bağlantıyı Test Et"** butonu.
- `/panel/pos/hesaplar/yeni` ve `/panel/pos/hesaplar/{id}/duzenle`: Banka/aracı POS ekleme ve AES-256-GCM şifreli kimlik güncelleme formu.
- `/panel/pos/hesaplar/{id}/taksitler`: Seçilen POS hesabı için taksit oranları, vade farkı paylaşımı ve ticari kart kuralları yönetimi.
- `/panel/pos/islemler`: Son ödeme denemeleri, değişmez `PosIslemLog` listesi ve satır içinden tek tıkla İptal (Void) / Tam İade / Kısmi İade.

### Seçenek B: Kendi Yönetim Panelinizin Şablonlarına Gömmek

Kendi panel düzeninizi (`layout.html.twig`) korumak istiyorsanız şu iki yolu kullanabilirsiniz:

1. **Şablonları ezmek (Override):** Projenizde `templates/bundles/LiveUXPosBundle/admin/` klasörüne aynı isimde (`hesaplar.html.twig`, `hesap_form.html.twig`, `taksitler.html.twig`, `islemler.html.twig`) dosyalar açıp kendi admin şablonunuzdan `{% extends %}` yapabilirsiniz.
2. **FormType ve servisleri doğrudan kullanmak:** Kendi Controller'ınız içinde `PosHesapType`, `PosTaksitOranType`, `BinKayitType` formlarını, `PosCredentialManager::mergeAndEncrypt()` şifreleyicisini ve `PosConnectionTester::test()` servisini doğrudan çağırabilirsiniz.

---

## 2. CLI Komutları ve Zamanlanmış Görevler

Paket 4 konsol komutu sunar:

| Komut | Açıklama |
| :--- | :--- |
| `php bin/console liveux:pos:doctor` | AES-256-GCM şifreleme testini, kayıtlı adaptörleri, aktif POS hesaplarını ve yerel BIN sayısını kontrol eder. |
| `php bin/console liveux:pos:bin-sync` | Yerleşik Türkiye BIN kataloğunu veritabanına aktarır. Harici dosya için `--dosya=/yol/bin.json` parametresi alır. |
| `php bin/console liveux:pos:test-connection <kod>` | Verilen koddaki POS hesabının şifreli kimlik bilgilerini çözüp geçit yapılandırmasını kart çekmeden test eder. |
| `php bin/console liveux:pos:expire-attempts` | 3DS süresi dolmuş ve açık kalmış `PENDING_3DS` ödeme denemelerini `EXPIRED` durumuna geçirir. |

### Cron / Symfony Scheduler Önerisi

Yarım kalan 3D Secure pencerelerinin temizlenmesi için `liveux:pos:expire-attempts` komutunu her 15 dakikada bir çalıştırmanız önerilir:

```cron
*/15 * * * * php /var/www/proje/bin/console liveux:pos:expire-attempts --no-interaction
```

---

## 3. Web Profiler ve LiveUX Hub

Geliştirme (`dev`) ortamında Symfony Web Profiler araç çubuğundaki **LiveUX** simgesine tıkladığınızda **Sanal POS** sekmesi otomatik görünür. Bu sekmede:
- Yapılan BIN sorguları (önbellekten mi veritabanından mı geldiği)
- Akıllı yönlendirme kararı (hangi POS hesabının hangi nedenle seçildiği)
- İşlem türleri ve milisaniye bazlı süreler

kart numarası veya şifre sızdırılmadan maskeli olarak izlenir.

---

## 4. Sık Karşılaşılan Sorunlar ve Çözümleri

### 1. Banka 3D dönüşünde kullanıcı çıkış yapmış görünüyor veya 403 / Login sayfasına yönleniyor
- **Neden:** `security.yaml` içinde `/_pos/callback/` yolu bir oturumlu firewall tarafından yakalanmıştır veya Chrome `SameSite=Lax` nedeniyle oturum çerezi düşmüştür.
- **Çözüm:** `config/packages/security.yaml` içinde `pattern: ^/_pos/callback/` için `security: false` kuralının diğer firewall'lardan **önce** tanımlandığını doğrulayın. Callback zaten session bağımsızdır.

### 2. "Şifreli POS kimlik verisi doğrulanamadı veya şifreleme anahtarı uyuşmuyor" hatası
- **Neden:** `.env.local` içindeki `POS_ENCRYPTION_KEY` (veya `APP_SECRET`) değiştirilmiş ya da `PosHesap::$kod` alanı şifrelemeden sonra manuel olarak SQL'den güncellenmiştir (AAD kod bağımlılığı).
- **Çözüm:** Orijinal şifreleme anahtarını geri yükleyin veya admin panelinden ilgili POS hesabının gizli kimlik alanlarını yeniden girip kaydedin.

### 3. Modal 3D Secure penceresi beyaz kalıyor veya tarayıcı `X-Frame-Options` hatası veriyor
- **Neden:** İlgili banka veya kartı çıkaran bankanın ACS sunucusu `X-Frame-Options: DENY` ya da kısıtlı `frame-ancestors` başlığı gönderiyordur.
- **Çözüm:** Admin panelinde o POS hesabının **3D Secure Modu** ayarını **"Tam Sayfa Yönlendirme"** yapın. Ayrıca kullanıcı 15 saniye sonra beliren **"Tam Sayfada Devam Et"** düğmesiyle işlemi kaybetmeden tamamlayabilir.

### 4. "Aktif bir Sanal POS hesabı bulunamadı" veya "varsayılan yedek (fallback) POS hesabı ayarlanmamış"
- **Neden:** Kartın ailesiyle eşleşen bir POS tanımlı değil ve hiçbir hesapta `varsayilanYedek` işaretlenmemiş.
- **Çözüm:** En az bir aktif POS hesabında **"Varsayılan Yedek (Fallback) POS"** seçeneğini işaretleyin.

### 5. Kredi kartı girildiği halde yalnızca "Tek Çekim" görünüyor
- **Kontrol Listesi:**
  1. `liveux_pos.installments.enabled: true` ve ilgili `PosHesap::$taksitAktif = true` mu?
  2. Sepet tutarı `PosHesap::$minTaksitTutariKurus` değerinin üzerinde mi?
  3. İlgili POS hesabı altında `PosTaksitOran` kayıtları ekli ve `aktif = true` mu?
  4. Girilen kart banka kartı (`DEBIT`) ise yasal olarak taksit yapılmaz.
  5. Girilen kart ticari kart (`isCommercial = true`) ise `PosHesap::$ticariKartTaksitAktif = true` ve kurallarda `ticariGecerli = true` olmalı.

### 6. VakıfBank PayFlex V4 callback sırasında "kart bilgisi bulunamadı" hatası
- **Neden:** Kullanıcı 3D Secure ekranında `ephemeral_card_ttl` (varsayılan 300 saniye) süresinden uzun beklemiştir veya önbellek havuzu (ör. Redis/Array) istekler arasında paylaşılmıyordur.
- **Çözüm:** `cache_pool` ayarının tüm PHP-FPM işçilerinin ortak eriştiği bir havuz (ör. `cache.app` / Redis / Filesystem) olduğundan emin olun ve gerekirse `three_ds.ephemeral_card_ttl` değerini `600` saniyeye çıkarın.

### 7. Ödeme başlatırken 403 CSRF hatası alıyorum
- **Neden:** Özel ön yüz kullanıyorsanız `X-CSRF-Token` başlığı eksik veya yanlış token ID ile üretilmiştir.
- **Çözüm:** Token kimliği olarak tam olarak `liveux_pos_checkout` kullanın (`csrf_token('liveux_pos_checkout')`).

### 8. "OrderContextProviderInterface servisi yapılandırılmamış" (HTTP 500)
- **Neden:** `config/packages/liveux_pos.yaml` dosyasında `order_context_provider` ayarı boş bırakılmıştır.
- **Çözüm:** [5. Ödeme Ekranı](05-odeme-ekrani-ve-3ds-modal.md) bölümündeki gibi `OrderContextProviderInterface` uygulayan servisinizi yazıp `order_context_provider` anahtarına tanımlayın.

### 9. Aynı gün yaptığım iptal `Void` yerine `Refund` çalıştırdı
- **Neden:** İşlem kısmi tutarlıdır, daha önce kısmi iade yapılmıştır veya sunucu saati `settlement.cutoff_time` (`23:55`, `Europe/Istanbul`) saatini geçmiştir.
- **Çözüm:** Bankanızın gün sonu saatine göre `liveux_pos.settlement.cutoff_time` ayarını güncelleyin.

### 10. PayTR / iyzico / ParamPOS ekledim ama "etkin bir POS adaptörü bulunamadı" hatası veriyor
- **Neden:** Paket varsayılan olarak yalnızca `%0` komisyonlu doğrudan banka POS'larını yükler.
- **Çözüm:** `config/packages/liveux_pos.yaml` dosyasında `intermediaries.enabled: true` yapın.

---

Ana indeks: [Dokümantasyon İçindekiler](README.md)

# LiveUX PosBundle Dokümantasyonu

`liveux/pos-bundle` paketinin resmi ve tek dil (Türkçe) kullanım kılavuzuna hoş geldiniz. Bu dokümantasyon, daha önce hiç Türkiye banka Sanal POS veya 3D Secure entegrasyonu yapmamış geliştiricilerin dahi sıfırdan canlı ortama kadar tüm adımları eksiksiz uygulayabilmesi için sırayla hazırlanmıştır.

## Rehber İçindekiler

1. [Temel Kavramlar (Hiç Bilmeyenler İçin)](01-temel-kavramlar.md)
   Sanal POS, doğrudan banka (%0 aracı komisyonu) ile ödeme aracısı farkı, 6-8 haneli BIN, kart aileleri, 3D Secure akış şeması, Chrome `SameSite=Lax` çözümü, kuruş (minor unit) mantığı ve Void/İade farkları.
2. [Adım Adım Kurulum ve Yapılandırma](02-kurulum-ve-yapilandirma.md)
   Gereksinimler, Composer kurulumu, `.env.local` şifreleme anahtarları, `liveux_pos.yaml`, rotalar, `security.yaml` firewall ayarları, Doctrine migration, BIN senkronizasyonu ve `liveux:pos:doctor` kontrolü.
3. [Desteklenen Bankalar, Kimlik Bilgileri ve AES-256-GCM Güvenliği](03-bankalar-ve-kimlik-bilgileri.md)
   19 doğrudan Türkiye banka altyapısı için banka paneli alan adı eşleştirme sözlüğü, opsiyonel PayTR / iyzico / ParamPOS yedek POS kurulumu, yerel test simülatörü (`mock`) test kartları ve AES-256-GCM güvenlik ilkeleri.
4. [Akıllı BIN Yönlendirme, Taksit ve Ticari Kart Motoru](04-akilli-yonlendirme-bin-ve-taksit.md)
   8 hane -> 6 hane BIN çözümleme, JSON dosyasından BIN içe aktarma, özel `BinProviderInterface`, yönlendirme karar ağacı, vade farkı paylaşımı ve B2B ticari kart kuralları.
5. [Ödeme Ekranı, 3D Secure Modal ve Otomatik Fallback](05-odeme-ekrani-ve-3ds-modal.md)
   `OrderContextProviderInterface` uygulaması, AssetMapper/Stimulus kurulumu, `<twig:LiveUX:Pos:CheckoutForm>` Shadcn bileşeni, `postMessage` güvenlik köprüsü, mobil ve `X-Frame-Options` fallback mekanizması ve özel ön yüz JSON API kullanımı.
6. [Symfony Olayları, İptal (Void), İade ve İşlem Günlüğü](06-olaylar-iptal-iade-ve-loglar.md)
   `PosOdemeBasariliEvent`, `PosOdemeBasarisizEvent`, `PosIadeTamamlandiEvent` dinleyicileri, `PosTransactionManager` ile tek tıkla Void / Tam İade / Kısmi İade ve değişmez `PosIslemLog` kullanımı.
7. [Admin Paneli, CLI Komutları, Web Profiler ve Sorun Giderme](07-admin-paneli-cli-profiler-ve-sorun-giderme.md)
   Hazır admin ekranları, şablon ezme, 4 konsol komutu, cron zamanlaması, LiveUX Web Profiler Hub ve sık karşılaşılan 10 sorunun çözümü.

## Hızlı Okuma Sırası

- **İlk kez Sanal POS kuruyorsanız:** 1. bölümden başlayıp sırayla 7. bölüme kadar ilerleyin.
- **Sadece yeni bir banka POS'u ekleyecekseniz:** Doğrudan [3. Bankalar ve Kimlik Bilgileri](03-bankalar-ve-kimlik-bilgileri.md) bölümündeki eşleştirme tablosuna bakın.
- **Bir hata ile karşılaştıysanız:** [7. Sorun Giderme](07-admin-paneli-cli-profiler-ve-sorun-giderme.md#4-sık-karşılaşılan-sorunlar-ve-çözümleri) bölümünü inceleyin.

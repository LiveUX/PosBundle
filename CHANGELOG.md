# Değişiklik Günlüğü

## 0.1.0 (2026-12-15)

- İlk sürüm.
- `mews/pos` 2.0 çekirdeği üzerinde `%0` aracı komisyonlu doğrudan Türkiye banka Sanal POS adaptörü (Garanti GVPS, İş Bankası / Akbank / Ziraat / Halkbank / TEB / QNB EST-Asseco, Akbank Yeni POS, QNB PayFor, Yapı Kredi PosNet, VakıfBank PayFlex VPOS 7/24 ve Ortak Ödeme, Kuveyt Türk, DenizBank InterVPOS, Şekerbank, Albaraka, Vakıf Katılım, Ziraat Katılım).
- Tek yapılandırma anahtarıyla etkinleştirilebilen opsiyonel PayTR, iyzico ve ParamPOS yedek (fallback) aracı sürücüleri.
- OpenSSL AES-256-GCM ile şifreli dinamik `PosHesap` yönetimi ve `mapped: false` gizli alanlı Admin formları.
- 6 ve 8 haneli yerel BIN çözümleyici (`BinKayit`), kart ailesi/banka/fallback yönlendirme motoru (`SmartPosRouter`), kuruş hassasiyetli taksit, vade farkı ve B2B ticari kart motoru (`InstallmentCalculator`).
- Shadcn ve Tailwind v4 uyumlu `<twig:LiveUX:Pos:CheckoutForm>` bileşeni, `<dialog>` içi `<iframe name="pos_3ds_frame">` 3D Secure akışı, sıkı `postMessage` origin köprüsü ve dar ekran / `X-Frame-Options` tam sayfa fallback desteği.
- Chrome `SameSite=Lax` çerez düşmelerinden bağımsız, `stateless` rotalı, `OdemeDeneme` (UUIDv7 + HMAC-SHA256 + `symfony/lock` idempotency kilidi) callback mimarisi.
- Aynı gün `Void`, gün sonu sonrası `Tam İade` ve `Kısmi İade` (`PosTransactionManager`), değişmez `PosIslemLog` tablosu ve `PosOdemeBasariliEvent`, `PosOdemeBasarisizEvent`, `PosIadeTamamlandiEvent` Symfony olayları.

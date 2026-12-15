# 6. Symfony Olayları, İptal (Void), İade ve İşlem Günlüğü

Ödeme tamamlandığında, reddedildiğinde veya iade edildiğinde uygulamanızın sipariş durumunu güncellemesi, e-posta göndermesi veya stokları düzenlemesi gerekir. Paket bunun için üç standart Symfony olayı ve tek merkezli bir iptal/iade servisi sunar.

---

## 1. Symfony Olaylarını Dinleme

| Olay Sınıfı | Ne Zaman Tetiklenir? | İçerdiği Özellikler |
| :--- | :--- | :--- |
| `PosOdemeBasariliEvent` | Banka 3D Secure provizyonu onayladığında (idempotent, deneme başına en fazla 1 kez) | `$odemeDeneme`, `$sonuc`, `$islemLog` |
| `PosOdemeBasarisizEvent` | Banka reddettiğinde veya 3DS süresi dolduğunda | `$odemeDeneme`, `$sonuc`, `$islemLog`, `$hataMesaji` |
| `PosIadeTamamlandiEvent` | Aynı gün `Void`, `Tam İade` veya `Kısmi İade` banka tarafından onaylandığında | `$odemeDeneme`, `$iadeTipi`, `$iadeTutariKurus`, `$kalanIadeEdilebilirKurus`, `$sonuc`, `$islemLog` |

### Örnek Olay Dinleyicisi (`#[AsEventListener]`)

```php
<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Repository\SiparisRepository;
use Doctrine\ORM\EntityManagerInterface;
use LiveUX\PosBundle\Enum\RefundType;
use LiveUX\PosBundle\Event\PosIadeTamamlandiEvent;
use LiveUX\PosBundle\Event\PosOdemeBasariliEvent;
use LiveUX\PosBundle\Event\PosOdemeBasarisizEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class SiparisPosOlayDinleyici
{
    public function __construct(
        private SiparisRepository $siparisRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[AsEventListener]
    public function odemeBasarili(PosOdemeBasariliEvent $event): void
    {
        $deneme = $event->odemeDeneme;
        $siparis = $this->siparisRepository->findOneBy(['siparisNo' => $deneme->getSiparisReferansi()]);
        if ($siparis === null) {
            return;
        }

        $siparis->odemeOnayla(
            denemeId: $deneme->getId(),
            taksitSayisi: $deneme->getTaksitSayisi(),
            cekilenTutarKurus: $deneme->getToplamTutarKurus(),
            onayKodu: $deneme->getBankaOnayKodu(),
            maskeliKart: $deneme->getMaskeliKartNo(),
        );

        $this->entityManager->flush();
    }

    #[AsEventListener]
    public function odemeBasarisiz(PosOdemeBasarisizEvent $event): void
    {
        $deneme = $event->odemeDeneme;
        $siparis = $this->siparisRepository->findOneBy(['siparisNo' => $deneme->getSiparisReferansi()]);
        if ($siparis === null) {
            return;
        }

        $siparis->sonOdemeHatasiKaydet($event->hataMesaji);
        $this->entityManager->flush();
    }

    #[AsEventListener]
    public function iadeTamamlandi(PosIadeTamamlandiEvent $event): void
    {
        $deneme = $event->odemeDeneme;
        $siparis = $this->siparisRepository->findOneBy(['siparisNo' => $deneme->getSiparisReferansi()]);
        if ($siparis === null) {
            return;
        }

        if ($event->iadeTipi === RefundType::VOID || $event->kalanIadeEdilebilirKurus === 0) {
            $siparis->iptalVeyaTamIadeOlarakIsaretle();
        } else {
            $siparis->kismiIadeKaydet($event->iadeTutariKurus);
        }

        $this->entityManager->flush();
    }
}
```

> **Güvenlik Notu:** Bankadan aynı callback iki kez gelse dahi `PaymentOrchestrator` kilidi sayesinde `PosOdemeBasariliEvent` **ikinci kez tetiklenmez**. Böylece çift fatura veya çift kargo oluşmaz.

---

## 2. Tek Tıkla İptal (Void), Tam İade ve Kısmi İade

Kendi yönetim panelinizde veya servis katmanınızda `PosTransactionManager` servisini enjekte ederek tüm iptal ve iade işlemlerini yönetebilirsiniz:

```php
<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use LiveUX\PosBundle\Repository\OdemeDenemeRepository;
use LiveUX\PosBundle\Service\PosTransactionManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class SiparisIadeController extends AbstractController
{
    public function iade(
        string $denemeId,
        Request $request,
        OdemeDenemeRepository $denemeRepository,
        PosTransactionManager $txManager,
    ): Response {
        $deneme = $denemeRepository->findById($denemeId);
        if ($deneme === null) {
            throw $this->createNotFoundException('Ödeme denemesi bulunamadı.');
        }

        $ip = $request->getClientIp() ?? '127.0.0.1';

        // 1) Akıllı seçim: Aynı gün tam iptalse Void, gün sonu geçtiyse Tam İade yapar
        $sonuc = $txManager->cancelOrRefund(
            attempt: $deneme,
            amountMinor: null, // null = kalan tüm tutar
            reason: 'Müşteri iptal talebi',
            clientIp: $ip,
        );

        // 2) Kısmi iade örneği (ör. 100,00 TL'lik ödemeden yalnızca 35,00 TL = 3500 kuruş iade)
        // $sonuc = $txManager->refund($deneme, 3500, '1 adet ürün iadesi', $ip);

        // 3) Doğrudan aynı gün Void zorlamak isterseniz:
        // $sonuc = $txManager->void($deneme, 'Hatalı çekim iptali', $ip);

        $this->addFlash(
            $sonuc->success ? 'success' : 'error',
            $sonuc->gatewayResult->message ?? 'İşlem tamamlandı.',
        );

        return $this->redirectToRoute('admin_siparis_liste');
    }
}
```

### İade Koruma Kuralları

- Kalan iade edilebilir tutardan (`$deneme->kalanIadeEdilebilirTutarKurus()`) daha büyük bir tutar istenirse `PosRefundException` fırlatılır.
- Aynı ödeme denemesi üzerinde eşzamanlı iki iade isteği gelirse `symfony/lock` kilidi ikinci isteği bekletir ve fazla iadeyi engeller.
- İptal edilen (`CANCELLED`) veya tam iade edilen (`REFUNDED`) işlemlerde tekrar iade açılamaz.

---

## 3. Değişmez İşlem Günlüğü (`PosIslemLog`)

Tüm `INITIATE_3DS`, `CALLBACK_3DS`, `COMPLETE_3DS`, `VOID`, `REFUND`, `PARTIAL_REFUND`, `STATUS_QUERY` ve `CONNECTION_TEST` hareketleri `liveux_pos_islem_log` tablosuna yazılır.

- Varlık Doctrine'de `#[ORM\Entity(readOnly: true)]` olarak işaretlidir; kayıt eklendikten sonra değiştirilemez.
- Tüm istek ve yanıt verileri yazılmadan önce `SensitiveDataSanitizer` süzgecinden geçer; kart numarası, CVV, `StoreKey` ve parolalar maskelenir.
- Bir ödeme denemesinin tüm tarihçesini çekmek için:

```php
$hareketler = $posIslemLogRepository->findByOdemeDenemeId($deneme->getId());
```

---

Sonraki bölüm: [7. Admin Paneli, CLI Komutları, Web Profiler ve Sorun Giderme](07-admin-paneli-cli-profiler-ve-sorun-giderme.md)

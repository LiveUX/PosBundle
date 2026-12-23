<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\PaymentAttemptStatus;
use SortDirection;

/**
 * Ödeme denemeleri veritabanı erişim katmanı.
 */
final readonly class OdemeDenemeRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function findById(string $id): ?OdemeDeneme
    {
        return $this->entityManager->find(OdemeDeneme::class, trim($id));
    }

    public function findByBankaSiparisNo(string $bankaSiparisNo): ?OdemeDeneme
    {
        return $this->entityManager->getRepository(OdemeDeneme::class)->findOneBy([
            'bankaSiparisNo' => trim($bankaSiparisNo),
        ]);
    }

    /**
     * @return list<OdemeDeneme>
     */
    public function findBySiparisReferansi(string $siparisReferansi): array
    {
        $temiz = trim($siparisReferansi);
        if ($temiz === '') {
            return [];
        }

        /** @var list<OdemeDeneme> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('d')
            ->from(OdemeDeneme::class, 'd')
            ->where('d.siparisReferansi = :ref')
            ->setParameter('ref', $temiz)
            ->orderBy('d.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $rows;
    }

    public function hasCompletedAttemptForReference(string $siparisReferansi, string $excludeId): bool
    {
        $adet = (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(d.id)')
            ->from(OdemeDeneme::class, 'd')
            ->where('d.siparisReferansi = :ref')
            ->andWhere('d.id != :excludeId')
            ->andWhere('d.durum = :tamamlandi')
            ->setParameter('ref', trim($siparisReferansi))
            ->setParameter('excludeId', trim($excludeId))
            ->setParameter('tamamlandi', PaymentAttemptStatus::COMPLETED)
            ->getQuery()
            ->getSingleScalarResult();

        return $adet > 0;
    }

    /**
     * @return list<OdemeDeneme>
     */
    public function findRecent(int $limit = 50): array
    {
        /** @var list<OdemeDeneme> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('d')
            ->from(OdemeDeneme::class, 'd')
            ->orderBy('d.olusturulmaTarihi', SortDirection::Descending)
            ->setMaxResults(max(1, min(200, $limit)))
            ->getQuery()
            ->getResult();

        return $rows;
    }

    /**
     * @return list<OdemeDeneme>
     */
    public function findExpiredPending(\DateTimeImmutable $now, int $limit = 200): array
    {
        /** @var list<OdemeDeneme> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('d')
            ->from(OdemeDeneme::class, 'd')
            ->where('d.durum IN (:durumlar)')
            ->andWhere('d.sonGecerlilikTarihi < :simdi')
            ->setParameter('durumlar', [PaymentAttemptStatus::INITIATED, PaymentAttemptStatus::PENDING_3DS])
            ->setParameter('simdi', $now)
            ->orderBy('d.sonGecerlilikTarihi', SortDirection::Ascending)
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getResult();

        return $rows;
    }

    /**
     * Eşzamanlı 3DS callback tamamlanmasını ezmemek için yalnızca durum hâlâ bekleyen ise atomik olarak EXPIRED yapar.
     */
    public function markExpiredIfStillPending(string $id, \DateTimeImmutable $now): bool
    {
        $updated = $this->entityManager->createQueryBuilder()
            ->update(OdemeDeneme::class, 'd')
            ->set('d.durum', ':expired')
            ->set('d.hataKodu', ':hataKodu')
            ->set('d.hataMesaji', ':hataMesaji')
            ->set('d.guncellenmeTarihi', ':simdi')
            ->where('d.id = :id')
            ->andWhere('d.durum IN (:bekleyenler)')
            ->setParameter('expired', PaymentAttemptStatus::EXPIRED)
            ->setParameter('hataKodu', 'EXPIRED')
            ->setParameter('hataMesaji', '3D Secure doğrulama süresi doldu.')
            ->setParameter('simdi', $now)
            ->setParameter('id', trim($id))
            ->setParameter('bekleyenler', [PaymentAttemptStatus::INITIATED, PaymentAttemptStatus::PENDING_3DS])
            ->getQuery()
            ->execute();

        return is_numeric($updated) && (int) $updated > 0;
    }

    public function save(OdemeDeneme $deneme, bool $flush = true): void
    {
        $this->entityManager->persist($deneme);
        if ($flush) {
            $this->entityManager->flush();
        }
    }

    public function flush(): void
    {
        $this->entityManager->flush();
    }
}

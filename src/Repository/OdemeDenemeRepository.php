<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\PaymentAttemptStatus;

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
    public function findRecent(int $limit = 50): array
    {
        /** @var list<OdemeDeneme> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('d')
            ->from(OdemeDeneme::class, 'd')
            ->orderBy('d.olusturulmaTarihi', 'DESC')
            ->setMaxResults(max(1, min(200, $limit)))
            ->getQuery()
            ->getResult();

        return $rows;
    }

    /**
     * @return list<OdemeDeneme>
     */
    public function findExpiredPending(\DateTimeImmutable $now): array
    {
        /** @var list<OdemeDeneme> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('d')
            ->from(OdemeDeneme::class, 'd')
            ->where('d.durum IN (:durumlar)')
            ->andWhere('d.sonGecerlilikTarihi < :simdi')
            ->setParameter('durumlar', [PaymentAttemptStatus::INITIATED, PaymentAttemptStatus::PENDING_3DS])
            ->setParameter('simdi', $now)
            ->getQuery()
            ->getResult();

        return $rows;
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

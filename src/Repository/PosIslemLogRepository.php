<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use LiveUX\PosBundle\Entity\PosIslemLog;
use SortDirection;

/**
 * Değişmez PosIslemLog tablosu için salt ekleme ve sorgulama deposu.
 */
final readonly class PosIslemLogRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function append(PosIslemLog $log, bool $flush = true): void
    {
        $this->entityManager->persist($log);
        if ($flush) {
            $this->entityManager->flush();
        }
    }

    /**
     * @return list<PosIslemLog>
     */
    public function findByOdemeDenemeId(string $odemeDenemeId): array
    {
        /** @var list<PosIslemLog> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('l')
            ->from(PosIslemLog::class, 'l')
            ->where('l.odemeDenemeId = :denemeId')
            ->setParameter('denemeId', $odemeDenemeId)
            ->orderBy('l.olusturulmaTarihi', SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $rows;
    }

    /**
     * @return list<PosIslemLog>
     */
    public function findRecent(int $limit = 100): array
    {
        /** @var list<PosIslemLog> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('l')
            ->from(PosIslemLog::class, 'l')
            ->orderBy('l.olusturulmaTarihi', SortDirection::Descending)
            ->setMaxResults(max(1, min(500, $limit)))
            ->getQuery()
            ->getResult();

        return $rows;
    }
}

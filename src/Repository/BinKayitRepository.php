<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use LiveUX\PosBundle\Entity\BinKayit;
use SortDirection;

/**
 * Yerel 6 ve 8 haneli BIN tablosu veritabanı erişim katmanı.
 */
final readonly class BinKayitRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Önce tam 8 hane eşleşmesini arar; bulunmazsa 6 haneli öneke düşer.
     */
    public function findBestMatch(string $digits): ?BinKayit
    {
        $candidates = [];
        if (strlen($digits) >= 8) {
            $candidates[] = substr($digits, 0, 8);
        }
        if (strlen($digits) >= 6) {
            $candidates[] = substr($digits, 0, 6);
        }

        if ($candidates === []) {
            return null;
        }

        /** @var list<BinKayit> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('b')
            ->from(BinKayit::class, 'b')
            ->where('b.bin IN (:candidates)')
            ->setParameter('candidates', array_values(array_unique($candidates)))
            ->orderBy('b.binUzunlugu', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return $rows[0] ?? null;
    }

    public function findByExactBin(string $bin): ?BinKayit
    {
        return $this->entityManager->getRepository(BinKayit::class)->findOneBy([
            'bin' => $bin,
        ]);
    }

    public function countAll(): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(b.id)')
            ->from(BinKayit::class, 'b')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function save(BinKayit $kayit, bool $flush = true): void
    {
        $this->entityManager->persist($kayit);
        if ($flush) {
            $this->entityManager->flush();
        }
    }
}

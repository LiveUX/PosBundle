<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use LiveUX\PosBundle\Entity\PosHesap;
use SortDirection;

/**
 * POS hesapları veritabanı erişim katmanı.
 */
final readonly class PosHesapRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return list<PosHesap>
     */
    public function findAllOrdered(): array
    {
        /** @var list<PosHesap> $result */
        $result = $this->entityManager->createQueryBuilder()
            ->select('h')
            ->from(PosHesap::class, 'h')
            ->orderBy('h.oncelik', SortDirection::Descending)
            ->addOrderBy('h.ad', SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * @return list<PosHesap>
     */
    public function findActiveOrdered(): array
    {
        /** @var list<PosHesap> $result */
        $result = $this->entityManager->createQueryBuilder()
            ->select('h')
            ->from(PosHesap::class, 'h')
            ->where('h.aktif = :aktif')
            ->setParameter('aktif', true)
            ->orderBy('h.oncelik', SortDirection::Descending)
            ->addOrderBy('h.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function findById(int $id): ?PosHesap
    {
        return $this->entityManager->find(PosHesap::class, $id);
    }

    public function findByKod(string $kod): ?PosHesap
    {
        return $this->entityManager->getRepository(PosHesap::class)->findOneBy([
            'kod' => strtolower(trim($kod)),
        ]);
    }

    public function save(PosHesap $hesap, bool $flush = true): void
    {
        $this->entityManager->persist($hesap);
        if ($flush) {
            $this->entityManager->flush();
        }
    }

    public function remove(PosHesap $hesap, bool $flush = true): void
    {
        $this->entityManager->remove($hesap);
        if ($flush) {
            $this->entityManager->flush();
        }
    }
}

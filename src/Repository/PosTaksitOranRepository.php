<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use LiveUX\PosBundle\Entity\PosHesap;
use LiveUX\PosBundle\Entity\PosTaksitOran;
use SortDirection;

/**
 * POS taksit oranları veritabanı erişim katmanı.
 */
final readonly class PosTaksitOranRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return list<PosTaksitOran>
     */
    public function findActiveByPosHesapKod(string $posHesapKodu): array
    {
        /** @var list<PosTaksitOran> $result */
        $result = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(PosTaksitOran::class, 't')
            ->innerJoin('t.posHesap', 'h')
            ->where('h.kod = :kod')
            ->andWhere('t.aktif = :aktif')
            ->setParameter('kod', strtolower(trim($posHesapKodu)))
            ->setParameter('aktif', true)
            ->orderBy('t.taksitSayisi', SortDirection::Ascending)
            ->addOrderBy('t.sadeceTicari', SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * @return list<PosTaksitOran>
     */
    public function findByPosHesap(PosHesap $hesap): array
    {
        /** @var list<PosTaksitOran> $result */
        $result = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(PosTaksitOran::class, 't')
            ->where('t.posHesap = :hesap')
            ->setParameter('hesap', $hesap)
            ->orderBy('t.taksitSayisi', SortDirection::Ascending)
            ->addOrderBy('t.sadeceTicari', SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function findById(int $id): ?PosTaksitOran
    {
        return $this->entityManager->find(PosTaksitOran::class, $id);
    }

    public function save(PosTaksitOran $oran, bool $flush = true): void
    {
        $this->entityManager->persist($oran);
        if ($flush) {
            $this->entityManager->flush();
        }
    }

    public function remove(PosTaksitOran $oran, bool $flush = true): void
    {
        $this->entityManager->remove($oran);
        if ($flush) {
            $this->entityManager->flush();
        }
    }
}

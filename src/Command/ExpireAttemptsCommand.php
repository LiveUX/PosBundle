<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Command;

use LiveUX\PosBundle\Repository\OdemeDenemeRepository;
use LiveUX\PosBundle\Security\EphemeralCardVault;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Lock\LockFactory;

/**
 * Süresi dolmuş bekleyen 3D Secure ödeme denemelerini eşzamanlı callback kilidine saygı duyarak EXPIRED durumuna geçirir.
 */
#[AsCommand(
    name: 'liveux:pos:expire-attempts',
    description: 'Süresi dolmuş bekleyen 3D Secure ödeme denemelerini zaman aşımı (EXPIRED) olarak işaretler.',
)]
final class ExpireAttemptsCommand extends Command
{
    public function __construct(
        private readonly OdemeDenemeRepository $repository,
        private readonly ?ClockInterface $clock = null,
        private readonly ?LockFactory $lockFactory = null,
        private readonly ?EphemeralCardVault $ephemeralCardVault = null,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $now = $this->clock?->now() ?? new \DateTimeImmutable();
        // Sınır saniyede devam eden canlı banka callback provizyonlarıyla yarışmamak için 60 sn güvenlik tamponu uygula
        $cutoff = $now->modify('-60 seconds');
        $expired = $this->repository->findExpiredPending($cutoff, 200);
        $kapatilan = 0;

        foreach ($expired as $deneme) {
            $attemptId = $deneme->getId();
            $lock = $this->lockFactory?->createLock('liveux_pos_callback_' . hash('sha256', $attemptId), 30.0);
            if ($lock !== null && !$lock->acquire(false)) {
                continue;
            }

            try {
                if ($this->repository->markExpiredIfStillPending($attemptId, $now)) {
                    $this->ephemeralCardVault?->purge($attemptId);
                    ++$kapatilan;
                }
            } finally {
                $lock?->release();
            }
        }

        $io->success(sprintf('%d adet süresi dolmuş 3D Secure ödeme denemesi kapatıldı.', $kapatilan));

        return Command::SUCCESS;
    }
}

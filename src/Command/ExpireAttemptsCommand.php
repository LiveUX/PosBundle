<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Command;

use LiveUX\PosBundle\Repository\OdemeDenemeRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Süresi dolmuş bekleyen 3D Secure ödeme denemelerini EXPIRED durumuna geçirir.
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
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $now = $this->clock?->now() ?? new \DateTimeImmutable();
        $expired = $this->repository->findExpiredPending($now);

        foreach ($expired as $deneme) {
            $deneme->suresiDolduOlarakIsaretle($now);
        }

        if ($expired !== []) {
            $this->repository->flush();
        }

        $io->success(sprintf('%d adet süresi dolmuş 3D Secure ödeme denemesi kapatıldı.', count($expired)));

        return Command::SUCCESS;
    }
}

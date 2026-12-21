<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Command;

use LiveUX\PosBundle\Contract\PosAccountProviderInterface;
use LiveUX\PosBundle\Service\PosConnectionTester;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Belirtilen POS hesabının şifreli kimlik bilgilerini ve sürücü yapılandırmasını test eder.
 */
#[AsCommand(
    name: 'liveux:pos:test-connection',
    description: 'Belirtilen kodlu Sanal POS hesabının şifreli kimlik ve geçit yapılandırmasını doğrular.',
)]
final class TestConnectionCommand extends Command
{
    public function __construct(
        private readonly PosAccountProviderInterface $accountProvider,
        private readonly PosConnectionTester $tester,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('kod', InputArgument::REQUIRED, 'Test edilecek POS hesabının kodu (ör. garanti-bonus)')
            ->addOption('canli', null, InputOption::VALUE_NONE, 'Banka sorgu uç noktasına salt okunur kimlik/imza testi isteği gönderir (kart çekimi yapmaz).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $rawKod = $input->getArgument('kod');
        $kod = is_string($rawKod) ? trim($rawKod) : '';
        $liveCheck = (bool) $input->getOption('canli');

        $account = $this->accountProvider->getAccountByCode($kod);
        if ($account === null) {
            $io->error(sprintf('"%s" kodlu POS hesabı bulunamadı.', $kod));

            return Command::FAILURE;
        }

        $sonuc = $this->tester->test($account, null, $liveCheck);
        if (!$sonuc['basarili']) {
            $io->error($sonuc['mesaj']);

            return Command::FAILURE;
        }

        $io->success($sonuc['mesaj']);

        return Command::SUCCESS;
    }
}

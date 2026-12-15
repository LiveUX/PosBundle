<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Command;

use LiveUX\PosBundle\Service\DefaultTurkishBinSeeder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Yerel BIN tablosunu yerleşik Türkiye kataloğundan veya harici JSON dosyasından senkronize eder.
 */
#[AsCommand(
    name: 'liveux:pos:bin-sync',
    description: 'Yerel 6-8 haneli Türkiye BIN tablosunu yerleşik katalog veya JSON dosyasından günceller.',
)]
final class BinSyncCommand extends Command
{
    public function __construct(
        private readonly DefaultTurkishBinSeeder $seeder,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'dosya',
            'd',
            InputOption::VALUE_REQUIRED,
            'İçe aktarılacak harici BIN JSON dosya yolu (belirtilmezse yerleşik Türkiye kataloğu yüklenir).',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dosya = $input->getOption('dosya');

        if (is_string($dosya) && trim($dosya) !== '') {
            $sonuc = $this->seeder->importFromJsonFile(trim($dosya));
            $io->success(sprintf(
                'Harici BIN dosyası aktarıldı. Eklenen: %d, Güncellenen: %d, Atlanan: %d',
                $sonuc['eklenen'],
                $sonuc['guncellenen'],
                $sonuc['atlanan'],
            ));

            return Command::SUCCESS;
        }

        $sonuc = $this->seeder->seedBuiltinCatalog();
        $io->success(sprintf(
            'Yerleşik Türkiye BIN kataloğu senkronize edildi. Eklenen: %d, Güncellenen: %d',
            $sonuc['eklenen'],
            $sonuc['guncellenen'],
        ));

        return Command::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Command;

use LiveUX\PosBundle\Contract\CredentialEncryptorInterface;
use LiveUX\PosBundle\Contract\PosAccountProviderInterface;
use LiveUX\PosBundle\Gateway\PosGatewayRegistry;
use LiveUX\PosBundle\PosBundle;
use LiveUX\PosBundle\Repository\BinKayitRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sanal POS kurulum, AES-256-GCM şifreleme, BIN tablosu ve aktif hesap sağlık kontrolü.
 */
#[AsCommand(
    name: 'liveux:pos:doctor',
    description: 'LiveUX Sanal POS kurulumunu, AES-256-GCM şifrelemeyi, BIN tablosunu ve aktif banka POS hesaplarını denetler.',
)]
final class DoctorCommand extends Command
{
    public function __construct(
        private readonly CredentialEncryptorInterface $encryptor,
        private readonly PosAccountProviderInterface $accountProvider,
        private readonly PosGatewayRegistry $gatewayRegistry,
        private readonly ?BinKayitRepository $binRepository = null,
        private readonly bool $intermediariesEnabled = false,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title(sprintf('LiveUX PosBundle v%s Sistem Denetimi', PosBundle::VERSION));

        $rows = [];
        $hasError = false;

        // 1. AES-256-GCM şifreleme testi
        try {
            $sample = 'liveux-pos-saglik-testi';
            $enc = $this->encryptor->encrypt($sample, 'doctor');
            $dec = $this->encryptor->decrypt($enc, 'doctor');
            $ok = $dec === $sample;
            $rows[] = ['AES-256-GCM Şifreleme', $ok ? 'Tamam' : 'Hata', $ok ? 'Şifreleme ve çözme doğrulandı' : 'Çözülen veri uyuşmuyor'];
            if (!$ok) {
                $hasError = true;
            }
        } catch (\Throwable $e) {
            $hasError = true;
            $rows[] = ['AES-256-GCM Şifreleme', 'Hata', $e->getMessage()];
        }

        // 2. Kayıtlı adaptörler
        $rows[] = [
            'Kayıtlı Adaptör Sayısı',
            (string) count($this->gatewayRegistry->all()),
            $this->intermediariesEnabled ? 'Doğrudan Bankalar + Aracı Sürücüler (PayTR/iyzico/ParamPOS)' : 'Yalnızca %0 Komisyonlu Doğrudan Bankalar',
        ];

        // 3. Aktif POS hesapları
        try {
            $accounts = $this->accountProvider->getActiveAccounts();
            $fallbackCount = count(array_filter($accounts, static fn ($a): bool => $a->defaultFallback));
            $rows[] = [
                'Aktif POS Hesapları',
                (string) count($accounts),
                $accounts === []
                    ? 'Henüz aktif POS hesabı tanımlanmamış'
                    : sprintf('%d varsayılan yedek (fallback) hesap tanımlı', $fallbackCount),
            ];
        } catch (\Throwable $e) {
            $rows[] = ['Aktif POS Hesapları', 'Uyarı', 'Veritabanı tablosu henüz oluşturulmamış olabilir: ' . $e->getMessage()];
        }

        // 4. Yerel BIN tablosu
        if ($this->binRepository !== null) {
            try {
                $binCount = $this->binRepository->countAll();
                $rows[] = [
                    'Yerel BIN Kayıtları',
                    (string) $binCount,
                    $binCount === 0 ? 'Tablo boş; "php bin/console liveux:pos:bin-sync" çalıştırın.' : 'Yerel BIN tablosu hazır.',
                ];
            } catch (\Throwable $e) {
                $rows[] = ['Yerel BIN Kayıtları', 'Uyarı', 'BIN tablosu okunamadı: ' . $e->getMessage()];
            }
        }

        $io->table(['Bileşen', 'Durum', 'Detay'], $rows);

        if ($hasError) {
            $io->error('Sistem denetiminde kritik bir yapılandırma hatası tespit edildi.');

            return Command::FAILURE;
        }

        $io->success('LiveUX PosBundle temel denetimlerden geçti.');

        return Command::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Enum;

/**
 * Desteklenen doğrudan Türkiye banka Sanal POS'ları (%0 aracı komisyonu),
 * opsiyonel ödeme aracıları ve yerel test simülatörü.
 */
enum PosProvider: string
{
    // Doğrudan Banka Sanal POS'ları (%0 Aracı Komisyonu)
    case GARANTI_GVPS = 'garanti_gvps';
    case ISBANK_EST = 'isbank_est';
    case AKBANK_POS = 'akbank_pos';
    case AKBANK_EST = 'akbank_est';
    case ZIRAAT_EST = 'ziraat_est';
    case ZIRAAT_PAYFLEX = 'ziraat_payflex';
    case HALKBANK_EST = 'halkbank_est';
    case TEB_EST = 'teb_est';
    case QNB_PAYFOR = 'qnb_payfor';
    case QNB_EST = 'qnb_est';
    case YAPIKREDI_POSNET = 'yapikredi_posnet';
    case VAKIFBANK_VPOS = 'vakifbank_vpos';
    case VAKIFBANK_CP = 'vakifbank_cp';
    case KUVEYTTURK = 'kuveytturk';
    case DENIZBANK_INTERVPOS = 'denizbank_intervpos';
    case SEKERBANK_EST = 'sekerbank_est';
    case ALBARAKA_POSNET = 'albaraka_posnet';
    case VAKIFKATILIM = 'vakifkatilim';
    case ZIRAATKATILIM_PAYFOR = 'ziraatkatilim_payfor';

    // Opsiyonel Ödeme Aracıları (Fallback POS olarak kullanılabilir)
    case PAYTR = 'paytr';
    case IYZICO = 'iyzico';
    case PARAMPOS = 'parampos';

    // Yerel Geliştirme ve Birim Test Simülatörü
    case MOCK = 'mock';

    public function label(): string
    {
        return match ($this) {
            self::GARANTI_GVPS => 'Garanti BBVA (GVPS)',
            self::ISBANK_EST => 'Türkiye İş Bankası (EST / Asseco)',
            self::AKBANK_POS => 'Akbank (Yeni Sanal POS)',
            self::AKBANK_EST => 'Akbank (EST / Asseco)',
            self::ZIRAAT_EST => 'Ziraat Bankası (EST / Asseco)',
            self::ZIRAAT_PAYFLEX => 'Ziraat Bankası (PayFlex VPOS)',
            self::HALKBANK_EST => 'Halkbank (EST / Asseco)',
            self::TEB_EST => 'TEB (EST / Asseco)',
            self::QNB_PAYFOR => 'QNB Bank (PayFor)',
            self::QNB_EST => 'QNB Bank (EST / Asseco)',
            self::YAPIKREDI_POSNET => 'Yapı Kredi (PosNet)',
            self::VAKIFBANK_VPOS => 'VakıfBank (PayFlex VPOS 7/24)',
            self::VAKIFBANK_CP => 'VakıfBank (Ortak Ödeme / CP)',
            self::KUVEYTTURK => 'Kuveyt Türk (Sanal POS)',
            self::DENIZBANK_INTERVPOS => 'DenizBank (InterVPOS)',
            self::SEKERBANK_EST => 'Şekerbank (EST / Asseco)',
            self::ALBARAKA_POSNET => 'Albaraka Türk (PosNet v1)',
            self::VAKIFKATILIM => 'Vakıf Katılım (Sanal POS)',
            self::ZIRAATKATILIM_PAYFOR => 'Ziraat Katılım (PayFor)',
            self::PAYTR => 'PayTR (Opsiyonel Aracı)',
            self::IYZICO => 'iyzico (Opsiyonel Aracı)',
            self::PARAMPOS => 'ParamPOS (Opsiyonel Aracı)',
            self::MOCK => 'Yerel Test Simülatörü',
        };
    }

    /**
     * Doğrudan banka Sanal POS'u mu (%0 aracı komisyonu)?
     */
    public function isDirectBank(): bool
    {
        return !$this->isIntermediary() && $this !== self::MOCK;
    }

    /**
     * Opsiyonel ödeme aracısı (PayTR, iyzico, ParamPOS) mı?
     */
    public function isIntermediary(): bool
    {
        return match ($this) {
            self::PAYTR, self::IYZICO, self::PARAMPOS => true,
            default => false,
        };
    }

    public function defaultCardFamily(): ?CardFamily
    {
        return match ($this) {
            self::GARANTI_GVPS, self::TEB_EST, self::DENIZBANK_INTERVPOS, self::SEKERBANK_EST => CardFamily::BONUS,
            self::YAPIKREDI_POSNET, self::VAKIFBANK_VPOS, self::VAKIFBANK_CP, self::ALBARAKA_POSNET => CardFamily::WORLD,
            self::ISBANK_EST => CardFamily::MAXIMUM,
            self::AKBANK_POS, self::AKBANK_EST => CardFamily::AXESS,
            self::HALKBANK_EST => CardFamily::PARAF,
            self::QNB_PAYFOR, self::QNB_EST => CardFamily::CARDFINANS,
            self::KUVEYTTURK => CardFamily::SAGLAM_KART,
            self::ZIRAAT_EST, self::ZIRAAT_PAYFLEX, self::ZIRAATKATILIM_PAYFOR => CardFamily::BANKKART_COMBO,
            default => null,
        };
    }

    /**
     * TCMB EFT banka kodu.
     */
    public function defaultBankCode(): string
    {
        return match ($this) {
            self::ZIRAAT_EST, self::ZIRAAT_PAYFLEX => '0010',
            self::HALKBANK_EST => '0012',
            self::VAKIFBANK_VPOS, self::VAKIFBANK_CP => '0015',
            self::TEB_EST => '0032',
            self::AKBANK_POS, self::AKBANK_EST => '0046',
            self::SEKERBANK_EST => '0059',
            self::GARANTI_GVPS => '0062',
            self::ISBANK_EST => '0064',
            self::YAPIKREDI_POSNET => '0067',
            self::QNB_PAYFOR, self::QNB_EST => '0111',
            self::DENIZBANK_INTERVPOS => '0134',
            self::ALBARAKA_POSNET => '0203',
            self::KUVEYTTURK => '0205',
            self::ZIRAATKATILIM_PAYFOR => '0209',
            self::VAKIFKATILIM => '0210',
            self::PAYTR => 'PAYTR',
            self::IYZICO => 'IYZICO',
            self::PARAMPOS => 'PARAMPOS',
            self::MOCK => 'MOCK',
        };
    }

    /**
     * mews/pos 2.0 yapılandırma banka anahtarı.
     */
    public function mewsConfigKey(PosEnvironment $environment): ?string
    {
        if ($this === self::MOCK) {
            return null;
        }

        if ($environment === PosEnvironment::TEST) {
            return match ($this) {
                self::ISBANK_EST, self::AKBANK_EST, self::ZIRAAT_EST, self::HALKBANK_EST, self::TEB_EST, self::QNB_EST, self::SEKERBANK_EST => 'asseco',
                self::GARANTI_GVPS => 'garanti',
                self::AKBANK_POS => 'akbank-pos',
                self::ZIRAAT_PAYFLEX => 'ziraat-vpos',
                self::QNB_PAYFOR => 'qnbfinansbank-payfor',
                self::YAPIKREDI_POSNET => 'yapikredi',
                self::VAKIFBANK_VPOS => 'vakifbank',
                self::VAKIFBANK_CP => 'vakifbank-cp',
                self::KUVEYTTURK => 'kuveytpos',
                self::DENIZBANK_INTERVPOS => 'denizbank',
                self::ALBARAKA_POSNET => 'albaraka',
                self::VAKIFKATILIM => 'vakif-katilim',
                self::ZIRAATKATILIM_PAYFOR => 'ziraat-katilim-payfor',
                self::PAYTR => 'paytr',
                self::IYZICO => 'iyzico',
                self::PARAMPOS => 'param-pos',
            };
        }

        return match ($this) {
            self::GARANTI_GVPS => 'garanti',
            self::ISBANK_EST => 'isbank',
            self::AKBANK_POS => 'akbank-pos',
            self::AKBANK_EST => 'akbank',
            self::ZIRAAT_EST => 'ziraat-asseco',
            self::ZIRAAT_PAYFLEX => 'ziraat-vpos',
            self::HALKBANK_EST => 'halkbank',
            self::TEB_EST => 'teb',
            self::QNB_PAYFOR => 'qnbfinansbank-payfor',
            self::QNB_EST => 'finansbank',
            self::YAPIKREDI_POSNET => 'yapikredi',
            self::VAKIFBANK_VPOS => 'vakifbank',
            self::VAKIFBANK_CP => 'vakifbank-cp',
            self::KUVEYTTURK => 'kuveytpos',
            self::DENIZBANK_INTERVPOS => 'denizbank',
            self::SEKERBANK_EST => 'sekerbank',
            self::ALBARAKA_POSNET => 'albaraka',
            self::VAKIFKATILIM => 'vakif-katilim',
            self::ZIRAATKATILIM_PAYFOR => 'ziraat-katilim-payfor',
            self::PAYTR => 'paytr',
            self::IYZICO => 'iyzico',
            self::PARAMPOS => 'param-pos',
        };
    }

    /**
     * PayFlex V4 protokolü 3DS provizyon tamamlama adımında kart verisine yeniden ihtiyaç duyar.
     */
    public function requiresCardOn3DsComplete(): bool
    {
        return $this === self::VAKIFBANK_VPOS || $this === self::ZIRAAT_PAYFLEX;
    }

    /**
     * Banka/aracı 3DS dönüşünü GET sorgu parametresi olarak gönderiyor mu?
     */
    public function expectsGetCallback(): bool
    {
        return $this === self::VAKIFBANK_CP;
    }

    /**
     * Bilinen X-Frame-Options veya CSP frame-ancestors engeli varsa varsayılan olarak tam sayfa önerilir.
     */
    public function iframeKnownRestricted(): bool
    {
        return match ($this) {
            self::VAKIFBANK_CP, self::KUVEYTTURK, self::VAKIFKATILIM => true,
            default => false,
        };
    }

    /**
     * Admin panelinde bu sağlayıcı için zorunlu kimlik alanları.
     *
     * @return list<string>
     */
    public function requiredCredentialFields(): array
    {
        return match ($this) {
            self::MOCK => [],
            self::GARANTI_GVPS => ['merchantId', 'terminalId', 'username', 'password', 'storeKey'],
            self::ISBANK_EST, self::AKBANK_EST, self::ZIRAAT_EST, self::HALKBANK_EST, self::TEB_EST, self::QNB_EST, self::SEKERBANK_EST, self::QNB_PAYFOR, self::ZIRAATKATILIM_PAYFOR, self::DENIZBANK_INTERVPOS => ['merchantId', 'username', 'password', 'storeKey'],
            self::AKBANK_POS => ['merchantId', 'terminalId', 'storeKey'],
            self::YAPIKREDI_POSNET, self::ALBARAKA_POSNET => ['merchantId', 'terminalId', 'username', 'storeKey'],
            self::VAKIFBANK_VPOS, self::VAKIFBANK_CP, self::ZIRAAT_PAYFLEX => ['merchantId', 'terminalId', 'password'],
            self::KUVEYTTURK, self::VAKIFKATILIM => ['merchantId', 'terminalId', 'username', 'storeKey'],
            self::PAYTR => ['merchantId', 'password', 'storeKey'],
            self::IYZICO => ['merchantId', 'storeKey'],
            self::PARAMPOS => ['merchantId', 'username', 'password', 'storeKey'],
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}

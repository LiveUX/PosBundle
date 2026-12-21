<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Gateway\MewsPos;

use LiveUX\PosBundle\Contract\PosGatewayAdapterInterface;
use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Enum\ThreeDsMode;
use LiveUX\PosBundle\Exception\PosConfigurationException;
use LiveUX\PosBundle\Exception\PosGatewayException;
use LiveUX\PosBundle\Model\CardInput;
use LiveUX\PosBundle\Model\OrderContext;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Model\PosGatewayResult;
use LiveUX\PosBundle\Model\ThreeDsFormData;
use LiveUX\PosBundle\Security\RedactingPsrLogger;
use Mews\Pos\Factory\CreditCardFactory;
use Mews\Pos\Factory\PosFactory;
use Mews\Pos\Gateway\GarantiPos;
use Mews\Pos\Gateway\KuveytPos;
use Mews\Pos\Gateway\PayFlexCPV4Pos;
use Mews\Pos\Gateway\PayFlexV4Pos;
use Mews\Pos\Gateway\PosNetPos;
use Mews\Pos\Gateway\PosNetV1Pos;
use Mews\Pos\Gateway\VakifKatilimPos;
use Mews\Pos\Model\Card\CreditCardInterface;
use Mews\Pos\PosInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * %0 aracı komisyonlu doğrudan Türkiye banka Sanal POS'ları için mews/pos 2.0 adaptörü.
 * Garanti GVPS, İş Bankası / Akbank / Ziraat / Halkbank / TEB / QNB EST-Asseco,
 * Akbank Yeni POS, QNB PayFor, Yapı Kredi PosNet, VakıfBank PayFlex VPOS,
 * Kuveyt Türk ve DenizBank InterVPOS altyapılarını destekler.
 */
class MewsPosGatewayAdapter implements PosGatewayAdapterInterface
{
    private readonly ClientInterface $psr18Client;
    private readonly LoggerInterface $redactingLogger;

    public function __construct(
        private readonly MewsPosConfigResolver $configResolver,
        private readonly MewsPosAccountMapper $accountMapper,
        private readonly MewsPosResponseNormalizer $responseNormalizer,
        private readonly EventDispatcherInterface $eventDispatcher,
        ?HttpClientInterface $symfonyHttpClient = null,
        ?ClientInterface $psr18Client = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->psr18Client = $psr18Client ?? new Psr18Client($symfonyHttpClient);
        $this->redactingLogger = new RedactingPsrLogger($logger ?? new NullLogger());
    }

    public function supports(PosProvider $provider): bool
    {
        return $provider->isDirectBank();
    }

    public function prepare3DPayment(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        OrderContext $orderContext,
        CardInput $card,
        string $callbackUrl,
    ): ThreeDsFormData {
        $pos = $this->createPosGateway($account);
        $gatewayClass = $pos::class;
        $paymentModel = $this->resolvePreferred3DModel($gatewayClass);

        $order = $this->buildPaymentOrder($attempt, $orderContext, $callbackUrl);
        $mewsCard = $paymentModel === PosInterface::MODEL_3D_HOST
            ? null
            : $this->createMewsCard($pos, $card);

        try {
            $rawFormData = $pos->get3DFormData(
                $order,
                $paymentModel,
                PosInterface::TX_TYPE_PAY_AUTH,
                $mewsCard,
            );
        } catch (\Throwable $e) {
            throw new PosGatewayException(sprintf('3D Secure form verisi banka tarafından oluşturulamadı (%s): %s', $account->provider->label(), $e->getMessage()), null, $account->provider->value, $e);
        }

        if (is_string($rawFormData)) {
            $xmlError = $this->extractXmlErrorMessage($rawFormData);
            if ($xmlError !== null) {
                throw new PosGatewayException(sprintf('Banka 3D Secure başlatma isteğini reddetti (%s): %s', $account->provider->label(), $xmlError['message']), $xmlError['code'], $account->provider->value);
            }

            return new ThreeDsFormData(
                attemptToken: $attempt->getId(),
                resolvedMode: $attempt->getUcDsModu(),
                rawHtml: $rawFormData,
            );
        }

        return new ThreeDsFormData(
            attemptToken: $attempt->getId(),
            resolvedMode: $attempt->getUcDsModu(),
            gatewayUrl: $rawFormData['gateway'],
            method: $rawFormData['method'],
            inputs: $rawFormData['inputs'],
        );
    }

    public function complete3DPayment(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        array $callbackPayload,
        ?CardInput $card = null,
    ): PosGatewayResult {
        $pos = $this->createPosGateway($account);
        $gatewayClass = $pos::class;
        $paymentModel = $this->resolvePaymentModelForComplete($gatewayClass, $attempt);

        $order = [
            'id' => $attempt->getBankaSiparisNo(),
            'amount' => self::minorToFloat($attempt->getToplamTutarKurus()),
            'currency' => $attempt->getParaBirimi()->value,
            'installment' => $attempt->getTaksitSayisi() > 1 ? $attempt->getTaksitSayisi() : 0,
            'ip' => $this->normalizeIpv4($attempt->getMusteriIp()),
            'lang' => PosInterface::LANG_TR,
        ];

        $mewsCard = $card !== null ? $this->createMewsCard($pos, $card) : null;
        $stringPayload = $this->stringifyPayload($callbackPayload);

        try {
            $response = $pos->payment(
                $paymentModel,
                $order,
                PosInterface::TX_TYPE_PAY_AUTH,
                $mewsCard,
                $stringPayload,
            );
        } catch (\Throwable $e) {
            throw new PosGatewayException(sprintf('3D Secure ödeme tamamlama sırasında banka hatası oluştu (%s): %s', $account->provider->label(), $e->getMessage()), null, $account->provider->value, $e);
        }

        return $this->responseNormalizer->normalize($response, $pos->isSuccess(), $paymentModel);
    }

    public function cancel(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        string $clientIp = '127.0.0.1',
    ): PosGatewayResult {
        $pos = $this->createPosGateway($account);
        $gatewayClass = $pos::class;

        $cancelOrder = [
            'id' => $attempt->getBankaSiparisNo(),
            'currency' => $attempt->getParaBirimi()->value,
            'ref_ret_num' => $attempt->getBankaReferansNo(),
            'ip' => $this->normalizeIpv4($clientIp),
        ];

        if ($gatewayClass === GarantiPos::class) {
            $cancelOrder['amount'] = self::minorToFloat($attempt->getToplamTutarKurus());
        } elseif ($gatewayClass === KuveytPos::class) {
            $cancelOrder['remote_order_id'] = $attempt->getBankaUzakSiparisNo();
            $cancelOrder['auth_code'] = $attempt->getBankaOnayKodu();
            $cancelOrder['transaction_id'] = $attempt->getBankaIslemNo();
            $cancelOrder['amount'] = self::minorToFloat($attempt->getToplamTutarKurus());
        } elseif ($gatewayClass === VakifKatilimPos::class) {
            $cancelOrder['remote_order_id'] = $attempt->getBankaUzakSiparisNo();
            $cancelOrder['amount'] = self::minorToFloat($attempt->getToplamTutarKurus());
            $cancelOrder['transaction_type'] = PosInterface::TX_TYPE_PAY_AUTH;
        } elseif ($gatewayClass === PayFlexV4Pos::class || $gatewayClass === PayFlexCPV4Pos::class) {
            $cancelOrder['transaction_id'] = $attempt->getBankaIslemNo();
        } elseif ($gatewayClass === PosNetPos::class || $gatewayClass === PosNetV1Pos::class) {
            $cancelOrder['payment_model'] = $attempt->getBankaOdemeModeli() ?? PosInterface::MODEL_3D_SECURE;
        }

        try {
            $response = $pos->cancel($cancelOrder);
        } catch (\Throwable $e) {
            throw new PosGatewayException(sprintf('Aynı gün iptal (Void) işlemi banka tarafından tamamlanamadı (%s): %s', $account->provider->label(), $e->getMessage()), null, $account->provider->value, $e);
        }

        return $this->responseNormalizer->normalize($response, $pos->isSuccess(), $attempt->getBankaOdemeModeli());
    }

    public function refund(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        int $refundAmountMinor,
        string $clientIp = '127.0.0.1',
    ): PosGatewayResult {
        $pos = $this->createPosGateway($account);
        $gatewayClass = $pos::class;

        $refundOrder = [
            'id' => $attempt->getBankaSiparisNo(),
            'amount' => self::minorToFloat($refundAmountMinor),
            'order_amount' => self::minorToFloat($attempt->getToplamTutarKurus()),
            'currency' => $attempt->getParaBirimi()->value,
            'ref_ret_num' => $attempt->getBankaReferansNo(),
            'ip' => $this->normalizeIpv4($clientIp),
        ];

        if ($gatewayClass === KuveytPos::class) {
            $refundOrder['remote_order_id'] = $attempt->getBankaUzakSiparisNo();
            $refundOrder['auth_code'] = $attempt->getBankaOnayKodu();
            $refundOrder['transaction_id'] = $attempt->getBankaIslemNo();
        } elseif ($gatewayClass === VakifKatilimPos::class) {
            $refundOrder['remote_order_id'] = $attempt->getBankaUzakSiparisNo();
            $refundOrder['transaction_type'] = PosInterface::TX_TYPE_PAY_AUTH;
        } elseif ($gatewayClass === PayFlexV4Pos::class || $gatewayClass === PayFlexCPV4Pos::class) {
            $refundOrder['transaction_id'] = $attempt->getBankaIslemNo();
        } elseif ($gatewayClass === PosNetPos::class || $gatewayClass === PosNetV1Pos::class) {
            $refundOrder['payment_model'] = $attempt->getBankaOdemeModeli() ?? PosInterface::MODEL_3D_SECURE;
        }

        try {
            $response = $pos->refund($refundOrder);
        } catch (\Throwable $e) {
            throw new PosGatewayException(sprintf('İade işlemi banka tarafından tamamlanamadı (%s): %s', $account->provider->label(), $e->getMessage()), null, $account->provider->value, $e);
        }

        return $this->responseNormalizer->normalize($response, $pos->isSuccess(), $attempt->getBankaOdemeModeli());
    }

    public function queryStatus(PosAccountConfig $account, OdemeDeneme $attempt): PosGatewayResult
    {
        $pos = $this->createPosGateway($account);

        $statusOrder = [
            'id' => $attempt->getBankaSiparisNo(),
            'currency' => $attempt->getParaBirimi()->value,
            'ip' => $this->normalizeIpv4($attempt->getMusteriIp()),
        ];

        if ($attempt->getBankaUzakSiparisNo() !== null) {
            $statusOrder['remote_order_id'] = $attempt->getBankaUzakSiparisNo();
        }

        try {
            $response = $pos->status($statusOrder);
        } catch (\Throwable $e) {
            throw new PosGatewayException(sprintf('İşlem durum sorgulama başarısız (%s): %s', $account->provider->label(), $e->getMessage()), null, $account->provider->value, $e);
        }

        return $this->responseNormalizer->normalize($response, $pos->isSuccess(), $attempt->getBankaOdemeModeli());
    }

    public function supportsIframe3ds(PosAccountConfig $account): bool
    {
        if ($account->threeDsMode === ThreeDsMode::FULL_PAGE) {
            return false;
        }

        if ($account->threeDsMode === ThreeDsMode::MODAL_IFRAME) {
            return true;
        }

        return !$account->provider->iframeKnownRestricted();
    }

    protected function createPosGateway(PosAccountConfig $account): PosInterface
    {
        $bankConfig = $this->configResolver->resolve($account);
        $mewsAccount = $this->accountMapper->map($account, $bankConfig['class']);

        return PosFactory::create(
            $mewsAccount,
            $bankConfig,
            $this->eventDispatcher,
            null,
            $this->psr18Client,
            $this->redactingLogger,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPaymentOrder(
        OdemeDeneme $attempt,
        OrderContext $orderContext,
        string $callbackUrl,
    ): array {
        $email = $orderContext->customerEmail !== null && trim($orderContext->customerEmail) !== ''
            ? trim($orderContext->customerEmail)
            : 'musteri@ornek.local';
        $customerName = $orderContext->customerName !== null && trim($orderContext->customerName) !== ''
            ? trim($orderContext->customerName)
            : 'Müşteri';

        $order = [
            'id' => $attempt->getBankaSiparisNo(),
            'amount' => self::minorToFloat($attempt->getToplamTutarKurus()),
            'currency' => $attempt->getParaBirimi()->value,
            'installment' => $attempt->getTaksitSayisi() > 1 ? $attempt->getTaksitSayisi() : 0,
            'success_url' => $callbackUrl,
            'fail_url' => $callbackUrl,
            'ip' => $this->normalizeIpv4($orderContext->customerIp ?? $attempt->getMusteriIp()),
            'email' => $email,
            'name' => $customerName,
            'lang' => PosInterface::LANG_TR,
        ];

        // Kuveyt Türk TDV2.0.0 3DS2 zorunlu cihaz ve kart sahibi adres/telefon verileri
        if ($attempt->getSaglayici() === PosProvider::KUVEYTTURK) {
            [$gsmCc, $gsmNumber] = $this->normalizeTurkishPhone($orderContext->customerPhone);
            $order['payment_channel'] = '02';
            $order['buyer'] = [
                'email' => $email,
                'gsm_number_cc' => $gsmCc,
                'gsm_number' => $gsmNumber,
            ];
            $order['billing_address'] = [
                'city' => $orderContext->customerCity !== null && trim($orderContext->customerCity) !== '' ? trim($orderContext->customerCity) : 'İstanbul',
                'country' => $orderContext->customerCountryNumeric !== '' ? $orderContext->customerCountryNumeric : '792',
                'address' => $orderContext->customerAddress !== null && trim($orderContext->customerAddress) !== '' ? trim($orderContext->customerAddress) : 'Türkiye',
                'zip_code' => $orderContext->customerZipCode !== null && trim($orderContext->customerZipCode) !== '' ? trim($orderContext->customerZipCode) : '34000',
                'state' => $orderContext->customerState !== null && trim($orderContext->customerState) !== '' ? trim($orderContext->customerState) : '34',
            ];
        }

        return $order;
    }

    /**
     * @param class-string<PosInterface> $gatewayClass
     *
     * @return PosInterface::MODEL_3D_*
     */
    protected function resolvePreferred3DModel(string $gatewayClass): string
    {
        foreach ([
            PosInterface::MODEL_3D_SECURE,
            PosInterface::MODEL_3D_PAY,
            PosInterface::MODEL_3D_HOST,
        ] as $model) {
            if ($gatewayClass::isSupportedTransaction(PosInterface::TX_TYPE_PAY_AUTH, $model)) {
                return $model;
            }
        }

        throw new PosConfigurationException(sprintf('"%s" geçidi 3D Secure işlem modelini desteklemiyor.', $gatewayClass));
    }

    /**
     * @param class-string<PosInterface> $gatewayClass
     *
     * @return PosInterface::MODEL_3D_*
     */
    protected function resolvePaymentModelForComplete(string $gatewayClass, OdemeDeneme $attempt): string
    {
        $saved = $attempt->getBankaOdemeModeli();
        if (
            $saved === PosInterface::MODEL_3D_SECURE
            || $saved === PosInterface::MODEL_3D_PAY
            || $saved === PosInterface::MODEL_3D_HOST
        ) {
            return $saved;
        }

        return $this->resolvePreferred3DModel($gatewayClass);
    }

    protected function createMewsCard(PosInterface $pos, CardInput $card): CreditCardInterface
    {
        $supportedTypes = array_keys($pos->getCardTypeMapping());
        $mappedType = match ($card->brand) {
            CardBrand::VISA => CreditCardInterface::CARD_TYPE_VISA,
            CardBrand::MASTERCARD => CreditCardInterface::CARD_TYPE_MASTERCARD,
            CardBrand::TROY => CreditCardInterface::CARD_TYPE_TROY,
            CardBrand::AMEX => CreditCardInterface::CARD_TYPE_AMEX,
            CardBrand::OTHER => null,
        };

        if ($supportedTypes !== [] && ($mappedType === null || !in_array($mappedType, $supportedTypes, true))) {
            $mappedType = $supportedTypes[0];
        }

        return CreditCardFactory::createForGateway(
            $pos,
            $card->number,
            $card->expireYear,
            $card->expireMonth,
            $card->cvv,
            $card->holderName,
            $mappedType,
        );
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, string>
     */
    protected function stringifyPayload(array $payload): array
    {
        $result = [];
        foreach ($payload as $key => $value) {
            if (is_scalar($value)) {
                $result[$key] = (string) $value;
            }
        }

        return $result;
    }

    protected function normalizeIpv4(?string $ip): string
    {
        if ($ip !== null && filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4) !== false) {
            return $ip;
        }

        return '127.0.0.1';
    }

    protected static function minorToFloat(int $minorUnits): float
    {
        return round($minorUnits / 100, 2);
    }

    /**
     * @return array{0: string, 1: string} [ülke kodu, 10 haneli abone numarası]
     */
    protected function normalizeTurkishPhone(?string $rawPhone): array
    {
        $digits = preg_replace('/\D+/', '', $rawPhone ?? '') ?? '';
        if (str_starts_with($digits, '0090')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '90') && strlen($digits) >= 12) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0') && strlen($digits) === 11) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) !== 10) {
            return ['90', '5000000000'];
        }

        return ['90', $digits];
    }

    /**
     * Banka HTML 3D formu yerine doğrudan XML hata yanıtı döndüyse hata kodunu ve mesajını ayıklar.
     *
     * @return array{code: ?string, message: string}|null
     */
    protected function extractXmlErrorMessage(string $rawBody): ?array
    {
        $trimmed = ltrim($rawBody);
        if (stripos($trimmed, '<form') !== false || stripos($trimmed, '<!doctype html') !== false || stripos($trimmed, '<html') !== false) {
            return null;
        }

        if (!str_starts_with($trimmed, '<')) {
            return null;
        }

        $prev = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($trimmed);
            if ($xml === false) {
                return null;
            }

            $code = trim((string) ($xml->ResponseCode ?? $xml->ErrorCode ?? ''));
            $message = trim((string) ($xml->ResponseMessage ?? $xml->ErrorMessage ?? ''));
            if ($message === '' && $code === '') {
                return null;
            }

            return [
                'code' => $code !== '' ? $code : null,
                'message' => $message !== '' ? $message : ('Banka hata kodu: ' . $code),
            ];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }
}

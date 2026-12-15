<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Twig\Components;

use LiveUX\PosBundle\Controller\PaymentInitiateController;
use LiveUX\PosBundle\Enum\Currency;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Shadcn / Tailwind v4 tasarım diline uyumlu, canlı BIN & taksit çözümlemeli ve
 * 3D Secure Modal (Iframe) + Otomatik Tam Sayfa Fallback destekli ödeme formu bileşeni.
 *
 * Kullanım:
 *   <twig:LiveUX:Pos:CheckoutForm
 *       siparisReferansi="SIP-2026-001"
 *       :tutarKurus="149900"
 *       paraBirimi="TRY"
 *   />
 */
#[AsTwigComponent('LiveUX:Pos:CheckoutForm', template: '@LiveUXPos/components/checkout_form.html.twig')]
final class CheckoutForm
{
    public string $siparisReferansi = '';
    public int $tutarKurus = 0;
    public string $paraBirimi = 'TRY';
    public ?string $posKodu = null;
    public ?string $skin = null;
    public ?string $theme = null;
    public string $class = '';
    public string $butonMetni = 'Güvenli Ödeme Yap';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ?CsrfTokenManagerInterface $csrfTokenManager = null,
        private readonly string $defaultSkin = 'shadcn',
        private readonly string $defaultTheme = 'auto',
        private readonly int $mobileBreakpointPx = 640,
        private readonly int $iframeTimeoutMs = 15000,
    ) {
    }

    public function getResolvedSkin(): string
    {
        $candidate = $this->skin ?? $this->defaultSkin;

        return in_array($candidate, ['shadcn', 'default', 'minimal', 'unstyled'], true) ? $candidate : 'shadcn';
    }

    public function getResolvedTheme(): string
    {
        $candidate = $this->theme ?? $this->defaultTheme;

        return in_array($candidate, ['auto', 'light', 'dark'], true) ? $candidate : 'auto';
    }

    public function getResolvedCurrency(): Currency
    {
        return Currency::tryFrom(strtoupper(trim($this->paraBirimi))) ?? Currency::TRY;
    }

    public function getBinLookupUrl(): string
    {
        return $this->urlGenerator->generate('liveux_pos_bin_sorgula');
    }

    public function getInitiateUrl(): string
    {
        return $this->urlGenerator->generate('liveux_pos_odeme_baslat');
    }

    public function getCsrfToken(): string
    {
        if ($this->csrfTokenManager === null) {
            return '';
        }

        return $this->csrfTokenManager->getToken(PaymentInitiateController::CSRF_TOKEN_ID)->getValue();
    }

    public function getMobileBreakpointPx(): int
    {
        return $this->mobileBreakpointPx;
    }

    public function getIframeTimeoutMs(): int
    {
        return $this->iframeTimeoutMs;
    }
}

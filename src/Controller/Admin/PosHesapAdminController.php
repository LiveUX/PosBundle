<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Controller\Admin;

use LiveUX\PosBundle\Contract\PosAccountProviderInterface;
use LiveUX\PosBundle\Entity\PosHesap;
use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Form\PosHesapType;
use LiveUX\PosBundle\Model\PosCredentials;
use LiveUX\PosBundle\Repository\PosHesapRepository;
use LiveUX\PosBundle\Security\PosCredentialManager;
use LiveUX\PosBundle\Service\PosConnectionTester;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * Opsiyonel Admin Paneli: POS hesaplarını dinamik yönetir, kimlik bilgilerini AES-256-GCM ile şifreler
 * ve tek tıkla bağlantı testi çalıştırır.
 */
final readonly class PosHesapAdminController
{
    public function __construct(
        private PosHesapRepository $repository,
        private PosCredentialManager $credentialManager,
        private PosAccountProviderInterface $accountProvider,
        private PosConnectionTester $connectionTester,
        private FormFactoryInterface $formFactory,
        private Environment $twig,
        private UrlGeneratorInterface $urlGenerator,
        private ?CsrfTokenManagerInterface $csrfTokenManager = null,
        private ?AuthorizationCheckerInterface $authorizationChecker = null,
        private string $adminRole = 'ROLE_ADMIN',
    ) {
    }

    public function liste(): Response
    {
        $this->yetkiKontrol();

        return new Response($this->twig->render('@LiveUXPos/admin/hesaplar.html.twig', [
            'hesaplar' => $this->repository->findAllOrdered(),
        ]));
    }

    public function duzenle(Request $request, ?int $id = null): Response
    {
        $this->yetkiKontrol();

        $hesap = $id !== null ? $this->repository->findById($id) : new PosHesap('yeni-pos', 'Yeni Sanal POS', PosProvider::GARANTI_GVPS, PosEnvironment::TEST);
        if (!$hesap instanceof PosHesap) {
            throw new NotFoundHttpException('POS hesabı bulunamadı.');
        }

        $eskiKod = $hesap->getId() !== null ? $hesap->getKod() : null;
        $form = $this->formFactory->create(PosHesapType::class, $hesap);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $mevcutAyniKod = $this->repository->findByKod($hesap->getKod());
            if ($mevcutAyniKod instanceof PosHesap && $mevcutAyniKod->getId() !== $hesap->getId()) {
                $form->get('kod')->addError(new \Symfony\Component\Form\FormError('Bu hesap kodu başka bir Sanal POS hesabında zaten kullanılıyor.'));
            } else {
                $incoming = new PosCredentials(
                    merchantId: self::nullableString($form->get('merchantId')->getData()),
                    terminalId: self::nullableString($form->get('terminalId')->getData()),
                    username: self::nullableString($form->get('username')->getData()),
                    password: self::nullableString($form->get('password')->getData()),
                    storeKey: self::nullableString($form->get('storeKey')->getData()),
                    refundUsername: self::nullableString($form->get('refundUsername')->getData()),
                    refundPassword: self::nullableString($form->get('refundPassword')->getData()),
                );

                $hesap->setKimlikBilgileriSifreli($this->credentialManager->mergeAndEncrypt($hesap, $incoming, $eskiKod));
                $this->repository->save($hesap);

                return new RedirectResponse($this->urlGenerator->generate('liveux_pos_admin_hesaplar'));
            }
        }

        return new Response($this->twig->render('@LiveUXPos/admin/hesap_form.html.twig', [
            'hesap' => $hesap,
            'form' => $form->createView(),
        ]));
    }

    public function baglantiTesti(Request $request, int $id): Response
    {
        $this->yetkiKontrol();
        $this->csrfKontrol($request, 'liveux_pos_admin_test_' . $id);

        $hesap = $this->repository->findById($id);
        if (!$hesap instanceof PosHesap) {
            throw new NotFoundHttpException('POS hesabı bulunamadı.');
        }

        $config = $this->accountProvider->getAccountByCode($hesap->getKod());
        $sonuc = $config !== null
            ? $this->connectionTester->test($config, $request->getClientIp())
            : ['basarili' => false, 'mesaj' => 'POS yapılandırması çözümlenemedi.', 'detaylar' => []];

        if ($request->hasSession()) {
            $session = $request->getSession();
            if ($session instanceof \Symfony\Component\HttpFoundation\Session\Session) {
                $session->getFlashBag()->add($sonuc['basarili'] ? 'success' : 'error', $sonuc['mesaj']);
            }
        }

        return new RedirectResponse($this->urlGenerator->generate('liveux_pos_admin_hesaplar'));
    }

    public function sil(Request $request, int $id): Response
    {
        $this->yetkiKontrol();
        $this->csrfKontrol($request, 'liveux_pos_admin_sil_' . $id);

        $hesap = $this->repository->findById($id);
        if ($hesap instanceof PosHesap) {
            $this->repository->remove($hesap);
        }

        return new RedirectResponse($this->urlGenerator->generate('liveux_pos_admin_hesaplar'));
    }

    private function yetkiKontrol(): void
    {
        if ($this->authorizationChecker !== null && !$this->authorizationChecker->isGranted($this->adminRole)) {
            throw new AccessDeniedHttpException('POS yönetim paneline erişim yetkiniz yok.');
        }
    }

    private function csrfKontrol(Request $request, string $tokenId): void
    {
        if ($this->csrfTokenManager === null) {
            return;
        }

        $token = (string) $request->request->get('_token', '');
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken($tokenId, $token))) {
            throw new AccessDeniedHttpException('Güvenlik belirteci (CSRF) geçersiz.');
        }
    }

    private static function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}

<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Form;

use LiveUX\PosBundle\Entity\PosHesap;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Enum\ThreeDsMode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Admin panelinde POS hesabı oluşturma ve düzenleme formu.
 * Tüm hassas banka kimlik bilgileri mapped: false olarak alınır ve HTML içine asla geri basılmaz.
 */
final class PosHesapType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('kod', TextType::class, [
                'label' => 'Hesap Kodu',
                'help' => 'Benzersiz kısa kod (ör. garanti-bonus, isbank-maximum).',
            ])
            ->add('ad', TextType::class, [
                'label' => 'POS Görünen Adı',
                'help' => 'Admin paneli ve yönlendirme loglarında görünen ad.',
            ])
            ->add('saglayici', EnumType::class, [
                'class' => PosProvider::class,
                'label' => 'Banka / POS Sağlayıcı',
                'choice_label' => static fn (PosProvider $p): string => $p->label(),
            ])
            ->add('ortam', EnumType::class, [
                'class' => PosEnvironment::class,
                'label' => 'Çalışma Ortamı',
                'choice_label' => static fn (PosEnvironment $e): string => $e->label(),
            ])
            ->add('kartAilesi', EnumType::class, [
                'class' => CardFamily::class,
                'required' => false,
                'placeholder' => 'Otomatik / Belirtilmedi',
                'label' => 'Hedef Kart Ailesi',
                'choice_label' => static fn (CardFamily $f): string => $f->label(),
            ])
            ->add('bankaKodu', TextType::class, [
                'required' => false,
                'label' => 'Banka EFT Kodu (TCMB)',
                'help' => 'Örnek: 0062 (Garanti), 0064 (İş Bankası), 0067 (Yapı Kredi).',
            ])
            ->add('ucDsModu', EnumType::class, [
                'class' => ThreeDsMode::class,
                'label' => '3D Secure Modu',
                'choice_label' => static fn (ThreeDsMode $m): string => $m->label(),
            ])
            ->add('aktif', CheckboxType::class, [
                'required' => false,
                'label' => 'POS Hesabı Aktif',
            ])
            ->add('varsayilanYedek', CheckboxType::class, [
                'required' => false,
                'label' => 'Varsayılan Yedek (Fallback) POS',
                'help' => 'Kart ailesi veya bankası eşleşmeyen kartlar bu POS hesabına yönlendirilir.',
            ])
            ->add('oncelik', IntegerType::class, [
                'label' => 'Yönlendirme Önceliği',
                'help' => 'Yüksek değer önceliklidir.',
            ])
            ->add('taksitAktif', CheckboxType::class, [
                'required' => false,
                'label' => 'Taksit Seçenekleri Etkin',
            ])
            ->add('vadeFarkiMusteriyeYansit', CheckboxType::class, [
                'required' => false,
                'label' => 'Vade Farkını Müşteriye Yansıt',
                'help' => 'İşaretli değilse taksit komisyonunu firma karşılar.',
            ])
            ->add('minTaksitTutariKurus', IntegerType::class, [
                'label' => 'Minimum Taksit Tutarı (Kuruş)',
                'help' => 'Örnek: 100,00 TL için 10000 girin.',
            ])
            ->add('ticariKartTaksitAktif', CheckboxType::class, [
                'required' => false,
                'label' => 'Ticari Kart (B2B) Taksit Kuralları Etkin',
            ])
            ->add('mobilKirilimPx', IntegerType::class, [
                'label' => 'Mobil Tam Sayfa Fallback Genişliği (px)',
                'help' => 'Bu piksel değerinin altındaki ekranlarda otomatik Tam Sayfa 3DS kullanılır.',
            ])
            ->add('ucDsHashKontrolDevreDisi', CheckboxType::class, [
                'required' => false,
                'label' => '3DS Hash Kontrolünü Devre Dışı Bırak (Önerilmez)',
            ])
            // Şifreli saklanan gizli banka kimlik alanları (mapped: false)
            ->add('merchantId', PasswordType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Üye İşyeri No (Merchant ID / Client ID / API Key)',
                'attr' => ['placeholder' => 'Mevcut değeri korumak için boş bırakın', 'autocomplete' => 'new-password'],
            ])
            ->add('terminalId', PasswordType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Terminal ID / Müşteri No',
                'attr' => ['placeholder' => 'Mevcut değeri korumak için boş bırakın', 'autocomplete' => 'new-password'],
            ])
            ->add('username', TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'API Kullanıcı Adı / ProvUserID / PosNet ID',
                'attr' => ['placeholder' => 'Mevcut değeri korumak için boş bırakın', 'autocomplete' => 'off'],
            ])
            ->add('password', PasswordType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'API Parolası / Provision Password / Merchant Salt',
                'attr' => ['placeholder' => 'Mevcut değeri korumak için boş bırakın', 'autocomplete' => 'new-password'],
            ])
            ->add('storeKey', PasswordType::class, [
                'mapped' => false,
                'required' => false,
                'label' => '3D Store Key / Secret Key / EncKey / GUID',
                'attr' => ['placeholder' => 'Mevcut değeri korumak için boş bırakın', 'autocomplete' => 'new-password'],
            ])
            ->add('refundUsername', TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'İade Kullanıcı Adı (Opsiyonel - Garanti PROVRFF)',
                'attr' => ['placeholder' => 'Mevcut değeri korumak için boş bırakın', 'autocomplete' => 'off'],
            ])
            ->add('refundPassword', PasswordType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'İade Parolası (Opsiyonel)',
                'attr' => ['placeholder' => 'Mevcut değeri korumak için boş bırakın', 'autocomplete' => 'new-password'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PosHesap::class,
        ]);
    }
}

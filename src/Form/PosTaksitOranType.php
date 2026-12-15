<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Form;

use LiveUX\PosBundle\Entity\PosTaksitOran;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * POS bazlı taksit oranı, vade farkı ve B2B ticari kart kural formu.
 */
final class PosTaksitOranType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('taksitSayisi', IntegerType::class, [
                'label' => 'Taksit Sayısı',
                'attr' => ['min' => 2, 'max' => 18],
            ])
            ->add('komisyonOrani', TextType::class, [
                'label' => 'Komisyon / Vade Farkı Oranı (%)',
                'help' => 'Örnek: 2.45 veya 6.8000',
            ])
            ->add('minTutarKurus', IntegerType::class, [
                'required' => false,
                'label' => 'Minimum Tutar (Kuruş - Opsiyonel)',
            ])
            ->add('maxTutarKurus', IntegerType::class, [
                'required' => false,
                'label' => 'Maksimum Tutar (Kuruş - Opsiyonel)',
            ])
            ->add('bireyselGecerli', CheckboxType::class, [
                'required' => false,
                'label' => 'Bireysel Kartlarda Geçerli',
            ])
            ->add('ticariGecerli', CheckboxType::class, [
                'required' => false,
                'label' => 'Ticari Kartlarda Geçerli',
            ])
            ->add('sadeceTicari', CheckboxType::class, [
                'required' => false,
                'label' => 'Yalnızca Ticari Kartlara Özel Kural',
            ])
            ->add('vadeFarkiMusteriyeYansitOverride', ChoiceType::class, [
                'required' => false,
                'label' => 'Vade Farkı Paylaşımı',
                'placeholder' => 'POS Hesabı Varsayılanını Kullan',
                'choices' => [
                    'Müşteriye Yansıt' => true,
                    'Firma Karşılasın' => false,
                ],
            ])
            ->add('aktif', CheckboxType::class, [
                'required' => false,
                'label' => 'Aktif',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PosTaksitOran::class,
        ]);
    }
}

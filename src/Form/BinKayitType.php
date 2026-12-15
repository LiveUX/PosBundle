<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Form;

use LiveUX\PosBundle\Entity\BinKayit;
use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\CardType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Yerel BIN kaydı ekleme ve düzenleme formu.
 */
final class BinKayitType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('bankaKodu', TextType::class, [
                'label' => 'Banka EFT Kodu',
            ])
            ->add('bankaAdi', TextType::class, [
                'label' => 'Banka Adı',
            ])
            ->add('kartAilesi', EnumType::class, [
                'class' => CardFamily::class,
                'label' => 'Kart Ailesi',
                'choice_label' => static fn (CardFamily $f): string => $f->label(),
            ])
            ->add('kartTipi', EnumType::class, [
                'class' => CardType::class,
                'label' => 'Kart Tipi',
                'choice_label' => static fn (CardType $t): string => $t->label(),
            ])
            ->add('kartMarkasi', EnumType::class, [
                'class' => CardBrand::class,
                'label' => 'Kart Markası',
                'choice_label' => static fn (CardBrand $b): string => $b->label(),
            ])
            ->add('ticariKart', CheckboxType::class, [
                'required' => false,
                'label' => 'Ticari Kart (B2B)',
            ])
            ->add('ulkeKodu', TextType::class, [
                'label' => 'Ülke Kodu',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => BinKayit::class,
        ]);
    }
}

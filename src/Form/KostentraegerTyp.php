<?php

namespace App\Form;

use App\Entity\Kostentraeger;
use App\Form\Typ\KontonummerTyp;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class KostentraegerTyp extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('bezeichnung', TextType::class)
            ->add('kontonummer', KontonummerTyp::class, ['label' => 'Bankverbindung (IBAN)', 'required' => false, 'help' => 'Konto, von dem aus erstattet wird.']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Kostentraeger::class]);
    }
}

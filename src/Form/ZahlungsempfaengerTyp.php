<?php

namespace App\Form;

use App\Entity\Zahlungsempfaenger;
use App\Form\Typ\KontonummerTyp;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ZahlungsempfaengerTyp extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class)
            ->add('kontoinhaber', TextType::class, ['required' => false])
            ->add('kontonummer', KontonummerTyp::class, ['label' => 'Bankverbindung (IBAN)', 'required' => false, 'help' => 'Wird bei neuen Rechnungen vorgeschlagen.']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Zahlungsempfaenger::class]);
    }
}

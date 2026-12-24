<?php

namespace App\Form;

use App\Entity\Zahlung;
use App\Enum\Zahlungsart;
use App\Form\Typ\BetragTyp;
use App\Form\Typ\KontonummerTyp;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ZahlungTyp extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('datum', DateType::class, ['input' => 'datetime_immutable'])
            ->add('betrag', BetragTyp::class, ['label' => 'Betrag (€)'])
            ->add('zahlungsart', EnumType::class, ['class' => Zahlungsart::class, 'choice_label' => static fn (Zahlungsart $z) => $z->bezeichnung()])
            ->add('kontonummer', KontonummerTyp::class, ['label' => 'Bezahlt von Konto (IBAN)', 'required' => false, 'help' => 'Bei Barzahlung leer lassen.', 'attr' => ['list' => 'eigene-konten', 'autocomplete' => 'off']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Zahlung::class]);
    }
}

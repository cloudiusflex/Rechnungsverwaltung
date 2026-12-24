<?php

namespace App\Form;

use App\Form\Typ\KontonummerTyp;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** Hält fest, dass die Gesamtsumme der Erklärung auf dem Empfängerkonto ist. */
final class EingangTyp extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('eingangsdatum', DateType::class, ['label' => 'Geld eingegangen am', 'input' => 'datetime_immutable', 'constraints' => [new Assert\NotNull()]])
            ->add('empfaengerkonto', KontonummerTyp::class, [
                'label' => 'Empfängerkonto (IBAN)',
                'attr' => ['list' => 'eigene-konten', 'autocomplete' => 'off'],
                'constraints' => [new Assert\NotBlank(), new Assert\Iban()],
            ]);
    }
}

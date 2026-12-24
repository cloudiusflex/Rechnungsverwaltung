<?php

namespace App\Form;

use App\Entity\Antrag;
use App\Form\Typ\KontonummerTyp;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Kostenübernahmeerklärung zu einem Antrag. */
final class ErklaerungTyp extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('erklaerungsdatum', DateType::class, ['label' => 'Datum der Erklärung', 'input' => 'datetime_immutable'])
            ->add('bearbeitungsnummer', TextType::class, ['required' => false])
            ->add('positionen', CollectionType::class, ['entry_type' => AntragspositionTyp::class, 'label' => false])
            ->add('eingangsdatum', DateType::class, ['label' => 'Geld eingegangen am', 'input' => 'datetime_immutable', 'required' => false, 'help' => 'Leer lassen, solange die Zahlung offen ist.'])
            ->add('erstattungskonto', KontonummerTyp::class, ['label' => 'Erstattet von Konto (IBAN)', 'required' => false, 'help' => 'Übernommen vom Kostenträger. Bleibt bei diesem Antrag stehen, auch wenn er später die Bank wechselt.'])
            ->add('empfaengerkonto', KontonummerTyp::class, ['label' => 'Empfängerkonto (IBAN)', 'required' => false, 'attr' => ['list' => 'eigene-konten', 'autocomplete' => 'off']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Antrag::class, 'validation_groups' => ['Default', 'erklaerung']]);
    }
}

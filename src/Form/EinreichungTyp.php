<?php

namespace App\Form;

use App\Validator\Datum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** Macht aus einem Entwurf mit einem Datum einen eingereichten Antrag. */
final class EinreichungTyp extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('datum', DateType::class, ['label' => 'Eingereicht am', 'input' => 'datetime_immutable', 'constraints' => [new Assert\NotNull(), new Datum()]]);
    }
}

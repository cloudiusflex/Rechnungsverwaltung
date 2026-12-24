<?php

namespace App\Form;

use App\Entity\Antragsposition;
use App\Form\Typ\BetragTyp;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class AntragspositionTyp extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('erstattungsbetrag', BetragTyp::class, ['label' => 'Erstattungsbetrag (€)'])
            ->add('bemerkung', TextType::class, ['label' => 'Grund bei Kürzung oder Ablehnung', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Antragsposition::class]);
    }
}

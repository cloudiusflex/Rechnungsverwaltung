<?php

namespace App\Form\Typ;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** IBAN, angezeigt in Vierergruppen, gespeichert ohne Leerzeichen. */
final class KontonummerTyp extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (?string $iban) => null === $iban ? null : trim(chunk_split($iban, 4, ' ')),
            static fn (?string $text) => null === $text ? null : strtoupper(preg_replace('/\s+/u', '', $text)),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['attr' => ['placeholder' => 'DE00 0000 0000 0000 0000 00', 'autocomplete' => 'off', 'spellcheck' => 'false']]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}

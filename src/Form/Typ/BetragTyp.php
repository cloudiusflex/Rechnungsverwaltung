<?php

namespace App\Form\Typ;

use App\Service\Betrag;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Eingabefeld in Euro, gespeichert wird in Cent. */
final class BetragTyp extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (?int $cent) => null === $cent ? null : Betrag::schreiben($cent),
            static function (?string $text): ?int {
                if (null === $text) {
                    return null;
                }
                try {
                    return Betrag::lesen($text);
                } catch (\InvalidArgumentException $e) {
                    throw new TransformationFailedException($e->getMessage(), 0, $e, $e->getMessage());
                }
            },
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off', 'placeholder' => '0,00', 'class' => 'betrag']]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}

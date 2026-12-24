<?php

namespace App\Form\Typ;

use App\Service\Rechnungsablage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/** Samba-Pfad einer Datei, gespeichert wird der Pfad innerhalb der Freigabe. */
final class DateipfadTyp extends AbstractType
{
    public function __construct(private readonly Rechnungsablage $ablage)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            fn (?string $pfad) => null === $pfad ? null : $this->ablage->sambaPfad($pfad),
            function (?string $text): ?string {
                if (null === $text) {
                    return null;
                }
                try {
                    return $this->ablage->relativerPfad($text);
                } catch (\InvalidArgumentException $e) {
                    throw new TransformationFailedException($e->getMessage(), 0, $e, $e->getMessage());
                }
            },
        ));
    }

    public function getParent(): string
    {
        return TextType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'dateipfad';
    }
}

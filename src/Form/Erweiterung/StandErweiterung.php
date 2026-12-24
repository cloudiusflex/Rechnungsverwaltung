<?php

namespace App\Form\Erweiterung;

use App\Entity\Antrag;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Verhindert, dass ein länger offenes Formular neuere Änderungen aus einem anderen Fenster überschreibt.
 *
 * Bei Formularen ohne eigenen Datensatz nennt die Option "stand_von" den Datensatz, auf den sie sich beziehen.
 * Das Formular merkt sich den Stand des Datensatzes beim Öffnen und lehnt das Speichern ab, wenn er nicht mehr stimmt.
 */
final class StandErweiterung extends AbstractTypeExtension
{
    private const MELDUNG = 'Nicht gespeichert: Der Eintrag wurde inzwischen geändert, zum Beispiel in einem anderen Fenster. Bitte die Seite neu öffnen und die Eingabe wiederholen.';

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $objekt = $options['stand_von'] ?? (null === $options['data_class'] ? null : $builder->getData());
        if (!\is_object($objekt) || !$this->em->contains($objekt)) {
            return;
        }
        $stand = $this->stand($objekt);
        $builder->add('stand', HiddenType::class, [
            'mapped' => false,
            'data' => $stand,
            'attr' => ['autocomplete' => 'off', 'data-stand' => ''],
            'constraints' => [new Assert\Sequentially([new Assert\NotBlank(message: self::MELDUNG), new Assert\EqualTo($stand, message: self::MELDUNG)])],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('stand_von', null)->setAllowedTypes('stand_von', ['null', 'object']);
    }

    /** Prüfsumme über alle Felder, bei einem Antrag samt seinen Positionen. */
    private function stand(object $objekt): string
    {
        $werte = $this->werte($objekt);
        if ($objekt instanceof Antrag) {
            foreach ($objekt->getPositionen() as $position) {
                $werte[] = $this->werte($position);
            }
        }

        return hash('sha256', serialize($werte));
    }

    /** @return array<string, mixed> */
    private function werte(object $objekt): array
    {
        /** @var ClassMetadata<object> $meta */
        $meta = $this->em->getClassMetadata($objekt::class);
        $werte = [];
        foreach ($meta->getFieldNames() as $feld) {
            $wert = $meta->getFieldValue($objekt, $feld);
            $werte[$feld] = match (true) {
                $wert instanceof \DateTimeInterface => $wert->format('Y-m-d'),
                $wert instanceof \BackedEnum => $wert->value,
                default => $wert,
            };
        }
        foreach ($meta->getAssociationNames() as $feld) {
            if ($meta->isSingleValuedAssociation($feld)) {
                $werte[$feld] = $meta->getFieldValue($objekt, $feld)?->getId();
            }
        }

        return $werte;
    }
}

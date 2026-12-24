<?php

namespace App\Form;

use App\Entity\Rechnung;
use App\Enum\Belegart;
use App\Form\Typ\BetragTyp;
use App\Form\Typ\DateipfadTyp;
use App\Form\Typ\KontonummerTyp;
use App\Form\Typ\ZahlungsempfaengerWahlTyp;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class RechnungTyp extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Der Stand vor der Eingabe, um eine automatisch gesetzte Fälligkeit mitzuführen.
        $vorher = [$builder->getData()?->rechnungsdatum, $builder->getData()?->faelligkeit];

        $builder
            ->add('belegart', EnumType::class, ['class' => Belegart::class, 'choice_label' => static fn (Belegart $b) => $b->bezeichnung()])
            ->add('zahlungsempfaenger', ZahlungsempfaengerWahlTyp::class, ['label' => 'Zahlungsempfänger', 'help' => 'Neue Namen werden automatisch angelegt.'])
            ->add('rechnungsnummer', TextType::class, ['required' => false, 'help' => 'Nur bei Rechnungen Pflicht.'])
            ->add('rechnungsdatum', DateType::class, ['input' => 'datetime_immutable'])
            ->add('faelligkeit', DateType::class, ['label' => 'Fälligkeit', 'input' => 'datetime_immutable', 'required' => false, 'help' => 'Bestimmt das Kalenderjahr in der Übersicht. Leer: wie das Rechnungsdatum.'])
            ->add('betrag', BetragTyp::class, ['label' => 'Rechnungsbetrag (€)'])
            ->add('kontoinhaber', TextType::class, ['required' => false, 'help' => 'Konto des Zahlungsempfängers.'])
            ->add('kontonummer', KontonummerTyp::class, ['label' => 'Kontonummer (IBAN)', 'required' => false])
            ->add('dateipfad', DateipfadTyp::class, ['label' => 'Rechnungsdatei', 'required' => false, 'help' => 'Die Datei wird nur verlinkt, nicht kopiert.'])
            ->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event) use ($vorher): void {
                /** @var Rechnung $rechnung */
                $rechnung = $event->getData();
                // Taxi, Rezepte und Ähnliches werden sofort bezahlt und haben keine eigene Fälligkeit.
                // Wird deren Belegdatum berichtigt, zieht die davon übernommene Fälligkeit mit.
                if (Belegart::Rechnung !== $rechnung->belegart && $vorher[0] && $vorher[0] == $vorher[1] && $rechnung->faelligkeit == $vorher[1]) {
                    $rechnung->faelligkeit = null;
                }
                $rechnung->faelligkeit ??= $rechnung->rechnungsdatum;
            })
            // Erst nach der Prüfung, sonst erscheint eine falsche IBAN zusätzlich als Fehler am Zahlungsempfänger.
            ->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
                /** @var Rechnung $rechnung */
                $rechnung = $event->getData();

                $empfaenger = $rechnung->zahlungsempfaenger;
                if ($empfaenger && null === $empfaenger->getId() && $event->getForm()->isValid()) {
                    $empfaenger->kontoinhaber = $rechnung->kontoinhaber;
                    $empfaenger->kontonummer = $rechnung->kontonummer;
                }
            }, -100);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Rechnung::class]);
    }
}

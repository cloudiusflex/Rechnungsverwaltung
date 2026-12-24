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
            ->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event): void {
                /** @var Rechnung $rechnung */
                $rechnung = $event->getData();
                // Taxi, Rezepte und Ähnliches werden sofort bezahlt und haben keine eigene Fälligkeit.
                $rechnung->faelligkeit ??= $rechnung->rechnungsdatum;

                $empfaenger = $rechnung->zahlungsempfaenger;
                if ($empfaenger && null === $empfaenger->getId()) {
                    $empfaenger->kontoinhaber = $rechnung->kontoinhaber;
                    $empfaenger->kontonummer = $rechnung->kontonummer;
                }
            });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Rechnung::class]);
    }
}

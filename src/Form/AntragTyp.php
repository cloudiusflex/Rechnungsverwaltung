<?php

namespace App\Form;

use App\Entity\Antrag;
use App\Entity\Kostentraeger;
use App\Entity\Rechnung;
use App\Repository\KostentraegerRepository;
use App\Repository\RechnungRepository;
use App\Service\Betrag;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class AntragTyp extends AbstractType
{
    public function __construct(private readonly RechnungRepository $rechnungen, private readonly KostentraegerRepository $kostentraeger)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Mit einer Erklärung sind Kostenträger und Rechnungen festgeschrieben, sonst gingen Beträge verloren.
        $antrag = $builder->getData();
        $gesperrt = null !== $antrag?->erklaerungsdatum;

        $alle = $this->kostentraeger->findeAlle();

        $builder
            ->add('kostentraeger', EntityType::class, [
                'label' => 'Kostenträger',
                'class' => Kostentraeger::class,
                'choice_label' => 'bezeichnung',
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('k')->orderBy('k.bezeichnung'),
                'placeholder' => 'Bitte wählen',
                'disabled' => $gesperrt,
            ])
            ->add('datum', DateType::class, ['label' => 'Eingereicht am', 'input' => 'datetime_immutable', 'required' => false, 'help' => 'Leer lassen, solange der Antrag ein Entwurf ist.'])
            ->add('bearbeitungsnummer', TextType::class, ['required' => false, 'help' => 'Vergibt der Kostenträger, kann später ergänzt werden.'])
            ->add('rechnungen', EntityType::class, [
                'class' => Rechnung::class,
                'choices' => $this->rechnungen->findeFuerJahr(),
                'choice_label' => static fn (Rechnung $r) => \sprintf('%s · %s € · vom %s, fällig %s', $r->getBezeichnung(), Betrag::schreiben($r->betrag), $r->rechnungsdatum->format('d.m.Y'), $r->faelligkeit->format('d.m.Y')),
                'choice_attr' => fn (Rechnung $r) => [
                    'data-cent' => $r->betrag,
                    'data-erledigt' => implode(' ', $this->erledigtBei($r, $antrag, $alle)),
                    'data-fremd' => implode(' ', array_map(static fn (Kostentraeger $k) => $k->getId(), array_filter($alle, static fn (Kostentraeger $k) => !$k->istZustaendigFuer($r) && !$r->verzichtBei($k) && !$r->stehtInAntragBei($k)))),
                ],
                'multiple' => true,
                'expanded' => true,
                'by_reference' => false,
                'setter' => static fn (Antrag &$antrag, iterable $rechnungen) => $antrag->setRechnungen($rechnungen),
                'disabled' => $gesperrt,
                'error_bubbling' => false,
            ]);
    }

    /**
     * Kostenträger, für die die Rechnung nicht mehr zur Auswahl angeboten wird. Das Ausblenden übernimmt app.js.
     *
     * @param list<Kostentraeger> $alle
     *
     * @return list<int>
     */
    private function erledigtBei(Rechnung $rechnung, ?Antrag $antrag, array $alle): array
    {
        $offen = $rechnung->nichtEingereichtBei($alle);
        $ids = [];
        foreach ($alle as $k) {
            $hier = $antrag?->kostentraeger === $k && \in_array($rechnung, $antrag->getRechnungen(), true);
            if (!$hier && !\in_array($k, $offen, true)) {
                $ids[] = $k->getId();
            }
        }

        return $ids;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Antrag::class, 'error_mapping' => ['positionen' => 'rechnungen']]);
    }
}

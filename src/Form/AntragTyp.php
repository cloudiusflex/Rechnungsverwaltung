<?php

namespace App\Form;

use App\Entity\Antrag;
use App\Entity\Kostentraeger;
use App\Entity\Rechnung;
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
    public function __construct(private readonly RechnungRepository $rechnungen)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Mit einer Erklärung sind Kostenträger und Rechnungen festgeschrieben, sonst gingen Beträge verloren.
        $gesperrt = null !== $builder->getData()?->erklaerungsdatum;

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
                'choice_label' => static fn (Rechnung $r) => \sprintf('%s · %s € · fällig %s', $r->getBezeichnung(), Betrag::schreiben($r->betrag), $r->faelligkeit->format('d.m.Y')),
                'multiple' => true,
                'expanded' => true,
                'by_reference' => false,
                'setter' => static fn (Antrag &$antrag, iterable $rechnungen) => $antrag->setRechnungen($rechnungen),
                'disabled' => $gesperrt,
                'error_bubbling' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Antrag::class, 'error_mapping' => ['positionen' => 'rechnungen']]);
    }
}

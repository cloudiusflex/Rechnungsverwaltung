<?php

namespace App\Form\Typ;

use App\Entity\Zahlungsempfaenger;
use App\Repository\ZahlungsempfaengerRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

/** Name mit Vorschlägen. Ein unbekannter Name wird mit der Rechnung als neuer Zahlungsempfänger angelegt. */
final class ZahlungsempfaengerWahlTyp extends AbstractType
{
    public function __construct(private readonly ZahlungsempfaengerRepository $empfaenger)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (?Zahlungsempfaenger $e) => $e?->name,
            function (?string $name): ?Zahlungsempfaenger {
                if (null === $name) {
                    return null;
                }
                if (!$empfaenger = $this->empfaenger->findeNachName($name)) {
                    $empfaenger = new Zahlungsempfaenger();
                    $empfaenger->name = $name;
                }

                return $empfaenger;
            },
        ));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['vorschlaege'] = $this->empfaenger->findBy([], ['name' => 'ASC']);
    }

    public function getParent(): string
    {
        return TextType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'zahlungsempfaenger_wahl';
    }
}

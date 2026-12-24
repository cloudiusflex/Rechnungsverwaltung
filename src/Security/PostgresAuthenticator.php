<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\CustomCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

final class PostgresAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly PostgresAnmeldung $anmeldung,
    ) {
    }

    public function authenticate(Request $request): Passport
    {
        // Vor der Zählung der Fehlversuche, die gleich nach dieser Methode beginnt.
        $this->anmeldung->stelleErreichbarkeitSicher();

        $name = $request->getPayload()->getString('benutzername');
        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $name);
        // Danach richtet sich die Sperre nach zu vielen Fehlversuchen.
        $request->attributes->set(SecurityRequestAttributes::LAST_USERNAME, $name);

        return new Passport(
            new UserBadge($name),
            new CustomCredentials(
                fn (#[\SensitiveParameter] string $passwort) => $this->anmeldung->pruefe($passwort),
                $request->getPayload()->getString('passwort'),
            ),
            [new CsrfTokenBadge('anmelden', $request->getPayload()->getString('_csrf_token'))],
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return new RedirectResponse($this->getTargetPath($request->getSession(), $firewallName) ?? $this->urls->generate('antraege'));
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        if (!$request->isMethodSafe() && 'abmelden' !== $request->attributes->get('_route')) {
            $request->getSession()->getFlashBag()->add('fehler', 'Nicht gespeichert: Die Anmeldung war abgelaufen. Bitte die letzte Eingabe wiederholen.');
        }

        return parent::start($request, $authException);
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->urls->generate('anmelden');
    }
}

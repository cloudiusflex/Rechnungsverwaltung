# Rechnungsverwaltung

Verwaltet Erstattungsanträge für Rechnungen, die du selbst bezahlst und bei Kostenträgern (zum Beispiel private Krankenversicherung und Beihilfe) einreichst. Symfony-Anwendung mit PostgreSQL für das Heimnetz, gedacht für eine Person.

## Ablauf

1. **Kostenträger** mit Bankverbindung anlegen, beliebig viele.
2. **Rechnung**, Rezept oder Taxibeleg erfassen und mit der Datei in der Samba-Freigabe verknüpfen. Die Datei wird nie kopiert oder verändert.
3. **Zahlungen** (Überweisung, Lastschrift, Karte oder bar) auf die Rechnung buchen. Die App vergleicht ihre Summe mit dem Rechnungsbetrag.
4. **Antrag** anlegen, je Kostenträger einen eigenen, mit beliebiger Auswahl an Rechnungen.
5. **Kostenübernahmeerklärung** erfassen: Erstattungsbetrag je Rechnung (0 bei Ablehnung), später das Datum des Zahlungseingangs.

Ein Antrag durchläuft die Phasen *Entwurf*, *Eingereicht*, *Erklärung erhalten* und *Erstattung eingegangen*, oder er endet als *Abgelehnt*. Die Phase ergibt sich aus den eingetragenen Daten.

## Regeln

- Restbetrag einer Rechnung = gezahlt minus bewilligte Erstattungen aller Kostenträger, mindestens 0. Zu viel Gezahltes zählt nicht mit.
- Der Restbetrag ist vorläufig, bis die Rechnung voll bezahlt ist und jeder zuständige Kostenträger entschieden hat. Bei einem Kostenträger, an den die Rechnung bewusst nicht geht, trägst du auf der Rechnungsseite „Wird nicht eingereicht“ ein.
- „Zuständig ab“ und „Zuständig bis“ beim Kostenträger beziehen sich auf das Rechnungsdatum. So macht ein neuer Kostenträger alte Jahre nicht wieder vorläufig.
- Das Kalenderjahr in der Jahresübersicht richtet sich nach der **Fälligkeit** der Rechnung. Für die Steuererklärung kann ein anderes Datum maßgeblich sein. Bitte dort prüfen.

## Installation auf Debian

Voraussetzung ist Debian 12 oder neuer (PHP ab 8.2).

```sh
sudo apt install postgresql nginx git unzip composer php-fpm php-cli php-pgsql php-xml php-mbstring php-intl php-gd
```

**1. Datenbank.** Mit diesem Benutzer und Passwort meldest du dich später in der App an.

```sh
sudo -u postgres createuser --pwprompt rechnungen
sudo -u postgres createdb --owner=rechnungen rechnungen
```

In `pg_hba.conf` muss für `127.0.0.1` die Methode `scram-sha-256` stehen (Standard bei Debian). Bei `trust` würde PostgreSQL jedes Passwort annehmen, deshalb verweigert die App dann die Anmeldung.

**2. Anwendung.**

```sh
sudo git clone https://github.com/cloudiusflex/rechnungsverwaltung /var/www/rechnungsverwaltung
sudo chown -R "$USER":www-data /var/www/rechnungsverwaltung
cd /var/www/rechnungsverwaltung
```

Datei `.env.local` anlegen:

```sh
APP_ENV=prod
APP_SECRET=<Ausgabe von: openssl rand -hex 32>
DATABASE_URL="postgresql://rechnungen:<Passwort>@127.0.0.1:5432/rechnungen?serverVersion=15&charset=utf8"
RECHNUNGEN_SAMBA_PFAD='\\nas\rechnungen'
RECHNUNGEN_ORDNER=/srv/samba/rechnungen
```

- `serverVersion` ist die Hauptversion von PostgreSQL (`psql --version`).
- Sonderzeichen im Passwort müssen URL-kodiert sein, zum Beispiel `%40` für `@`.
- `RECHNUNGEN_SAMBA_PFAD` ist die Freigabe, wie sie am PC heißt, `RECHNUNGEN_ORDNER` derselbe Ordner auf dem Server. Liegt die Freigabe auf einem anderen Gerät, muss sie dort nur lesbar eingehängt sein. Der Benutzer `www-data` braucht Leserechte.

```sh
chmod 640 .env.local
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate --no-interaction
sudo chown -R www-data:www-data var
```

**3. Webserver.** Als `/etc/nginx/sites-available/rechnungsverwaltung`, danach nach `sites-enabled` verlinken und nginx neu laden:

```nginx
server {
    listen 80;
    server_name rechnungen.local;   # Name oder IP-Adresse des Servers
    root /var/www/rechnungsverwaltung/public;

    location / { try_files $uri /index.php$is_args$args; }
    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php-fpm.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        internal;
    }
    location ~ \.php$ { return 404; }
}
```

Die App ist nur für das Heimnetz gedacht. Bitte keine Portfreigabe im Router einrichten. Ohne HTTPS wird das Passwort im Heimnetz unverschlüsselt übertragen.

## Aktualisieren und sichern

```sh
pg_dump -h 127.0.0.1 -U rechnungen rechnungen > sicherung.sql   # vor jeder Aktualisierung
git pull
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate --no-interaction
sudo -u www-data php bin/console cache:clear
```

## Entwicklung

Die Tests brauchen eine eigene Datenbank `rechnungen_test`, die sie bei jedem Lauf leeren. Zugangsdaten stehen in `.env.test` und lassen sich in `.env.test.local` überschreiben.

```sh
composer install
APP_ENV=test php bin/console doctrine:migrations:migrate --no-interaction
php bin/phpunit
```

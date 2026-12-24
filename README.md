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

- Zahlt die Praxis Geld zurück, passe Rechnungsbetrag und Zahlung an. Zahlt ein Kostenträger direkt an die Klinik, erfasse nur deinen Eigenanteil.
- Restbetrag einer Rechnung = gezahlt minus bewilligte Erstattungen aller Kostenträger, mindestens 0. Zu viel Gezahltes zählt nicht mit.
- Der Restbetrag ist vorläufig, bis die Rechnung voll bezahlt ist und jeder zuständige Kostenträger entschieden hat. Bei einem Kostenträger, an den die Rechnung bewusst nicht geht, trägst du auf der Rechnungsseite „Wird nicht eingereicht“ ein.
- Mit 128 MB Speicher für PHP (`memory_limit`) reicht das Formular „Neuer Antrag“ für etwa 5.000 Rechnungen. Danach das Limit erhöhen.
- „Zuständig ab“ und „Zuständig bis“ beim Kostenträger beziehen sich auf das Rechnungsdatum. So macht ein neuer Kostenträger alte Jahre nicht wieder vorläufig.
- Das Kalenderjahr in der Jahresübersicht richtet sich nach der **Fälligkeit** der Rechnung. Für die Steuererklärung kann ein anderes Datum maßgeblich sein. Bitte dort prüfen.

## Installation auf Debian

Voraussetzung ist Debian 12 oder neuer (PHP ab 8.2).

```sh
sudo apt install postgresql apache2 git unzip composer php-fpm php-cli php-pgsql php-xml php-mbstring php-intl php-gd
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

Die Datei muss für den Webserver lesbar sein, für andere nicht:

```sh
sudo chgrp www-data .env.local
chmod 640 .env.local
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate --no-interaction
sudo chown -R www-data:www-data var
```

**3. Webserver.** Als `/etc/apache2/sites-available/rechnungsverwaltung.conf`:

```apache
<VirtualHost *:80>
    # Name oder IP-Adresse des Servers
    ServerName rechnungen.local
    DocumentRoot /var/www/rechnungsverwaltung/public

    <Directory /var/www/rechnungsverwaltung/public>
        Require all granted
        AllowOverride None
        Options None
        DirectoryIndex index.php
        FallbackResource /index.php
    </Directory>

    <FilesMatch "\.php$">
        SetHandler "proxy:unix:/run/php/php-fpm.sock|fcgi://localhost"
    </FilesMatch>
    # Eine große Jahres-PDF braucht auf dem NAS länger
    ProxyTimeout 300
</VirtualHost>
```

Danach einschalten:

```sh
sudo a2enmod proxy_fcgi
sudo a2ensite rechnungsverwaltung
sudo a2dissite 000-default      # nur, wenn du die Apache-Standardseite nicht brauchst
sudo apache2ctl configtest && sudo systemctl reload apache2
```

Rufst du die App über die IP-Adresse auf und auf dem Server laufen weitere Apache-Seiten, trage die IP-Adresse als `ServerName` ein.

Die App ist nur für das Heimnetz gedacht. Bitte keine Portfreigabe im Router einrichten. Ohne HTTPS wird das Passwort im Heimnetz unverschlüsselt übertragen.

## Aktualisieren und sichern

```sh
pg_dump -h 127.0.0.1 -U rechnungen rechnungen > sicherung.sql   # vor jeder Aktualisierung
git pull
composer install --no-dev --optimize-autoloader --no-scripts      # var/ gehört www-data
sudo -u www-data php bin/console cache:clear
sudo -u www-data php bin/console doctrine:migrations:migrate --no-interaction
```

**Von nginx auf Apache wechseln.** Nur nötig, wenn die App bisher mit nginx lief. Datenbank, `.env.local` und Dateien bleiben unverändert.

1. Prüfen, ob nginx noch andere Seiten ausliefert: `ls /etc/nginx/sites-enabled /etc/nginx/conf.d`. Manche NAS-Oberflächen, zum Beispiel OpenMediaVault, laufen selbst über nginx. Dann nginx **nicht** abschalten: Beide können sich Port 80 nicht teilen.
2. Apache installieren. Die Meldung, dass er nicht starten konnte, ist normal, solange nginx Port 80 belegt: `sudo apt install apache2`
3. Die Apache-Datei wie oben unter „Webserver“ anlegen und die Befehle dort ausführen, aber ohne den letzten.
4. Umschalten:

   ```sh
   sudo apache2ctl configtest && sudo systemctl disable --now nginx && sudo systemctl restart apache2
   ```

Klappt etwas nicht, führt `sudo systemctl disable --now apache2 && sudo systemctl enable --now nginx` zurück zum alten Stand.

**Sicherung zurückspielen.** Das ersetzt den heutigen Stand vollständig, deshalb braucht es eine leere Datenbank:

```sh
sudo systemctl stop apache2
sudo -u postgres dropdb --force rechnungen
sudo -u postgres createdb --owner=rechnungen rechnungen
psql -h 127.0.0.1 -U rechnungen -v ON_ERROR_STOP=1 rechnungen < sicherung.sql
sudo systemctl start apache2
```

Stammt die Sicherung von einer älteren Version der App, danach noch einmal die Migrationen ausführen.

## Entwicklung

Die Tests brauchen eine eigene Datenbank `rechnungen_test`, die sie bei jedem Lauf leeren. Zugangsdaten stehen in `.env.test` und lassen sich in `.env.test.local` überschreiben.

```sh
composer install
APP_ENV=test php bin/console doctrine:migrations:migrate --no-interaction
php bin/phpunit
```

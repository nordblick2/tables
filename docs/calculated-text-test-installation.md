# Testinstallation – berechnete Textspalten

Nur für Testinstanzen. Vor dem Austausch Datenbank, Konfiguration und App-Dateien gemeinsam sichern. Keine neuere App-Version herunterstufen.

Jede neue Testversion erhält eine aufsteigende App-Version in appinfo/info.xml und konsistente npm-Metadaten. Die Quellcode-SHA identifiziert den Build zusätzlich. Bei Updates die App deaktivieren, das alte Verzeichnis außerhalb aller App-Pfade sichern und das neue Verzeichnis vollständig einsetzen. Nicht über bestehende Dateien entpacken.

Für den Docker-Container nextcloud-test (bei abweichendem App-Pfad entsprechend anpassen):

```sh
docker exec -u www-data nextcloud-test php /var/www/html/occ app:disable tables
# App-Verzeichnis nach Sicherung vollständig ersetzen.
docker exec -u www-data nextcloud-test php /var/www/html/occ app:enable tables
docker exec -u www-data nextcloud-test php /var/www/html/occ upgrade
docker exec -u www-data nextcloud-test php /var/www/html/occ status
docker exec -u www-data nextcloud-test php /var/www/html/occ config:app:get tables installed_version
docker restart nextcloud-test
docker exec nextcloud-test sh -c 'cd /var/www/html/custom_apps/tables && sha256sum -c BUILD-ASSETS.sha256'
```

Vor dem App-Austausch das Archiv mit `sha256sum -c SHA256SUMS` prüfen. Nach dem Neustart auf die HTTP-Bereitschaft warten; `/status.php` muss `installed: true`, `maintenance: false` und `needsDbUpgrade: false` melden. Die installierte Version muss 3.0.0-dev.4 sein. Der Neustart betrifft den PHP-Webserver, nicht den Browser.

Die Prüfsummen verifizieren die installierten Dateien, nicht den HTTP- oder Browser-Cache. Nach dem Upgrade die App im zuvor verwendeten Browserprofil neu öffnen und die Live-Aktualisierung prüfen. Bei Abweichungen die JavaScript-Netzwerkantworten und deren URLs vergleichen; ein privates Fenster dient als Kontrollgruppe. Ein manuelles Leeren des Browser-Caches ist eine Diagnose bzw. ein Workaround, kein Nachweis automatischer Invalidierung.

Die automatische Invalidierung muss mit zwei tatsächlich installierten Versionen und demselben Browserprofil ohne Cache-Löschung geprüft werden. Deutsch (de), Deutsch formal (de_DE) und Englisch separat prüfen.

Bei Rückkehr zur vorherigen Version den vollständigen konsistenten Sicherungsstand wiederherstellen.

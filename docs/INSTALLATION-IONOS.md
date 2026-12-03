# Installation auf IONOS (normales PHP-Webhosting, ohne Shell)

Für das Team von PROJEKT EX. Dieser Weg braucht weder SSH noch Datenbank noch Cron. Eingesetzt wird der Seitenordner, den `pex-backend build` vorbereitet hat.

## Voraussetzungen auf dem Webspace

| Punkt | Soll | Hinweis |
| --- | --- | --- |
| PHP | 8.1, 8.2 oder 8.3 | Im IONOS-Kundencenter unter Hosting → Webspace → PHP-Version einstellen. Code getestet mit 8.1.31 und 8.4. |
| Erweiterungen | `session`, `json`, `fileinfo`, `mbstring` (empfohlen), `gd` mit WebP (empfohlen), `zip` (für Sicherung) | Fehlt GD, nimmt der Editor Fotos bis 3 MB unverändert. Fehlt `zip`, ist nur der Sicherungs-Download aus. Alles andere läuft. |
| HTTPS | aktiv | Dann ist das Sitzungs-Cookie zusätzlich „Secure“. |
| `.htaccess` | wird beachtet (Apache) | Sicherheit hängt **nicht** nur daran: die Datendateien beginnen mit `<?php http_response_code(404); exit; ?>`. |
| Schreibrechte | der Ordner `data/` und `media/` muss für PHP beschreibbar sein | Bei IONOS normal. Sonst per SFTP Ordnerrechte 755 setzen. |

## Schritte

1. **Lokal bauen** (nicht auf dem Webspace): Kopie des fertigen Seitenordners anlegen und
   `./pex-backend build SEITENORDNER --firma "FIRMENNAME" --email KUNDE@MAIL --zugang-datei ../ZUGANG-FIRMA.txt`
   Die Zugangsdatei enthält Startpasswort und Notfall-Schlüssel. Sie liegt **außerhalb** des Seitenordners und gehört nicht auf den Webspace und nicht in Git.
2. **Hochladen:** den **ganzen** Seitenordner inklusive der versteckten Datei `.htaccess` und der Ordner `admin/`, `data/`, `media/` auf den Webspace laden (SFTP, z. B. FileZilla, oder Webspace-Explorer). In FileZilla „Versteckte Dateien anzeigen“ einschalten.
3. **Prüfen:**
   - `https://DOMAIN/data/pex/users.json.php` muss 403 oder 404 liefern (nie Inhalt).
   - `https://DOMAIN/admin/` zeigt die Anmeldung.
   - Anmelden, unter „Mehr“ Passwort ändern, einen Text ändern, veröffentlichen, auf der Seite prüfen, „Rückgängig“.
4. **Übergabe:** Zugangsdaten dem Kunden auf sicherem Weg geben (nicht per E-Mail im Klartext zusammen mit dem Notfall-Schlüssel). Kunden den Notfall-Schlüssel getrennt geben. Anleitung `ANLEITUNG-KUNDE.md` mitgeben.
5. **Danach nicht mehr per SFTP die Seiten-HTML überschreiben.** Sonst gehen Kundenänderungen verloren. Für Design-Änderungen siehe `GO-LIVE-WEBSEITE-STUDIO.md`.

## Wenn „Passwort vergessen“ keine Mail schickt

PHP-`mail()` ist bei manchen IONOS-Tarifen eingeschränkt. Dann bleibt der Notfall-Schlüssel. In `data/pex/config.json.php` kann `mail_from` auf eine Absenderadresse der eigenen Domain gesetzt werden (bessere Zustellung).

## Passwort und Notfall-Schlüssel beide verloren

Die Dateien `data/pex/users.json.php`, `config.json.php` und `login-guard.json.php` per SFTP in einen lokalen Ordner `SEITE/data/pex/` laden und dort ausführen:
`./pex-backend zugang-neu SEITE --zugang-datei ../ZUGANG-NEU.txt`
Danach genau diese drei Dateien wieder hochladen. Texte, Entwürfe, Versionen und Bilder bleiben unberührt. Der Kunde muss beim nächsten Login wieder ein eigenes Passwort festlegen.

## Sicherheit (kurz)

- Passwörter nur als bcrypt-Hash, Anmeldesperre nach 5 Fehlversuchen (15 Min.), Sitzung `HttpOnly` + `SameSite=Strict`, Zeitlimit 60 Min. ohne Aktivität
- Jede Änderung prüft ein CSRF-Token und die Herkunft der Anfrage.
- Texte werden bereinigt (kein Script, keine Ereignis-Attribute), Links nur `http(s)`, `mailto:`, `tel:`.
- Uploads: Typ wird am Inhalt geprüft, Bild wird neu kodiert (WebP), Skripte im Medienordner sind abgeschaltet.
- Kunden können keinen Code, kein CSS und kein JavaScript ändern.

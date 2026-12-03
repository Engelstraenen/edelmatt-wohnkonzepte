# Was WEBSEITE STUDIO / PROJEKT EX beim Go-live tun muss

1. **Echte Seite einsetzen.** Der Test lief mit der Stellvertreter-Seite FARBKANTE, weil die Spachteltechnik-Seite (ART OF SURFACE) nicht auf der Box lag. Mit der fertigen Seite wiederholen:
   `cp -r SEITE /tmp/seite-kopie && ./pex-backend build /tmp/seite-kopie --firma "..." --email ... --zugang-datei ZUGANG.txt`
   Danach lokal prüfen (`--test-router`, `php -S 127.0.0.1:8080 router.php` im Ordner) und `tests/security.py` plus `tests/e2e/…` durchlaufen lassen.
2. **Textfelder prüfen:** Im Editor jede Seite durchklicken. Was nicht änderbar sein soll (Struktur, Slogans, die zu den Animationen gehören), lässt sich ausnehmen. Texte in Scroll-Animationen (Wort-für-Wort-Effekte) nur kurz halten, sonst bricht das Layout.
3. **Videos:** Bilder, die auf einem `<video>` liegen, sind Standbild. Der Kunde kann das Video nicht tauschen (im Editor als Hinweis sichtbar). Vor Übergabe festlegen, ob das gewollt ist.
4. **IONOS:** Ablauf in `INSTALLATION-IONOS.md`. PHP-Version auf 8.1–8.3 stellen, HTTPS aktiv, `.htaccess` mit hochladen.
5. **CSP:** Der Build aktualisiert vorhandene Hash-Policies selbst. Wenn ihr danach Inline-Skripte der Seite ändert, `python3 tools/csp.py` wie gewohnt ausführen. Die `frame-ancestors`-Regel der Seite wird für `/admin/` überschrieben, damit die Vorschau im Editor funktioniert. Die Seite selbst bleibt gegen Einbettung geschützt.
6. **Zugangsdaten** getrennt vom Seitenordner aufbewahren (Passwort-Manager), nicht in Git, nicht in Tickets.
7. **Nach Go-live:** Seiten-HTML nicht mehr überschreiben. Ein automatisches Zusammenführen („Design geändert, Kundentexte behalten“) gibt es in v1.0 noch nicht. Bei Design-Änderungen nach Go-live: erst Sicherung ziehen, dann Änderungen gezielt von Hand einspielen oder Rückfrage an PROJEKT EX.
8. **Nicht Teil dieser Lieferung:** DNS, IONOS-Buchung, Go-live selbst, Shops (bleiben WordPress/WooCommerce), Push in WEBSEITE-STUDIO-Repos.

## Edelmatt Wohnkonzepte (Spachteltechnik, Slava Oborovski)

- **Quelle:** WEBSEITE STUDIO, lokal `/workspace/ws29/site/`. Vorschau: https://engelstraenen.github.io/demo-getlayers-01/edelmatt/. Diesen Ordner und das Repo **nicht** verändern und nichts dorthin pushen.
- **Arbeitskopie mit Backend:** `/workspace/ep-hq/systeme/kunden-backend/edelmatt-kopie/` (Fixture ohne Backend: `test/edelmatt-fixture-orig/`).
- **Build:** `./pex-backend build SEITE --firma "Edelmatt Wohnkonzepte" --email … --zugang-datei ZUGANG-Edelmatt.txt`
  Lokal testen zusätzlich `--test-router`, dann `php -S 127.0.0.1:8080 router.php`. `router.php` nicht auf den Webspace laden.
- **Seiten:** index, moeglichkeiten, referenzen, impressum, datenschutz. Keine Videos, keine CSP-Hash-Policy (alle Skripte als Datei). 249 änderbare Felder, 48 Bilder, 5 Farben.
- **Anschrift:** Impressum und Datenschutz enthalten noch den Platzhalter „NRW“. Die Felder dafür sind im Editor änderbar (Rechtstext, wird protokolliert). Slava kann die vollständige Anschrift selbst eintragen, sobald sie feststeht.
- **Besonderheiten:** Bilder in `<picture>` (Referenzen-Galerie) sind austauschbar; dabei werden die alten `srcset`-Quellen entfernt. Animationstitel (Wörter mit `data-up`) sind einzelne Textfelder, nicht die ganze Überschrift als HTML. Telefon steht auf der Startseite nur als Ziffernlink – der Generator nimmt solche `tel:`-Links mit auf.
- **Vor Go-live:** Felder durchsehen. Menü- und Logo-Texte sind mit änderbar; wenn das nicht gewollt ist, vor Übergabe ausnehmen. Kurze Animationswörter kurz halten. Impressum/Datenschutz erst mit echter Anschrift veröffentlichen.
- **Hosting:** IONOS, Ablauf wie oben. Kein DNS, keine Buchung, kein Livegang in dieser Lieferung.

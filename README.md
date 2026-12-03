# Edelmatt Wohnkonzepte — Vorschau mit Kunden-Backend

Statische Seite plus das portable Kunden-Backend von SYSTEME (pex-backend 1.0).  
GitHub Pages dient nur als **Vorschau**. Alle HTML-Seiten haben `noindex, nofollow`.  
Das ist **kein Livegang** auf IONOS oder einer Kundendomain.

## Vorschau

https://engelstraenen.github.io/edelmatt-wohnkonzepte/

Die frühere Demo bleibt unverändert unter  
https://engelstraenen.github.io/demo-getlayers-01/edelmatt/

## Was auf GitHub Pages läuft

- Startseite, Möglichkeiten, Referenzen, Impressum, Datenschutz (statisches HTML/CSS/JS)
- Design und Startbild unverändert (Originalfarben)

## Was erst auf IONOS (PHP 8.1–8.3) läuft

- Editor unter `/admin/`
- Texte, Bilder, Farben ändern, veröffentlichen, rückgängig, Versionen
- Anmeldung, Passwort ändern, „Passwort vergessen“
- `data/pex/` und `media/pex/` (Schreibrechte nötig)
- `.htaccess`-Schutz für Datendateien

`router.php` liegt bewusst nicht im Seitenordner (nur für lokale Tests mit `php -S`, siehe Paket).

## Vor dem Hochladen auf IONOS

Zugangsdaten werden **nicht** in diesem Repo gespeichert. Lokal, außerhalb des Seitenordners:

```
./pex-backend zugang-neu SEITENORDNER --zugang-datei ../ZUGANG-Edelmatt.txt
```

Die Zugangsdatei hat Rechte 0600, gehört nicht auf den Webspace und nicht in Git.  
Ablauf: `docs/INSTALLATION-IONOS.md`. Kundenanleitung: `docs/ANLEITUNG-KUNDE.md`.

Impressum und Datenschutz enthalten noch den Platzhalter „NRW“ (vollständige Anschrift fehlt).

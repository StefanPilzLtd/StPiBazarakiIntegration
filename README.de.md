# Bazaraki Listing Manager für Shopware 6 — 0.9.0

Eine unabhängige, experimentelle Shopware-Erweiterung von **[Stefan Pilz Ltd](https://stefanpilz.ltd)**. Der Code steht unter der [MIT-Lizenz](LICENSE), damit andere ihn nutzen, prüfen und weiterentwickeln können.

[English](README.md) · [Download 0.9.0](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/releases/tag/v0.9.0) · [Händleranleitung](docs/merchant/de-DE/guide.md) · [Fragen und Unterstützung](https://stefanpilz.ltd)

> **Öffentliche Vorabversion: Uns liegt keine vollständige, verifizierte Bazaraki-XML-Spezifikation vor. Ein erfolgreicher echter Import einschließlich Aktualisierung und Entfernung bei Bazaraki ist nicht nachgewiesen. Keine offizielle oder zertifizierte Bazaraki-Integration und keine Produktions- oder Shopware-Store-Freigabe.**

## Zweck und aktueller Stand

Das Plugin bereitet Shopware-Produkte als Kleinanzeigen vor, prüft die ausgewählten Daten und kann XML mit einem ausdrücklich bestätigten Händlerformat erzeugen. Bazaraki muss den XML-Import für das Geschäftskonto separat freischalten. Ein lokal erzeugter Feed bestätigt weder dessen Annahme noch Veröffentlichung, Aktualisierung oder Entfernung durch Bazaraki.

Die Veröffentlichung dient der Nutzung, Prüfung und Weiterentwicklung der vorhandenen Implementierung. Eine sofort einsatzbereite, nachweislich mit Bazaraki funktionierende Komplettlösung wird nicht versprochen.

## Fehlende Spezifikation und Bazaraki-Support

Wir haben Bazaraki nach der aktuellen XML-Spezifikation, einem vollständigen akzeptierten Beispiel, den Regeln für Import/Änderung/Entfernung und einem kontrollierten Entwicklertest gefragt. Die Antwort bestätigt XML-Import und Aktualisierung für berechtigte Geschäftskonten. Sie erklärt außerdem, dass es keine öffentliche oder Partner-API für Anzeigendaten, Statistiken, Leads, Nachrichten, Moderation oder andere Plattformfunktionen gibt und automatisches Auslesen untersagt ist.

**Für die technischen Fragen zur Fertigstellung war die erhaltene Support-Antwort nicht ausreichend hilfreich.** Ein vollständiges XML-Muster oder Schema, Feldgrenzen, die Zuordnung bestehender Anzeigen, Bildregeln, das Verhalten bei fehlenden Einträgen/leeren Feeds und ein kontrolliertes Testverfahren wurden nicht mitgeliefert. Diese Feststellung beschreibt die erhaltene Antwort. Sie behauptet weder, dass nirgendwo weitere Unterlagen existieren, noch dass XML-Integration unmöglich wäre.

Der öffentliche [Bazaraki-XML-Leitfaden](https://www.bazaraki.com/business-xml-guide/) dokumentiert Kategorieattribute, erlaubte Werte und Ortskennungen. In den geprüften Unterlagen fehlt der vollständige Aufbau samt Betriebsregeln des Feeds. Eine vollständige, vom Betreiber verifizierte Standardspezifikation oder XSD haben wir nicht. Eine XSD wäre hilfreich; ein vollständiges akzeptiertes Beispiel mit den notwendigen Verhaltensregeln kann ebenfalls ausreichen.

Deshalb lässt sich **pro Feed ein Händler-XML-Profil** einrichten und bestätigen. Die Bestätigung ist an den exakten Profilhash gebunden und stellt keine Betreiberzertifizierung dar. Die XML-Beispiele in den Tests verwenden absichtlich erfundene Elementnamen. Sie dürfen nicht als Bazaraki-Spezifikation in einem echten Feed verwendet werden. Details: [XML-Profile](docs/developer/xml-contract-profile.md), [Schnittstellenstand](docs/api/capabilities.md).

Wer ein akzeptiertes Bazaraki-Feedbeispiel, aktuelle technische Unterlagen oder Erfahrung mit dem Business-XML-Import hat, kann sich bei **[Stefan Pilz](https://stefanpilz.ltd)** melden. Zugangsdaten, Feed-Schlüssel, Kundendaten und nicht öffentliche Geschäftsdaten vor dem Teilen entfernen. Fremde Händlerfeeds nur mit entsprechender Erlaubnis weitergeben.

## Vorhandene Funktionen

- Native Shopware-Administration, Produktdetail-Tab und Einrichtung mit 18 Schritten; DE/EN/EL.
- Ausdrückliche Produktauswahl oder dynamische Produktgruppen; lokale Mehrfachaktionen für Einschluss, Ausschluss und verkauft.
- Kategorie-/Attributmapping mit statischen Werten, Zusatzfeldern, Eigenschaften und Wertübersetzungen. Acht geprüfte Profile sind enthalten, keine Volltaxonomie.
- Native EUR-Bruttopreise aus dem Verkaufskanal, Bestand/Mindestabnahme/Sicherheitspuffer, Vererbung und ausdrücklich gewählte repräsentative Varianten.
- Streng geprüftes, bestätigtes XML-Profil pro Feed, Strukturvorschau und gestreamte XML-Erzeugung.
- Native Messenger-Aufträge mit tatsächlichen Fortschrittszählern, Abbruch, Deduplizierung, begrenzter Wiederaufnahme und Statusanzeige nach erneutem Öffnen.
- Unveränderliche private Feeddateien, atomarer Feed-/Jobabschluss, überprüfter Abruf, gehashte Zugriffsschlüssel und Schlüsselrotation.
- Schutz des letzten gültigen Feeds bei Fehlern, leeren/ungültigen Daten, Duplikaten und ungewöhnlich vielen Entfernungen; periodische Bereinigung.
- Getrennte serverseitige Rollenrechte, lokale CSV-Diagnosen und signierte native Shopware-IAP-Prüfungen.
- Bereichsbezogene Anzeigenregeln, exakte Dezimalpreisregeln, Textvorlagen, Bildkopien ohne Änderung des Originals und manuell eingegebene Kostenszenarien; abhängig von den vorhandenen Funktionsberechtigungen.

## Nicht vorhanden oder nicht bestätigt

Keine nachgewiesene echte Bazaraki-Import-/Update-/Entfernungsabnahme und kein entfernter Anzeigen-/Moderationsstatus. Keine Bestellimporte, Käuferdatensammlung, Lead-/Nachrichtensynchronisierung, Plattformstatistiken oder automatische Promotion. Kein Scraping, kein Zugriff auf private Portal-/Mobil-APIs und keine Browser-Anzeigenschaltung. Kein mitgeliefertes Bazaraki-Konto, keine XML-Freischaltung, Partnerschaft, Zertifizierung oder Markenfreigabe. Kein registrierter kaufbarer IAP-Katalog und keine abgeschlossenen offiziellen Wildcard-/Kauf-/Upgrade-/Downgrade-Tests. Weitere Kompatibilitäts-, Sprach-, Betriebs- und Sicherheitsmatrizen bleiben offen.

## Voraussetzungen

| Voraussetzung | Geprüftes Ziel / Bedingung |
|---|---|
| Shopware | Selbst betriebenes **6.7.16.2**; Composer-Versionen bewusst exakt begrenzt |
| PHP | **8.4.x**, BCMath, DOM, mbstring, XMLWriter, GD und die normalen Shopware-Anforderungen |
| Verkaufskanal | EUR-Bruttopreise, konfigurierte Sprache, tatsächlich verfügbare berechtigte Produkte |
| Hintergrundverarbeitung | Native Shopware-Messenger-Worker; Scheduler für periodische Erzeugung/Bereinigung |
| Feedabruf | HTTPS sowie gemeinsame Datenbank/private Ablage für die beteiligten Prozesse |
| Bazaraki | Eigenes berechtigtes Geschäftskonto, XML-Freischaltung und bestätigtes vollständiges Händlerformat |

Bazaraki-Kontogebühren sind unabhängig vom Quellcode. Die MIT-Lizenz liefert keine Shopware-IAP-Berechtigung und entfernt keine vorhandenen Laufzeitprüfungen. Basic-Vorbereitung/Validierung und der Basic-Feed benötigen kein kostenpflichtiges Plugin-Angebot. Vorgesehene Premiumfunktionen bleiben ohne echte Berechtigung gesperrt; Angebote sind bislang nicht registriert. Keine Abonnements wegen einer angenommenen Bazaraki-API kaufen.

## Installation

Eine bereits vorhandene, ausdrücklich geeignete Wegwerf-/Staging-Testinstallation mit der genauen Zielversion verwenden. Wichtige Daten vorher sichern. Die ZIP enthält das Plugin mit kompilierter Administration, keine Shopware-Installation, Datenbank, Testbenutzer oder Entwicklerabhängigkeiten.

1. `StPiBazarakiIntegration-0.9.0.zip` und die `.sha256`-Datei aus dem [Release 0.9.0](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/releases/tag/v0.9.0) laden und Prüfsumme vergleichen.
2. In Shopware unter **Erweiterungen → Meine Erweiterungen** hochladen, installieren und aktivieren.
3. Die benötigten Bazaraki-Zusatzrechte in der nativen Rollenverwaltung zuweisen. Konfiguration, Produkte, Erzeugung und vertrauliche Feed-Schlüssel sind getrennte Rechte.
4. **Kataloge → Bazaraki Listing Manager → Einrichtung** öffnen.

Alternativ den ZIP-Ordner `StPiBazarakiIntegration` unter `custom/plugins/` der Testinstallation ablegen und im Shopware-Hauptverzeichnis ausführen:

```sh
php bin/console plugin:refresh
php bin/console plugin:install --activate StPiBazarakiIntegration
php bin/console assets:install
php bin/console cache:clear
```

Der frühere private `1.0.0`-Kandidat ist numerisch neuer als `0.9.0`. Die neue öffentliche Versionsbezeichnung ist kein geprüfter Downgrade-/Migrationspfad. Eine vorhandene Installation nicht zwangsweise zurückstufen; 0.9.0 in einer anderen bereits verfügbaren geeigneten Testinstallation prüfen.

## Feed einrichten

1. Händlerbezeichnung und tatsächlichen Standort anlegen, EUR-Brutto-Verkaufskanal und Anzeigensprache wählen.
2. Eine dynamische Produktgruppe oder ausdrücklich ausgewählte Produkte verwenden. Eine leere Auswahl exportiert nie automatisch den gesamten Katalog.
3. Kategorien, Pflichtattribute, wahrheitsgemäßen Zustand und geeignete Bilder zuordnen. Repräsentative Varianten und realen Bestand prüfen.
4. Vorschau öffnen, lokal validieren und das tatsächliche Ergebnis abwarten. Ein angenommener Hintergrundauftrag ist noch keine erfolgreiche Validierung.
5. Das vollständige akzeptierte XML-Format vom Betreiber beziehungsweise aus berechtigten Händlerunterlagen beschaffen. Elementnamen und Struktur im XML-Profil eintragen, Vorschau prüfen und das genaue Profil ausdrücklich bestätigen. Quellenangaben werden nur gespeichert, niemals abgerufen oder als Verifikation behandelt.
6. Konto-/Importberechtigung, Eigentum und Bildprüfung bestätigen; Feed-Erzeugung nur nach diesen Prüfungen aktivieren. Lokale Aktivierung erteilt keine Bazaraki-Erlaubnis.
7. Feed erzeugen und seine vertrauliche URL nur im autorisierten Importprozess an Bazaraki weitergeben. Einen kontrollierten Test ohne unbeabsichtigte öffentliche Anzeigen oder Gebühren vereinbaren.

Ein lokaler Verkauft-/Ausschlussstatus, ein fehlendes Produkt, ein deaktivierter Feed oder eine Deinstallation beweisen keine entfernte Deaktivierung. Das tatsächliche Betreiberverhalten muss bestätigt werden. Der Entfernungsschutz hält einen riskanten Neubau an.

## Betrieb und Datenschutz

Shopwares eigene Hintergrundverarbeitung muss funktionieren. Die Oberfläche zeigt tatsächliche verarbeitete/gültige/ungültige/ausgeschlossene Produkte, keine erfundene Prozentanzeige oder Restlaufzeit. Abbruch vor der endgültigen Speicherung erhält den alten Feed; nach der Commitgrenze wird ein Abbruch ausdrücklich abgelehnt. Aktive Aufträge werden nach erneutem Öffnen weiter verfolgt; alte Ergebnisse gelten nicht als neue Prüfung.

Feed-URLs enthalten Bearer-Geheimnisse. Nicht in öffentliche Issues, Bilder oder Protokolle übernehmen; Webserver/Proxy/APM müssen den gesamten Feedpfad redigieren. Schlüsselrotation widerruft den alten Schlüssel. Abrufe liefern nur zuvor geprüfte fertige Dateien, erzeugen nichts bei Bedarf und lesen keine Bazaraki-Daten aus.

Keine Herstellertelemetrie und kein Import von Käufer-/Kunden-/Bestelldaten. Abgeschlossene lokale Berichte werden bei funktionierender Verarbeitung nach 30 Tagen bereinigt; aktive Aufträge bleiben bis zur Auflösung erhalten. Aktuelles/vorheriges Artefakt bleiben, ältere verwaiste Dateien werden nach 24 Stunden gesammelt. Keep-data-Deinstallation erhält Plugindaten; vollständige Deinstallation entfernt nur eigene Tabellen/private Feeddateien. Optimierte Medienkopien verbleiben als Händler-Medien. Details: [Datenschutz und Aufbewahrung](docs/security/privacy.md).

## Entwicklung und Prüfungen

Vorhandene lokale Werkzeuge und eine bereits geeignete Testinstallation wiederverwenden. `make setup` und die frühere Compose-Umgebung nicht vorsorglich starten: Diese optionalen Skripte benötigen erheblichen Speicher und eine ausdrückliche Entscheidung des Betreibers. Native Fixtures niemals gegen einen Händlershop ausführen.

Mit PHP 8.4, Composer, Node 24, den Entwicklerabhängigkeiten und dem vorhandenen Shopware-Autoloader können im Plugin-Verzeichnis ohne neue Container oder Datenbank ausgeführt werden:

```sh
SHOPWARE_ROOT=/absoluter/pfad/zum/vorhandenen/testshop php dev/tools/vendor/bin/phpunit -c phpunit.xml
npm run lint
python3 scripts/check-snippets.py
python3 -m unittest discover -s tests/Tools -p 'test_*.py'
python3 scripts/package.py
```

Build und technische Validierung über die native Shopware CLI: [Entwicklungsanleitung](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/blob/main/dev/README.md). Datenbank-/Browsersuiten benötigen ausdrücklich autorisierte Wegwerf-Testdaten und laufen nacheinander. Zum Herunterladen oder Lesen des Plugins sind sie nicht erforderlich.

Letzte vollständige dokumentierte Laufzeitabnahme vom **25. November 2026**: 382 Unit-Tests / 1.259 Assertions, 245 native Prüfungen, 223 Admin-Browserchecks, 68 Storefrontchecks, 94,84 % Geschäftslogik-Abdeckung und vollständige Store-CLI-Prüfung. Das sind historische lokale Ergebnisse, keine echte Bazaraki-Abnahme, kein neuer vollständiger Test dieser Versions-/Paketänderung und kein Remote-CI-Nachweis. [Prüfnachweise](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/blob/main/docs/testing/README.md), [historischer Bericht](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/blob/main/docs/release-report-1.0.0.md). Die synthetische 100.000-Produkte-Messung gehört zu einem älteren Quellstand und ist keine aktuelle Leistungsgarantie.

Zur Vorbereitung von 0.9.0 am **2. Dezember 2026** wurden die 382 Unit-Tests / 1.259 Assertions mit der vorhandenen lokalen Laufzeit erneut erfolgreich ausgeführt. ESLint, identische Übersetzungsschlüssel, sieben Coverage-Werkzeugtests, Metadaten-, Paket- und Secret-Prüfungen werden im [Bericht zur öffentlichen Vorabversion](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/blob/main/docs/public-preview-0.9.0.md) festgehalten. Es wurden keine neuen Container oder vollständigen Shopware-Kopien angelegt.

Der geplante Quellenmonitor bleibt abgeschaltet; sein Zeitplan-Workflow ist aus dieser öffentlichen Fassung entfernt. Qualitäts-CI wird nur manuell gestartet. Die öffentliche Bereitstellung startet keinen regelmäßigen Monitoringdienst. Remote-CI ist keine Voraussetzung für lokale Nutzung oder Betrieb.

## Beiträge, Fragen und Kontakt

Hilfreich sind vollständige vom Betreiber akzeptierte Feedbeispiele, belegte Update-/Entfernungsregeln, sorgfältig belegte zusätzliche Kategorien, weitere native Kompatibilitäts-/Sprach-/Medien-/Workerprüfungen und nachvollziehbare Fehlerbehebungen. Synthetische Beispiele klar kennzeichnen. Backend-Rechte, IAP-Prüfungen und Schutz des letzten gültigen Feeds erhalten; keine geratenen offiziellen Felder, Scraping oder privaten Endpunkte ergänzen.

Technische Fehler mit Versionen, anonymisierten Fehlercodes und reproduzierbaren Schritten als [Issue](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/issues) melden oder einen Pull Request vorschlagen. Für Rückfragen, akzeptierte XML-Beispiele, Entwicklungsunterstützung und vertrauliche Informationen: **[Stefan Pilz Ltd — stefanpilz.ltd](https://stefanpilz.ltd)**. Unterstützung auf Anfrage; keine garantierte Antwortzeit, Zertifizierung oder Veröffentlichung.

## Lizenz und Marken

Eigener Projektcode und eigene Dokumentation stehen unter der [MIT-Lizenz](LICENSE), Copyright © 2026 Stefan Pilz Ltd. Shopware und Bibliotheken behalten ihre eigenen Lizenzen. Bazaraki-/Shopware-Marken und fremde Inhalte werden nicht mitlizenziert. Es wird keine Partnerschaft, Markenfreigabe oder Berechtigung an fremden Taxonomiedaten erteilt. Der kleine Interoperabilitätssnapshot ist keine vollständige Plattformdatenbank. [Dritthinweise](THIRD-PARTY-NOTICES.md).

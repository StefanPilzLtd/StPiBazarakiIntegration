# Pluginlieferung 1.0.0 – Stand 25. November 2026

Das installierbare [ZIP](../artifacts/StPiBazarakiIntegration-1.0.0.zip) enthält die eigenständige Shopware-Erweiterung mit kompilierter Administration und DE/EN/EL-Händleranleitungen. Geprüftes Ziel: **Shopware 6.7.16.2 / PHP 8.4.19**. Andere Versionen werden nicht als kompatibel deklariert.

**100 Dateien; SHA-256 `3a53941f3dd9492dadf85b2d04007b90393d8bf87f40e9220d6cf88de3d2b405`.** Keine Tests, Testlizenz-Provider, Entwicklerabhängigkeiten, Zugangsdaten oder fremden Core-/Storefront-Assets sind enthalten. Bytegenaue Installation und zwölf Lifecycleprüfungen in sechs Phasen bestanden in der separaten, in dieser Sitzung frisch vorbereiteten Datenbank `bazaraki_archive`. Die Dienste wurden aus dem extrahierten ZIP geladen. Die Abnahme prüft Datenbeibehaltung und vollständige eigene Deinstallation einschließlich Schutz fremder privater Dateien. [Beleg](testing/evidence/archive-final-2026-11-25.json).

## Fertiggestellter Funktionsablauf

Die Administration bietet jetzt alle notwendigen Eingaben für ein XML-Format pro Feed, Strukturvorschau, ausdrückliche Formatbestätigung, Händler-/Eigentums-/Bildprüfungen und Feed-Aktivierung. Die Bestätigung ist an den serverseitigen SHA-256 des genauen Profils gebunden; Formatänderungen entwerten sie. XML wird durch die normalen nativen Dienste erzeugt und aus privater, unveränderlicher Ablage geliefert. Keine DI- oder Codeänderung durch den Händler erforderlich. Quellenangaben werden nicht abgerufen und stellen keine Betreiberverifikation dar. [Formatbeschreibung](developer/xml-contract-profile.md).

Produktdaten kommen aus der nativen Sales-Channel-DAL einschließlich Vererbung, berechnetem Brutto-EUR-Preis, tatsächlichem Bestand und repräsentativer Variante. Regeln wählen Aktionen feldweise in der Reihenfolge Feed → Standort → Kategorie → Kombination → Produktübersteuerung. Prioritäten und widersprüchliche Gleichstände werden explizit behandelt; Preisregeln werden einmal angewendet und ändern keine Shoppreise. Die Oberfläche bietet die zugehörigen Regel-, Preis- und Texteditoren. [Regelhierarchie](developer/listing-rules.md).

Preis- und Vorlagenänderungen benötigen eigene serverseitige Feldrechte, auch bei Entfernung oder Änderungen verschachtelter Regeln. Kanonische Vergleiche sind strikt: numerisch aussehende unterschiedliche Texte werden nicht gleichgesetzt. Native Shopware-IAP-Prüfungen bleiben zusätzlich erforderlich; im ausgelieferten Code gibt es keinen Testlizenzschalter.

Messenger-Aufträge, Fortschritt, Abbruch/Wiederaufnahme, Stapelverarbeitung, dynamische Produktgruppen, Kategorie-/Attributmapping, Text-/Medienprüfung, Schlüsselrotation, sichere CSV-Diagnose, native Bildkopien, lokale Kostenszenarien, Retention und Schutz des letzten gültigen Feeds bleiben integriert. Es werden keine Anzeigen per Browser, privaten APIs oder Scraping veröffentlicht.

## Aktuell ausgeführte Abnahmen

| Prüfung | Tatsächliches Ergebnis |
|---|---|
| Vollständige PHPUnit-Suite | **382 Tests / 1.259 Assertions bestanden**, PHP 8.4.19, Xdebug 3.5.0. [Beleg](testing/evidence/unit-summary.json) |
| Native Varianten-/Preis-/XML-Konfiguration | **28 Prüfungen bestanden**: Parent/Child-Vererbung, Medien, Bestand, Mindestabnahme/Puffer, native Preise, Regeln, Übersteuerungen, Downgrade und Profilbestätigung. Premium nur expliziter Testprozess. [Beleg](testing/evidence/variants-pricing.json) |
| Native Feed-Erzeugung und Abruf | **15 Prüfungen bestanden**: ein echter DAL-Datensatz durch den normalen Basic-FeedBuilder, private Ablage, GET200, HEAD200, ETag304, HTTP426, Schlüsselwechsel und bytegleicher letzter gültiger Feed bei fehlerhaftem Neubau. Direkte HTTPS-Request-Objekte; kein TLS-Netzwerktest. [Beleg](testing/evidence/merchant-feed.json) |
| Gezielter Konsolen-Audit | Sechs native Ansichten: **eine `MtCheckbox`-Deprecation im Shopware-Core-Login**, keine weiteren erfassten Warnungen, keine Konsolen-/Seiten-/Request-/HTTP-Fehler. Quellstelle im installierten Core belegt; keine pauschale Null-Warnungs-Aussage. [Audit](testing/evidence/admin-console-audit.json). |
| Vollständige Shopware-CLI-Store-Prüfung | **Null Befunde und Toolfehler**, CLI0.21.0, Store-Compliance aktiv, PHP8.4. Built-in, ESLint, PHP CS Fixer, PHPStan, Prettier und Stylelint liefen; Twig mangels eigener Storefront-Templates übersprungen. Keine Baseline oder Checkausblendung. [Originalresultat](testing/evidence/shopware-cli-full.json) |
| Abhängigkeiten und Secrets | Tool-/npm-/tatsächliche Core-Lockdateien ohne bekannte Advisories oder als aufgegeben gemeldete Pakete; Gitleaks im aktuellen Quellstand und 16-Commit-Ausgangsverlauf ohne Fund; zusätzlich Paketinhalt geprüft. Zeitbezogene Scans, kein vollständiger Penetrationstest. |
| Finales ZIP | 100 Dateien bytegenau, zwölf native Lifecycleprüfungen bestanden. |
| Storefrontvergleich | **33 inaktive +35 aktive Prüfungen bestanden**: Home, Produkt/Preis, Kategorie, Suche, Canonical, Warenkorb, Checkout-Einstieg, Login/Passwortformulare und wiederholte Abrufe unverändert. Keine Bestellung, Kontoanlage, E-Mail oder externe Zahlung ausgelöst. |
| Administration im echten Browser | **203 Basic +20 positive Premiumprüfungen bestanden**, dazu vier echte HTTP-Prüfungen nach Rückbau des temporären Testproviders. Native Basic-Lizenz wiederhergestellt. HostPlaywright1.58 / Chromium145.0.7632.6; keine Routenmocks. [Beleg](testing/evidence/browser-finalization.json). |
| Aktuelle native Integration und HTTP-Rechte | **245 unterschiedliche Prüfungen bestanden**:79DAL +28Varianten/Preis/XML +20HTTP-Feldrechte +15Feed/Abruf +30Storage +44Messenger +29Queue-Recovery. [Beleg](testing/evidence/native-finalization.json). |
| Gemessene aktuelle Coverage | **1471/1551 =94,84% Geschäftslogik**, **1553/1670 =92,99% gesamte Runtime**. Unverändertes90%-Gate bestanden, Unit plus fünf echte native Xdebug-Berichte mit aktuellen Quellhashes. Keine Serviceausschlüsse oder geschätzten Browser-/Workerhits. [Beleg](testing/evidence/business-coverage.json). |

Die vor den heutigen Änderungen gemessene Lastmessung bis 100.000 synthetischen Produkten bleibt in [performance-native.json](testing/evidence/performance-native.json) erhalten. Sie ist kein neuer Benchmark des geänderten Quellstands, kein Vollindexierungs-/Variantenbenchmark und kein offizieller Importnachweis.

## Betreiberantwort und verbleibende Freigaben

Der Hersteller hat die Bazaraki-Antwort bereitgestellt: XML-Import/-Aktualisierung ist für berechtigte Geschäftskonten verfügbar; eine API/Partner-API für Anzeigenstatus, Performance, Leads/Nachrichten, Moderation oder andere Funktionen steht nicht zur Verfügung. Diese Korrespondenz wurde nicht unabhängig im Postfach authentifiziert. Vollständige Mail, private Links und Fußzeilendaten werden nicht gespeichert. [Datensparsamer Beleg](testing/evidence/operator-response-2026-11-25.json).

Der öffentliche Guide ist online und dokumentiert Kategorieattribute und Ortskennungen. Er lieferte in der geprüften Form keine vollständige Transporthülle. Deshalb wird kein erfundenes Standardformat als offizielles Bazaraki-Schema ausgeliefert. Ein Händler kann sein bestätigtes Format konfigurieren; die Tests verwenden ausdrücklich fiktive Elementnamen. **Ein vom Betreiber akzeptierter echter Import samt Aktualisierung und Entfernung ist noch nicht nachgewiesen.** Geschäftskonto-/XML-Freigabe, Taxonomie-/Markenrechte und Partnerstatus wurden diesem Projekt nicht erteilt. [Quellenbeobachtung](api/public-xml-contract-review-2026-11-25.json).

Das ausdrücklich beauftragte private GitHub-Repository wurde erstellt und der Ausgangsstand hochgeladen. Remote-Actions weist Jobs wegen Kontoabrechnung/Spending-Limit vor dem ersten Schritt ab. GitHub verlangt für den vorbereiteten Branchschutz dieses privaten Repositorys Pro. Keine Zahlung oder öffentliche Sichtbarkeit wurde ausgelöst. [Echte API-Antworten](testing/evidence/github-remote-2026-11-25.json).

Native IAP-Prüfung ist implementiert; Herstellerkatalog, echte Wildcard-/Kauf-/Upgrade-/Downgrade-Tests, bestätigter Store-Draft und abschließende Herstellerentscheidungen zu Lizenz/Preisen stehen aus. Es wurden keine bezahlten Angebote, öffentlichen Releases oder Store-Veröffentlichungen aktiviert. Lokale Tests und CLI sind keine Betreiber- oder Storefreigabe. **Produktions-/Storefreigabe bleibt daher offen.** Maßgeblich sind die [Release-Gates](developer/release-gates.json).

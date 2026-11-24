# Entwicklungsbericht – Evaluierungsziel 1.0.0

Stand: 24. November 2026. **Das Plugin ist nicht fertig und nicht produktiv oder für den Store freigegeben.** Die lokale Evaluierung wurde erweitert; technische Betreiberfreigaben und wesentliche eigene Qualitätsgates fehlen. Dieser Bericht ersetzt keine Abnahme des vollständigen Projektauftrags.

## Quellstand, Installation und Paket

Der implementierte Quellstand ist `db444e2da780778022814a0ecc1e994f30b5a5e0` auf lokalem `main`; spätere Testhelfer-/Nachweis-Commits sind im Git-Verlauf nachvollziehbar. Technischer Name: `StPiBazarakiIntegration`, Hersteller Stefan Pilz Ltd, Zypern. Die Composer-Grenzen sind exakt **Shopware 6.7.16.2 / PHP 8.4**. Andere Versionen werden nicht als kompatibel freigegeben.

Die frische Compose-Installation wurde tatsächlich ausgeführt. Der erste Versuch mit 6.7.16.1 scheiterte am heutigen Twig-/Shopware-Conflicts-Abhängigkeitskonflikt. Der [offizielle Patch 6.7.16.2](https://github.com/shopware/shopware/releases/tag/v 6.7.16.2) ermöglicht den Neuaufbau ohne Abschalten von Composer-Sicherheitsprüfungen. Zusätzlich wurden echte Setupfehler korrigiert: generische Datenbankadresse der Vorlage, leere `.env.local`, Platzhalter-Umgebungswerte des Images und UID/Cache-Verzeichnisse. Die isolierte Installation und native Plugin-Installation/Aktivierung sind erfolgreich. Bestehende Händlerinstallationen wurden nicht verändert.

Evaluierungs-ZIP: `artifacts/StPiBazarakiIntegration-1.0.0.zip`, SHA-256 `9374a9e26c25d330459e5c4f84bdbad3c89fbfe37a21fcdce9908056a9434622`. **Elf Lifecycle-Prüfungen in sechs Phasen** bestanden auf einer zusätzlichen frischen 6.7.16.2-Installation mit eigener Datenbank `bazaraki_archive`: Installation, Deaktivierung, Keep-data-Deinstallation, Wiederinstallation mit Daten, vollständige Entfernung eigener Tabellen/Dateien und saubere Wiederinstallation. **Alle 82 installierten Dateien** stimmen bytegenau mit dem ZIP überein; keine unerwarteten Restdateien. Das ZIP enthält Runtime, eigene kompilierte Administration, Icon, Lizenzhinweise, Händlerguides und Datenschutztext, keine Tests, Entwicklerabhängigkeiten oder privaten Testzugänge. Der künftige Versions-Upgradepfad bleibt ungetestet. [Archivnachweis](testing/evidence/archive-lifecycle.json).

Kein privates GitHub-Remote ist erreichbar. Der erneute App-Abruf von `StefanPilzLtd/StPiBazarakiIntegration` liefert 404; dies unterscheidet ein fehlendes Repository nicht von fehlender App-Freigabe. Die App bietet keine Repository-Erstellung, lokale GitHub-CLI ist nicht angemeldet. Der Hersteller hat den Weg „privat anlegen und App freigeben“ gewählt. Es gab keinen Push, Remote-CI-Lauf, produktiven Tag, öffentlichen Release oder Store-Upload. [Vorbereitete Einrichtung](developer/github-setup.md).

## Bazaraki-Anfrage und Zweck

Die Anfrage dient der vollständigen XML-Spezifikation, Testfreischaltung und schriftlichen Klärung von Import, Aktualisierung, Entfernung, Kategorien, Nutzungsrechten und Kosten. Die Shopware CLI kann diese Betreiberinformationen nicht bereitstellen. Partnerschafts-/Verzeichniseinträge sind ein zusätzlicher angefragter Teil des Projektauftrags und keine Voraussetzung, die wir selbst bestätigen könnten.

Die englische Anfrage wurde nach ausdrücklicher Nutzerfreigabe **einmal am 24.11.2026 um 20:32 UTC** über das [offizielle Pro-Formular](https://pro.bazaraki.com/) gesendet. Beobachtet: ein Submit, passender nativer POST mit HTTP 200/OK und sichtbare Erfolgsbestätigung. Verwendet wurden der bereitgestellte Firmenfooter, `contact@stefanpilz.ltd` und die zyprische Telefonnummer. Keine unabhängige Registerprüfung wird behauptet. [Datensparsame Quittung](partner/bazaraki/submission-receipt.json), [Bestätigungsbild](partner/bazaraki/submission-confirmation.png).

Der Hersteller hat die automatische zweisprachige Eingangsbestätigung im Chat übermittelt. Sie bestätigt laut dieser Korrespondenz den Eingang, **keinen Entwicklerzugang, keine Pro-Registrierung, Partnerschaft, XML-Freigabe oder fachliche Antwort**. Keine eigenständige Mailboxprüfung. Vollständiges Mailarchiv und privater Abmeldelink wurden nicht gespeichert. Kein erneuter Versand. Die griechische Vorlage bleibt ungesendet. [Zusammenfassung](partner/bazaraki/acknowledgement.json), [Partnerstatus](partner/bazaraki/status.md).

Die [Backlink-Liste](partner/bazaraki/integration-listings.md) unterscheidet öffentlich geprüfte Links, eingereichte Verzeichniseinträge und ausstehende Freischaltungen. Keiner dieser Einträge ist bestätigt; die eingereichte Kontaktanfrage ist keine Verzeichniseinreichung. Zugehörige Berichte werden zusätzlich im vorgegebenen zentralen Projektordner gespeichert, ohne andere Projekte zu verändern.

## Tatsächlicher Funktionsumfang

Sechs eigene DAL-Entitäten verwalten Konten, Standorte, Feeds, Kategorie-/Attributzuordnungen, Produktübersteuerungen und lokale Build-Berichte. Native Administration und Produktdetailroute bieten Einrichtung, Kanal-/Sprache, explizite Auswahl oder dynamische Produktgruppen, lokale Vorschau, Validierung, CSV und Schlüsselrotation.

Neu: native Auswahl für Produkt-Zusatzfelder und Eigenschaftsgruppen, kontrollierte Quell-/Ziel-Wertetabellen sowie Produkt-Mehrfachaktionen bis 100 IDs für aufnehmen, ausschließen und verkauft markieren. Serverseitige Verarbeitung ist atomar, dedupliziert IDs, bewahrt übrige Einstellungen, prüft Basic-Konto-/Feed-Grenzen und verhindert Wiederaktivierung gelöschter Produkte. Die Mapping-Rolle erhält die zum Editor erforderlichen Konfigurations-Leserechte. Periodische Berichtsbereinigung berücksichtigt auch deaktivierte Feeds; aktives Plugin und funktionierender Scheduler/Worker bleiben Voraussetzung.

EUR-Bruttopreise, physischer Bestand, Sicherheitsbestand, verkaufte Artikel, Variantenrepräsentanten, stabile Familien-IDs und Duplikatkontrollen sind implementiert und teilweise geprüft. Kein lokaler Zustand beweist Fernlöschung. Atomare Ablage friert bei Fehlern das letzte gültige Artefakt ein. **Die Dateisystemarchitektur ist noch nicht durch die vollständige Store-Prüfung freigegeben.**

Der [öffentliche XML-Leitfaden](https://www.bazaraki.com/business-xml-guide/) wurde für acht begrenzte Kategorieprofile und 549 District-IDs ausgewertet. Dies ist keine vollständige Taxonomie; Transporthülle, XSD, Freigabe und Redistributierungsrechte fehlen. Das gebündelte Transportprofil bleibt absichtlich unvollständig; produktiver XML-Build ist gesperrt. Keine privaten Endpunkte oder Anzeigen-Scraping.

Native Shopware-IAP-Prüfung und Tarifansicht sind implementiert. Der Herstellerkatalog ist unregistriert; Checkout/Refresh sind geschlossen. Offizielle Wildcard-Käufe, Upgrade/Downgrade und aktive Premium-Entitlements wurden nicht getestet. Unit-Test-Provider sind nur Testfixtures, keine Laufzeitfreischaltung. Leads/Nachrichten, externe Anzeigenstatus-, Analytics-, Promotion- oder Webhook-APIs sind nicht autorisiert nachgewiesen und werden nicht erfunden.

## Tatsächlich ausgeführte Prüfungen

| Prüfung | Ergebnis und Grenze |
|---|---|
| PHPUnit / PHP 8.4.19 / Xdebug 3.5.0 | **148 Tests, 214 Assertions bestanden**; keine offizielle Kauf-/Importsimulation als echt ausgegeben |
| Native Core/DAL/Controller | **70 Assertions bestanden** auf 6.7.16.2, einschließlich Zusatzfeld-/Eigenschaftszuordnung, Bulk und periodischer Retention |
| Browser-Hauptlauf | **23 Checks bestanden**, echte native HTTP-/Admin-Anmeldung ohne Routenmocks |
| Browser erweitert | **20 Checks bestanden**, DE/EL, Viewer und Produktdetail; zusätzlich **18 Mapping-/Bulk-Checks bestanden** |
| Storefront | **27 deaktivierte +29 aktivierte Checks bestanden** auf aktuellem 6.7.16.2-Stand; vollständige Matrix offen |
| PHPStan Level 8 | Keine Fehler, gesamte Runtime ohne Baseline/Ausschlüsse |
| PSR-12 / ESLint / Snippets | Sauber; 68 PHP-Dateien und 164 identische Schlüssel pro DE/EN/EL |
| Native CLI-Administration-Build | Bestanden, auch in frischem Compose; keine Core-JS/CSS ins ZIP übernommen |
| Vollständige CLI-Store-Prüfung | **Fehlgeschlagen: 14 Dateisystem-Fehler und eine Warnung**; Details unten |
| Composer-/npm-Audit | Keine Advisories in gesperrten Toolabhängigkeiten, npm und frischer Core 6.7.16.2-Installation zum Prüfzeitpunkt |
| Secret-Scan | Keine Funde in Git-sichtbarem aktuellem Quellstand; kein abgeschlossener Penetrationstest |
| ZIP-Lifecycle | Elf Prüfungen / sechs Phasen und 82 exakte Dateien bestanden |
| Remote-CI / offizielle Bazaraki-/IAP-Tests | Nicht ausgeführt; Zugänge/Freigaben fehlen |

Die zusammengeführte Abdeckung mit geprüften Quell-SHA-Werten beträgt **725/932 = 77,79% Geschäftslogik** und **794/1048 = 75,76% gesamte Runtime**. Das unveränderte 90-%-Gate scheitert. Alle Services, Controller, Queues und Lifecycle bleiben im Geschäftsgate; nur DAL-Boilerplate/Migration werden separat im Vollwert ausgewiesen. Browser- und Lifecycle-Treffer werden nicht als gemessene PHP-Coverage hinzugerechnet. [Abdeckung](testing/evidence/business-coverage.json).

Die volle Prüfung `shopware-cli extension validate . --full --store-compliance` wurde tatsächlich ausgeführt. Von anfänglich 33 Meldungen wurden veraltete DAL-/Context-Aufrufe, Snippet-Importe und Repository-/ID-Kriterien korrigiert. Es verbleiben **14 `shopware.forbidLocalDiskWrite`-Fehler** bei atomarer privater Ablage, Medien-Temporärdateien, CSV-Ausgabe und Deinstallation sowie eine Warnung zur unbekannten Mindest-PHP-Zuordnung des neuen Core. Meldungen zu `php://output` und temporären Dateien können Fehlalarme sein; reale Storage-/Store-Konformität ist dennoch offen. Keine Baseline oder Toolausschlüsse verstecken diese Befunde. Frühere einfache CLI-Ergebnisse sind kein Ersatz für diese vollständige Prüfung. [Originalresultat](testing/evidence/shopware-cli-full.json).

Der aktuelle Storefront-Vergleich auf 6.7.16.2 bestand 27 Prüfungen mit deaktiviertem und 29 mit aktiviertem Plugin: native Ansichten, gleicher Bruttopreis, Canonical, Warenkorb und Checkout-Einstieg. Es wurden keine Bestellung, Kontoanlage oder E-Mail ausgelöst. Die gesamte Zahlungs-/Proxy-/Cache-/Sprach-/Premium-/Variantenmatrix ist weiterhin offen. Frühere synthetische Streamingmessungen bis 100.000 Datensätze sind kein vollständiger DAL-/Multi-Feed-/Importbenchmark.

## Datenschutz, Store und verbleibende Arbeit

Keine Herstellertelemetrie, Käufer-/Bestellimporte oder Nachrichtenkopien. Feed-Schlüssel werden gehasht; Logsysteme müssen vollständige Schlüssel redigieren. Berichte werden beim Schreiben und im stündlichen Task nach 30 Tagen bereinigt, auch für deaktivierte Feeds. Bei Plugin-Deaktivierung oder gestörter Verarbeitung muss der Händler die Aufbewahrung sicherstellen. Keep-data lässt Daten bestehen; vollständige Deinstallation entfernt ausschließlich eigene Tabellen/private Feed-Dateien, keine Händlerprodukte. [Datenschutz](security/privacy.md).

DE/EN/EL-Händlerguides, Store-/IAP-/Marketingentwürfe, Original-Icons, Konzeptgrafiken und echte UI-Screenshots liegen vor. Keine Konzeptgrafik wird als Screenshot ausgegeben. Die sprachliche/accountbezogene Abnahme und Store-Metadaten-/Vertragsprüfung fehlen. Die SBOM erfasst 149 Komponenten einschließlich gesperrter Entwicklerabhängigkeiten; keine vollständige OS-/Core-Transitiveninventur wird behauptet. Monitoring offizieller Quellen ist vorbereitet, ohne Remote nicht aktiv. Kein Marketingversand, Partnerannouncement oder Website-Publishing.

**Eigene Arbeit bleibt offen:** Dateisystem-Store-Konformität, 90-%-Abdeckung, umfassende Funktions-/Fehler-/Premium-/Sprach-/Varianten-/Regressionsmatrix, Lasttests und vollständige Produktabnahme. **Externe Voraussetzungen bleiben offen:** schriftlicher Bazaraki-Vertrag/Freigaben, Hersteller-IAP-Katalog und offizieller Testzugang, privates GitHub/App-Zugriff und Remote-CI, Storeaccount/Verträge sowie verbindliche Preis-/Lizenzentscheidung. Erst danach sind offizieller Import/Update/Entfernung, Wildcardkäufe und Storefreigabe sinnvoll prüfbar.

[Release-Gates](developer/release-gates.json), [66-Punkte-Checkliste](project-checklist.md) und [Funktionsstatus](feature-status.md) bleiben maßgeblich. Das Evaluierungs-ZIP ist keine fertige Produktionslieferung.

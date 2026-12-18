# Versions-Historie

- 2.23 @ 18.12.2026 11:16
  - Änderung: Konfigurationsformular: Panel „Protokollierung und Debug“ (API-Aufrufe sammeln, Geheimnisse im Debug anzeigen), Modul-Informationen und Ressourcenverbrauch im Experten-Bereich, Version in der Kopfzeile
  - Änderung: Mindestversion Symcon 8.0
  - Änderung: bei Darstellungen werden auch beim Abschließen eines Modul-Updates keine Variablenprofile angelegt; OpenWeatherStation legt keine Variablenprofile mehr an (nutzt keine)
  - Neu: OpenWeatherStation mit Einstellung „Darstellungen statt Variablenprofilen“ (Variable _letzte Übertragung_ als Datum/Uhrzeit)
  - update submodule CommonStubs
    - Formular: Panel „Protokollierung und Debug“, Modul-Informationen als Dialog und auch im Debug
    - Darstellungen: negative Werte in roter Schrift, Wertanzeige mit Abstufung der Einheit, Dauer, Datenrate
    - AdjustAction() stellt die Darstellung passend zur Aktion um
    - CheckVarProfile4Value(): Texte auch ohne angelegtes Variablenprofil (Darstellungen)
    - bestehende Instanzen behalten beim Update die Variablenprofile (über `Migrate()`)

- 2.22.4 @ 15.12.2026 14:34
  - Änderung: bei gewählten Darstellungen werden keine Variablenprofile mehr angelegt (OpenWeatherData, OpenWeatherOneCall; OpenWeatherStation verwendet weiterhin Variablenprofile); vorhandene Profile bleiben erhalten
  - Neu: bei Darstellungen im Experten-Bereich „Nicht mehr benutzte Variablenprofile löschen“ (mit Rückfrage) statt „Variablenprofile erneut einrichten“
  - update submodule CommonStubs
    - Schaltfläche „Variablenprofile erneut einrichten“ bzw. „nicht mehr benutzte löschen“ (`DeleteVarProfiles()`)
    - fehlendes Profil beim Rückfall auf Variablenprofile nachlegen

- 2.22.3 @ 15.12.2026 13:09
  - Änderung (OpenWeatherData, OpenWeatherOneCall): bei gewählten Darstellungen erhalten auch die Variablen mit Standardprofilen eine Darstellung (Zeitpunkt der Messung, HTML-Boxen)
  - update submodule CommonStubs
    - Zuordnung der Standardprofile zu Darstellungen (`StandardProfile2Presentation()`)

- 2.22.2 @ 15.12.2026 08:51
  - update submodule CommonStubs
    - Darstellungen: Farben als Hintergrund wie im Profil
    - Statistik der API-Aufrufe: wechselnde Zahlen im Fehlertext von curl vereinheitlicht (gleiche Fehler werden zusammen gezählt)

- 2.22.1 @ 15.12.2026 08:20
  - Änderung (OpenWeatherOneCall): API-Version 4.0 im Konfigurationsformular als experimentell gekennzeichnet; bei Auswahl von 4.0 erscheint ein Hinweis (die tägliche Vorhersage ist derzeit nicht brauchbar), der bestätigt werden muss

- 2.22 @ 14.12.2026 15:25
  - Neu (OpenWeatherData, OpenWeatherOneCall): Darstellungen statt Variablenprofilen (ab Symcon 9.0), wählbar per Instanz-Eigenschaft; Voreinstellung bei neuen Instanzen Darstellungen, bestehende Instanzen behalten die Variablenprofile; betrifft alle Variablen mit eigenen Variablenprofilen
  - update submodule CommonStubs
    - Darstellungen statt Variablenprofilen: `CommonMaintainVariable()`, `VarProfile2Presentation()`, `IsNewInstance()` u. a.

- 2.21 @ 14.12.2026 14:56
  - Neu: Einstellungen zur Kommunikation (Timeout eines HTTP-Aufrufs, Anzahl der Wiederholungen nach einem Kommunikationsfehler, Pause zwischen den Versuchen); Voreinstellung 15s Timeout (bisher 30s), 2 Wiederholungen, 1s Pause
  - Änderung (OpenWeatherOneCall): bei API-Version 4.0 werden bei einem gescheiterten Abruf einer Vorhersage die übrigen Daten trotzdem übernommen
  - Neu (OpenWeatherOneCall): bei API-Version 4.0 Mindestabstand der Abrufe je Vorhersage (Voreinstellung: täglich 60 Minuten, minütlich/stündlich bei jeder Aktualisierung); dazwischen und bei einem gescheiterten Abruf werden die zuletzt abgerufenen Daten verwendet, Fehlerstatus und Warnung im Log erst, wenn diese älter als 3 Stunden (einstellbar) sind; die Variablen einer Vorhersage werden nur nach einem Abruf geschrieben; die tägliche Vorhersage wird nach einem Tageswechsel immer neu abgerufen; die Schaltfläche „Aktualisieren“ ruft immer alles ab
  - Fix (OpenWeatherOneCall): eine Antwort der API 4.0 ohne Einträge oder mit Lücken in der stündlichen bzw. täglichen Vorhersage wurde als erfolgreicher Abruf gewertet
  - Fix (OpenWeatherOneCall): bei API-Version 4.0 enthielt die Tagesvorhersage kurz nach Mitternacht als ersten Tag noch den Vortag

- 2.20.1 @ 07.12.2026 12:28
  - Fix: Schreibfehler in der Dokumentation
  - interne Änderungen
    - GitHub-Action (Style-Check) entfernt

- 2.20 @ 05.12.2026 10:55
  - Neu (OpenWeatherOneCall): Unterstützung der One Call API 4.0 (Auswahl „4.0“ unter API-Version); Anzeige der geschätzten API-Aufrufe pro Tag im Konfigurationsformular, mit Warnung oberhalb der 1000 freien Aufrufe
  - Änderung: bei HTTP-Fehlern wird die Fehlermeldung von OpenWeatherMap mit ins Log übernommen
  - Änderung (OpenWeatherOneCall): bei API-Version 4.0 entfallen die Variablen der Windböe in der Tagesvorhersage (werden von 4.0 nicht geliefert)
  - Fix (OpenWeatherOneCall): Antwortdaten im Debug ebenfalls maskiert
  - Fix (OpenWeatherOneCall): Windböe der Tagesvorhersage wurde in m/s statt km/h gespeichert

- 2.19 @ 05.12.2026 08:39
  - Fix: API-Schlüssel (_appid_) wird im Debug maskiert und nicht mehr im Log ausgegeben; Schalter zur unmaskierten Debug-Ausgabe im Panel „Information“
  - Fix (OpenWeatherStation): fehlender API-Schlüssel wurde nicht als Konfigurationsfehler erkannt
  - Fix: Timer wird beim Systemstart nur bei aktiver, gültig konfigurierter Instanz gestartet
  - Fix (OpenWeatherData): HTML-Box der aktuellen Wetterbedingung bzw. Zusammenfassung ohne _with_icons_/_with_cloudiness_ führte zu Fehler; Symbole per https
  - Änderung (OpenWeatherOneCall): neue Instanzen verwenden die One Call API 3.0 (2.5 ist abgeschaltet)
  - Fix (OpenWeatherStation): Fehler bei UpdateStation() und bei nicht aktiver Instanz wurden nicht als Fehler zurückgemeldet; ungültige Rückgabe des Konvertierungs-Scripts wird ignoriert
  - Fix: Standort aus _Location Control_ nur noch, wenn Längen- **und** Breitengrad 0 sind (wie dokumentiert)
  - Änderung: Mindestversion im README an library.json angeglichen (IP-Symcon 6.2)
  - Änderung: Versions-Historie aus dem README nach CHANGELOG.md verschoben
  - interne Änderungen
  - update submodule CommonStubs
    - MaskSecrets() mit optionaler unmaskierter Ausgabe, GetOAuthState()/CheckOAuthState()/ClearOAuthState(), UnregisterOAuth(), Fix GetArrayElem() und UnregisterHook()

- 2.18.1 @ 21.05.2026 17:14
  - Fix: Korrektur zu 2.18 (fehlerhafter Type-Cast)

- 2.18 @ 11.05.2026 15:02
  - Fix: Änderung von deprecated php code
  - update submodule CommonStubs

- 2.17 @ 28.03.2026 10:09
  - Fix: Anpassung für IPS 9
  - Fix: interne Änderung
  - update submodule CommonStubs

- 2.16 @ 28.08.2025 18:57
  - Fix: in OpenWeatherOneCall wurden Windböen nicht vom m/s in km/h umgerechnet
  - Fix: "vendor" des Moduls nun auf "Openweather" gesetzt

- 2.15.2 @ 05.01.2025 17:16
  - Verbesserung: Beispiel-Scripte (im Verzeichnis *docs*) überarbeitet

- 2.15.1 @ 04.01.2025 15:28
  - Fix: Übernahme der atuellen Werte von Regen und Schneefall korrigiert

- 2.15 @ 03.01.2025 17:47
  - Fix: Tägliche Vorhersage des Schneefalls nachgeführt
  - update submodule CommonStubs

- 2.14 @ 30.09.2024 18:52
  - Fix: Position der Vorhersage-Variablen von OpenWeatherOneCall justiert
  - update submodule CommonStubs

- 2.13 @ 15.04.2024 11:47
  - Änderung: in OpenWeatherStation wird nun ein passenderer Status bei Nicht-Erreichbarkeit des Servers genutzt
  - update submodule CommonStubs

- 2.12 @ 29.01.2024 10:57
  - Änderung: Medien-Objekte haben zur eindeutigen Identifizierung jetzt ebenfalls ein Ident
  - Neu: Schalter, um Daten zu API-Aufrufen zu sammeln
    Die API-Aufruf-Daten stehen nun in einem Medienobjekt zur Verfügung
  - update submodule CommonStubs

- 2.11 @ 03.11.2023 11:06
  - Neu: Ermittlung von Speicherbedarf und Laufzeit (aktuell und für 31 Tage) und Anzeige im Panel "Information"
  - Fix: die Statistik der ApiCalls wird nicht mehr nach uri sondern nur noch host+cmd differenziert
  - update submodule CommonStubs

- 2.10 @ 18.08.2023 10:49
  - Fix: Fehlermeldung bei Verwendung von "GetRawData()" vor dem ersten Datenabruf
  - update submodule CommonStubs
    - die Daten für das Panel "Referenzen" werden erst geladen, wenn das Panel geöffnet wird. Auf langsameren Systemen erzeugte das ein unübersehbares Performanceproblem.

- 2.9 @ 15.08.2023 09:31
  - Fix: Wertebereich diverser Variablenprofile angepasst
	- OpenWeatherMap.Temperatur: -10..30 -> -25..45 °C
	- OpenWeatherMap.Humidity: n/a -> 0..100 %
	- OpenWeatherMap.absHumidity: 10..100 -> 0..80 g/m³
	- OpenWeatherMap.Dewpoint: 0..30 -> -10..40 °C
	- OpenWeatherMap.Heatindex: 0..100 -> 0..60 °C
	- OpenWeatherMap.WindSpeed: 0..100 -> 0..150 km/h
	- OpenWeatherMap.RainProbability: n/a -> 0..100 %

- 2.8 @ 07.08.2023 08:46
  - Fix: minütliche Niederschlagvorhersage wurde fälschlicherweise als Regenwahrscheinlichkeit interpretiert
  - update submodule CommonStubs

- 2.7 @ 04.07.2023 14:44
  - Vorbereitung auf IPS 7 / PHP 8.2
  - update submodule CommonStubs
    - Absicherung bei Zugriff auf Objekte und Inhalte

- 2.6 @ 03.01.2023 09:57
  - Neu: Führen einer Statistik der API-Calls, Anzeige als Popup im Experten-Bereich
  - Neu (OpenWeatherOneCall): Unterstürzung der API-Version 3.0
  - update submodule CommonStubs

- 2.5.1 @ 07.10.2022 13:59
  - update submodule CommonStubs
    Fix: Update-Prüfung wieder funktionsfähig

- 2.5 @ 05.07.2022 16:41
  - update submodule CommonStubs
    Fix: Ausgabe des nächsten Timer-Zeitpunkts
  - einige Funktionen (GetFormElements, GetFormActions) waren fehlerhafterweise "protected" und nicht "private"
  - interne Funktionen sind nun private und ggfs nur noch via IPS_RequestAction() erreichbar
  - Fix: Angabe der Kompatibilität auf 6.2 korrigiert
  - Verbesserung: IPS-Status wird nur noch gesetzt, wenn er sich ändert

- 2.4.6 @ 21.05.2022 07:57
  - Fix in OpenWeatherOneCall_GetRawData()
  - Korrektur von README.md

- 2.4.5 @ 20.05.2022 15:30
  - Fix: OpenWeatherData - Absturz beim Öffnen des Experten-Bereichs

- 2.4.4 @ 17.05.2022 15:38
  - update submodule CommonStubs
    Fix: Absicherung gegen fehlende Objekte

- 2.4.3 @ 10.05.2022 15:06
  - update submodule CommonStubs
  - SetLocation() -> GetConfiguratorLocation()
  - weitere Absicherung ungültiger ID's

- 2.4.2 @ 29.04.2022 12:51
  - Überlagerung von Translate und Aufteilung von locale.json in 3 translation.json (Modul, libs und CommonStubs)

- 2.4.1 @ 26.04.2022 12:10
  - Korrektur: self::$IS_DEACTIVATED wieder IS_INACTIVE
  - IPS-Version ist nun minimal 6.0

- 2.4 @ 25.04.2022 16:17
  - Übersetzung vervollständigt
  - Implememtierung einer Update-Logik
  - diverse interne Änderungen

- 2.3.4 @ 16.04.2022 12:09
  - potentieller Namenskonflikt behoben (trait CommonStubs)
  - Aktualisierung von submodule CommonStubs

- 2.3.3 @ 11.04.2022 12:06
  - Ausgabe der Instanz-Timer unter "Referenzen"

- 2.3.2 @ 09.04.2022 18:22
  - README um Hinweis auf Beispiel-Scripte ergänzt

- 2.3.1 @ 08.04.2022 15:29
  - Abfangen von fehlenden Vorhersage-Daten (daily, hourly, minutely)

- 2.3 @ 08.04.2022 09:54
  - Korrektur in OpenWeatherOneCall: Windgeschwindigkeit wurde nicht von 'm/s' zu 'km/h' umgerechnet
  - automatischer Retry nach HTTP-Server-Error
  - Anpassungen an IPS 6.2 (Prüfung auf ungültige ID's)
  - Möglichkeit der Anzeige der Instanz-Referenzen
  - libs/common.php -> CommonStubs
  - Abfangen von fehlenden Vorhersage-Daten (daily, hourly, minutely)

- 2.2 @ 28.12.2021 13:35
  - Anzeige der Modul/Bibliotheks-Informationen
  - Absicherung von 'Modul deaktivieren'

- 2.1 @ 15.10.2021 12:17
  - OpenWeatherOneCall ergänzt:
    - Korrektur für "letzte Messung"
    - stündliche Vorhersage + Regenmenge / Schneefall
    - tägliche Vorhersage + Regenmenge
    - Muster-Script für die Erstellung einer HTML-Box mit Übersicht und für Wetterbedingung-Icon

- 2.0 @ 11.09.2021 12:16
  - neues Modul OpenWeatherOneCall für die OneCall-API

- 1.25 @ 26.08.2021 18:37
  - Überarbeitung der Darstellung der Wetter-Zusammenfassung
  - HTML-Box mit dem Icon der aktuellen Wetterbedingung

- 1.24 @ 14.07.2021 18:51
  - Schalter "Instanz ist deaktiviert" umbenannt in "Instanz deaktivieren"

- 1.23 @ 20.12.2020 14:35
  - PHP_CS_FIXER_IGNORE_ENV=1 in github/workflows/style.yml eingefügt
  - Regenwahrscheinlichkeit bei der Vorhersage hinzugefügt

- 1.22 @ 30.08.2020 12:25
  - LICENSE.md hinzugefügt
  - define's durch statische Klassen-Variablen ersetzt
  - lokale Funktionen aus common.php in locale.php verlagert
  - Reihenfolge Breiten- und Längengrad geändert

- 1.21 @ 30.12.2019 10:56
  - Anpassungen an IPS 5.3
    - auch in der Dokumentation das 'PHP Long Tag' verwenden

- 1.20 @ 07.01.2020 15:53
  - Nutzung von RegisterReference() für im Modul genutze Objekte (Scripte, Kategorien etc)
  - SetTimerInterval() erst nach KR_READY

- 1.19 @ 30.12.2019 10:56
  - Anpassungen an IPS 5.3
    - Formular-Elemente: 'label' in 'caption' geändert

- 1.18 @ 26.10.2019 17:34
  - Fix wegen strict_types=1

- 1.17 @ 10.10.2019 17:27
  - Anpassungen an IPS 5.2
    - IPS_SetVariableProfileValues(), IPS_SetVariableProfileDigits() nur bei INTEGER, FLOAT
    - Dokumentation-URL in module.json
  - Umstellung auf strict_types=1
  - Umstellung von StyleCI auf php-cs-fixer

- 1.16 @ 09.08.2019 14:32
  - Schreibfehler korrigiert

- 1.15 @ 26.04.2019 16:36
  - Schreibfehler korrigiert

- 1.14 @ 29.03.2019 16:19
  - SetValue() abgesichert

- 1.13 @ 22.03.2019 15:15
  - Anpassungen IPS 5
  - Schalter, um ein Modul (temporär) zu deaktivieren
  - Konfigurations-Element IntervalBox -> NumberSpinner

- 1.12 @ 23.01.2019 18:18
  - curl_errno() abfragen

- 1.11 @ 22.12.2018 12:10
  - Fehler in der http-Kommunikation nun nicht mehr mit _echo_ (also als **ERROR**) sondern mit _LogMessage_ als **NOTIFY**

- 1.10 @ 21.12.2018 13:10
  - Standard-Konstanten verwenden

- 1.9 @ 04.11.2018 17:36
  - offizielle defines der Status-Codes verwendet sowie eigenen Status-Codes relativ zu _IS_EBASE_ angelegt

- 1.8 @ 28.10.2018 09:23
  - _OpenWeatherStation_ dazu

- 1.7 @ 13.10.2018 17:52
  - Umstellung der internen Speicherung zur Vermeidung der Warnung _Puffer > 8kb_.

- 1.6 @ 12.10.2018 19:29
  - Bugfix: z.T. fehlende Suffixe bei Vorhersage-Variablen, falsche Windgeschwindigkeit in der HTML-Darstellung
  - in der HTML-Darstellung wird die WIndgeschwindigkeit ohne Nachkommastellen ausgegeben

- 1.5 @ 11.10.2018 18:08
  - _ConditionIcons_ und _ConditionIds_ (Plural) ersetzt durch _ConditionIcon_ und _ConditionId_ (Singular).
  Es wird nur noch der wichtigste Eintrag gespeichert - laut _OpenWeatherMap_ ist das jeweils der erste Eintrag.
  - zusätzliche temporäre Ablage der Originaldaten in internen Buffern und Funktion zum Abruf der Daten (_OpenWeatherData_GetRawData()_)

- 1.4 @ 10.10.2018 15:27
  - optionale Übernahme der Ids der Wetterbedingungen

- 1.3 @ 09.10.2018 17:38
  - optische Aufbereitung der Wetterinformationen

- 1.2 @ 08.10.2018 22:21
  - Korrektur des Zugriffs auf _Location_

- 1.1 @ 07.10.2018 10:27
  - Sprache der texuellen Informationen per Konfigurationsdialog einstellbar
  - Angabe der Einheiten bestimmer Felder im Konfigurationsdialog

- 1.0 @ 25.09.2018 17:35
  - Initiale Version

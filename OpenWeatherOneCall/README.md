# IPSymconOpenWeatherMap/OpenWeatherOneCall

## Dokumentation

**Inhaltsverzeichnis**

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Installation](#3-installation)
4. [Funktionsreferenz](#4-funktionsreferenz)
5. [Konfiguration](#5-konfiguration)
6. [Anhang](#6-anhang)
7. [Versions-Historie](#7-versions-historie)

## 1. Funktionsumfang

siehe [hier](../README.md#1-funktionsumfang)

## 2. Voraussetzungen

siehe [hier](../README.md#2-voraussetzungen)

## 3. Installation

Allgemeine Einrichtung siehe [hier](../README.md#3-#3-installation)

### Einrichtung in IPS

In IP-Symcon nun _Instanz hinzufügen_ (_CTRL+1_) auswählen unter der Kategorie, unter der man die Instanz hinzufügen will, und Hersteller _(sonstiges)_ und als Gerät _OpenWeatherMap-Datenabruf_ auswählen.

## 4. Funktionsreferenz

`OpenWeatherOneCall_UpdateData(int $InstanzID)`

ruft die Daten von _OpenWeatherMap_ ab. Wird automatisch zyklisch durch die Instanz durchgeführt im Abstand wie in der Konfiguration angegeben. Bei API-Version 4.0 gilt dabei der Mindestabstand der Vorhersagen (anders als bei der Schaltfläche _Aktualisieren_).

### Hilfsfunktionen

`string OpenWeatherOneCall_GetRawData(int $InstanzID)`

liefert die Original-Ergebnisse der HTML-Aufrufe, z.B. zur Darstellung der HTML-Box.


`float OpenWeatherOneCall_CalcAbsoluteHumidity(int $InstanzID, float $Temperatur, float $Humidity)`

berechnet aus der Temperatur (in °C) und der relativen Luftfeuchtigkeit (in %) die absolute Feuchte (in g/m³)


`float OpenWeatherOneCall_CalcAbsolutePressure(int $InstanzID, float $Pressure, $Temperatur, int $Altitude)`

berechnet aus dem relativen Luftdruck (in mbar) und der Temperatur (in °C) und Höhe (in m) den absoluten Luftdruck (in mbar)


`string OpenWeatherOneCall_ConvertWindDirection2Text(int $InstanzID, int $WindDirection)`

ermittelt aus der Windrichtung (in °) die korrespondierende Bezeichnung auf der Windrose


`int OpenWeatherOneCall_ConvertWindSpeed2Strength(int $InstanzID, float $WindSpeed)`

berechnet aus der Windgeschwindigkeit (in km/h) die Windstärke (in bft)


`string OpenWeatherOneCall_ConvertWindStrength2Text(int $InstanzID, int $WindStrength)`

ermittelt aus der Windstärke (in bft) die korrespondierende Bezeichnung gemäß Beaufortskala


### Ausgabe aufbereiten

Für die Anzeige der Vorhersage kann man ein Script benutzen, ein Beispiel siehe [docs/oneCallStatus.php](../docs/oneCallStatus.php);
für die Darstellung eines Wetter-Icon siehe [docs/oneCallConditionIcon.php](../docs/oneCallConditionIcon.php).

## 5. Konfiguration

### Variablen

| Eigenschaft               | Typ     | Standardwert | Beschreibung                               |
| :-----------------------: | :-----: | :----------: | :----------------------------------------: |
| appid                     | string  |              | API-Schlüssel von _OpenWeatherMap_ |
|                           |         |              | |
| location                  | string  | 0, 0         | GPS-Position der Station |
| altitude                  | float   |              | Höhe der Station über dem Meeresspiegel in Metern |
|                           |         |              | |
| lang                      | string  |              | Spracheinstellungen für textuelle Angaben |
| api_version               | integer | 1 (3.0)      | Version der One Call API (0 = 2.5, 1 = 3.0, 2 = 4.0) |
|                           |         |              | |
| with_absolute_humidity    | boolean | false        | absolute Luftfeuchtigkeit |
| with_absolute_pressure    | boolean | false        | absoluter Luftdruck |
| with_dewpoint             | boolean | false        | Taupunkt |
| with_heatindex            | boolean | false        | Hitzeindex |
| with_windchill            | boolean | false        | Windchill (Windkühle) |
| with_uv_indexl            | boolean | false        | UV-Index |
| with_windstrength         | boolean | false        | Windstärke |
| with_windstrength2text    | boolean | false        | Windstärke |
| with_windangle            | boolean | true         | Windrichtung in Grad |
| with_rain_probability     | boolean | false        | Regenwahrscheinlichkeit |
| with_cloudiness           | boolean | false        | Bewölkung |
| with_conditions           | boolean | false        | Wetterbedingungen |
| with_icons                | boolean | false        | Wetterbedingung-Symbole |
| with_condition_id         | boolean | false        | Wetterbedingung-Id |
|                           |         |              | |
| minutely_forecast_count   | integer | 0            | Anzahl der minütlichen Vorhersage |
| hourly_forecast_count     | integer | 0            | Anzahl der stündlichen Vorhersage |
| daily_forecast_count      | integer | 0            | Anzahl der täglichen Vorhersage |
|                           |         |              | |
| update_interval           | integer | 60           | Aktualisierungsintervall in Minuten |
|                           |         |              |                                     |
| minutely_forecast_interval | integer | 0           | nur 4.0: Mindestabstand der Abrufe der minütlichen Vorhersage in Minuten (0 = bei jeder Aktualisierung) |
| hourly_forecast_interval  | integer | 0            | nur 4.0: Mindestabstand der Abrufe der stündlichen Vorhersage in Minuten (0 = bei jeder Aktualisierung) |
| daily_forecast_interval   | integer | 60           | nur 4.0: Mindestabstand der Abrufe der täglichen Vorhersage in Minuten (0 = bei jeder Aktualisierung) |
| forecast_max_age          | integer | 180          | nur 4.0: maximales Alter einer zwischengespeicherten Vorhersage in Minuten, bevor ein gescheiterter Abruf als Fehler gemeldet wird |
|                           |         |              |                                     |
| curl_exec_timeout         | integer | 15           | Timeout eines HTTP-Aufrufs in Sekunden |
| curl_exec_attempts        | integer | 2            | Anzahl der Wiederholungen nach einem Kommunikationsfehler |
| curl_exec_delay           | float   | 1            | Pause zwischen den Versuchen in Sekunden |
|                           |         |              |                                            |
| use_presentation          | boolean | (s. Text)    | Darstellungen statt Variablenprofilen verwenden (ab Symcon 9.0) |

Wenn _longitude_ und _latitude_ auf **0** stehen, werden die Daten aus der ersten gefundenen Instanz des Moduls _Location Control_ verwendet.
Die, Angabe von _altitude_ ist nur erforderlich zur Berechnung des absoluten Luftdrucks.

Die _One Call API 2.5_ wurde von _OpenWeatherMap_ abgeschaltet, neue Instanzen verwenden daher die Version 3.0; bestehende Instanzen mit 2.5 sind in der Konfiguration umzustellen.

Die _One Call API 3.0_ ist von _OpenWeatherMap_ als „deprecated“ markiert (ein Abschalttermin ist nicht genannt), Nachfolger ist die _One Call API 4.0_.
**Die _One Call API 4.0_ ist noch experimentell, insbesondere die tägliche Vorhersage ist derzeit nicht brauchbar** (Abrufe laufen häufig in einen Timeout, Antworten sind leer oder unvollständig). Für den produktiven Einsatz wird daher die Version 3.0 empfohlen. Wird im Konfigurationsformular 4.0 ausgewählt, erscheint ein Hinweis, der bestätigt werden muss (sonst bleibt die bisherige Auswahl); solange 4.0 eingestellt ist, wird der Hinweis zusätzlich unter der API-Version angezeigt.
Bei 4.0 gibt es für aktuelle Daten, minütliche, stündliche und tägliche Vorhersage jeweils einen eigenen Abruf; stündlich werden je Abruf höchstens 20 Einträge geliefert, täglich 10 – für mehr Einträge sind weitere Abrufe nötig. Jeder Abruf zählt gegen die 1000 freien Aufrufe pro Tag (3.0 und 4.0 zusammen), darüber hinaus fallen Kosten an. Die geschätzte Anzahl der Aufrufe pro Tag wird im Konfigurationsformular unter dem Aktualisierungsintervall angezeigt.
Das Modul setzt die Daten von 4.0 intern wieder zur Struktur von 3.0 zusammen, Variablen und _GetRawData()_ bleiben gleich. Unterschiede bei der täglichen Vorhersage:
- 4.0 liefert als Zeitpunkt eines Tages 00:00 UTC; das Modul rechnet ihn wie bei 3.0 auf 12:00 Ortszeit des jeweiligen Tages um (Variable _Beginn_ und _GetRawData()_).
- 4.0 teilt die Tage nach UTC ein, kurz nach Mitternacht (Ortszeit) ist der erste Eintrag daher noch der Vortag; das Modul überspringt ihn, die Vorhersage beginnt wie bei 3.0 immer mit dem heutigen Tag (dafür wird ein Tag mehr abgerufen).
- 4.0 liefert keine Windböe; die Variablen _Windböe_ der Tagesvorhersage werden bei 4.0 nicht angelegt bzw. beim Umstellen auf 4.0 gelöscht.

Bei 4.0 werden die Vorhersagen zwischengespeichert (nur im Speicher, nach einem Neustart oder dem Übernehmen der Konfiguration wird neu abgerufen). Eine Vorhersage wird erst wieder abgerufen, wenn seit dem letzten erfolgreichen Abruf der Mindestabstand (_..._forecast_interval_) vergangen ist; dazwischen werden die zwischengespeicherten Daten verwendet. Die Variablen einer Vorhersage werden nur nach einem Abruf geschrieben, bei Daten aus dem Zwischenspeicher behalten sie ihren Wert (und ihren Zeitpunkt der letzten Aktualisierung); _GetRawData()_ enthält auch die zwischengespeicherten Daten. Die tägliche Vorhersage wird nach einem Tageswechsel (Ortszeit) unabhängig vom Mindestabstand neu abgerufen, damit sie mit dem neuen Tag beginnt. Da nur bei einer Aktualisierung abgerufen wird, ergibt sich der tatsächliche Abstand als Vielfaches des Aktualisierungsintervalls (z.B. 60 Minuten bei 15 Minuten Intervall). Die Einstellungen stehen im Konfigurationsformular im Bereich _Abruf der Vorhersagen_, der nur bei API-Version 4.0 angezeigt wird.
Ein längerer Abstand verringert die Anzahl der Aufrufe und auch die Anzahl gescheiterter Abrufe: Die tägliche Vorhersage ändert sich nur alle paar Stunden; bei der stündlichen Vorhersage ändern sich vor allem die nächsten Stunden laufend, daher wird sie standardmäßig bei jeder Aktualisierung abgerufen.

Scheitert bei 4.0 der Abruf einer Vorhersage (minütlich, stündlich oder täglich), werden die übrigen Daten trotzdem übernommen; die Variablen der Vorhersage behalten ihren Wert, _GetRawData()_ enthält die zwischengespeicherten Daten. Solange diese nicht älter als _forecast_max_age_ sind, wird der Fehler nur im Debug vermerkt, der Abruf höchstens einmal wiederholt und beim nächsten Aktualisieren erneut versucht. Danach geht die Instanz in den Fehlerstatus und es wird einmalig eine Warnung ins Log geschrieben (bis zum nächsten erfolgreichen Abruf, der wiederum im Log vermerkt wird). Eine Antwort ohne Einträge gilt als gescheiterter Abruf, ebenso eine stündliche bzw. tägliche Vorhersage, die nicht mit der aktuellen Stunde bzw. dem aktuellen Tag (oder dem davor) beginnt oder Lücken hat (so etwas liefert die API gelegentlich bei Überlastung). Scheitert der Abruf der aktuellen Daten, wird nichts übernommen.

Die unterstützten Spracheinstellung finden sich in der API-Dokumentatin unter der Überschrift _Multilingual support_ und sind z.B. (_de_, _en_, _fr_ ...).

Hinweis zu _with_icon_ und _with_condition_id_: diese Attribute können in der Nachricht mehrfach vorkommen. Damit man aber damit gut umgehen kann, wird immer nur der wichtigste Eintrag übernommen; laut _OpenWeatherMap_ ist das jeweils der erste Eintrag.

#### Schaltflächen

| Bezeichnung                  | Beschreibung              |
| :--------------------------: | :-----------------------: |
| Aktualiseren                 | Wetterdaten aktualisieren; bei API-Version 4.0 werden dabei alle Vorhersagen abgerufen, auch wenn der Mindestabstand noch nicht erreicht ist |
| Modul-Informationen, Ressourcenverbrauch | Experten-Bereich: Angaben zum Modul bzw. zum Ressourcenverbrauch der Instanz (als Dialog) |

Im Panel _Protokollierung und Debug_ stehen _API-Aufrufe sammeln_ (mit den Schaltflächen zur API-Aufruf-Statistik) sowie das befristete unmaskierte Anzeigen des API-Schlüssels im Debug.

Zu _use_presentation_: ab Symcon 9.0 erhalten die Variablen mit eigenen Variablenprofilen (`OpenWeatherMap.*`) eine Darstellung (_Wertanzeige_ mit Suffix, Nachkommastellen und Symbol; UV-Index mit Intervallen und Farben wie im Profil), ebenso der Zeitpunkt der Messung (`~UnixTimestamp` als _Datum/Uhrzeit_). Bei Darstellungen legt das Modul keine Variablenprofile an; vorhandene bleiben erhalten und lassen sich im Experten-Bereich mit „Nicht mehr benutzte Variablenprofile löschen“ entfernen (nur Profile, die keine Variable mehr verwendet; Verwendung z. B. in Skripten wird nicht geprüft). Voreinstellung: bei einer neu angelegten Instanz Darstellungen, bei bestehenden Instanzen weiterhin Variablenprofile. Unter Symcon < 9.0 ist die Einstellung nicht sichtbar.

### Variablenprofile

Es werden folgende Variablenprofile angelegt:
* Integer<br>
OpenWeatherMap.WindStrength, OpenWeatherMap.WindAngle

* Float<br>
OpenWeatherMap.absHumidity, OpenWeatherMap.Cloudiness, OpenWeatherMap.Dewpoint, OpenWeatherMap.Heatindex, OpenWeatherMap.Humidity, OpenWeatherMap.Pressure, OpenWeatherMap.Rainfall, OpenWeatherMap.RainProbability, OpenWeatherMap.Snowfall, OpenWeatherMap.Temperatur, OpenWeatherMap.UVIndex, OpenWeatherMap.WindSpeed

* String<br>
OpenWeatherMap.WindDirection


## 6. Anhang

siehe [hier](../README.md#6-anhang)

Verweise:
- https://openweathermap.org/api
- [One Call API 2.5](https://openweathermap.org/api/one-call-api) 
- [One Call API 3.0](https://openweathermap.org/api/one-call-3)

## 7. Versions-Historie

siehe [hier](../README.md#7-versions-historie)

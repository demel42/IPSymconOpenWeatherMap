# IPSymconOpenWeatherMap

[![IPS-Version](https://img.shields.io/badge/Symcon_Version-6.2+-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
![Code](https://img.shields.io/badge/Code-PHP-blue.svg)
[![License](https://img.shields.io/badge/License-CC%20BY--NC--SA%204.0-green.svg)](https://creativecommons.org/licenses/by-nc-sa/4.0/)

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

_OpenWeatherMap_ (https://openweathermap.org) ist eine Web-Seite, die Wetterdaten bereit stellt. Es gibt eine API, die sowohl einen kostenlosen Zugriff erlaubt als auch komerzielle Angebote beinhaltet.

Das Modul behandelt nur die kostenlosen Zugriffe bzw. den _"One Call by Call" subscription plan_, der aber ausreichen kostenlose Zugriffe auf die _One Call API 3.0_ ermöglicht.

_OpenWeatherOneCall_:
- Daten aus [One Call API 2.5](https://openweathermap.org/api/one-call-api) bzw. [One Call API 3.0](https://openweathermap.org/api/one-call-3)

_OpenWeatherData_:
- aktuellen Daten [Current weather data](https://openweathermap.org/current)
- Vorhersagen in 3-Stunden-Schritten [5 day weather forecast](https://openweathermap.org/forecast5)

_OpenWeatherStation_:
- Übertragung von Daten einer lokalen Wetterstation an _OpenWeather_ [Weather Stations](https://openweathermap.org/stations)

## 2. Voraussetzungen

 - IP-Symcon ab Version 6.2

## 3. Installation

Die Konsole von IP-Symcon öffnen. Im Objektbaum unter Kerninstanzen die Instanz __*Modules*__ durch einen doppelten Mausklick öffnen.

In der _Modules_ Instanz rechts oben auf den Button __*Hinzufügen*__ drücken.

In dem sich öffnenden Fenster folgende URL hinzufügen:

`https://github.com/demel42/IPSymconOpenWeatherMap.git`

und mit _OK_ bestätigen.

Anschließend erscheint ein Eintrag für das Modul in der Liste der Instanz _Modules_

### Anmeldung bei _OpenWeatherMap_
Man muss hier (_https://home.openweathermap.org/users/sign_up_) einen Account erstellen. Nach erfolgter Anmeldung kann man in dem Punkt _API keys_ einen API-Key erzeugen bzw. diese verwalten.

### Einrichtung in IPS

siehe [OpenWeatherOneCall](OpenWeatherOneCall/README.md#3-installation), [OpenWeatherData](OpenWeatherData/README.md#3-installation) und [OpenWeatherStation](OpenWeatherStation/README.md#3-installation)

## 4. Funktionsreferenz

siehe [OpenWeatherOneCall](OpenWeatherOneCall/README.md#3-funktionsreferenz), [OpenWeatherData](OpenWeatherData/README.md#4-funktionsreferenz) und [OpenWeatherStation](OpenWeatherStation/README.md#4-funktionsreferenz)

## 5. Konfiguration

siehe [OpenWeatherOneCall](OpenWeatherOneCall/README.md#3-konfiguration), [OpenWeatherData](OpenWeatherData/README.md#5-konfiguration) und [OpenWeatherStation](OpenWeatherStation/README.md#5-konfiguration)

## 6. Anhang

GUIDs

- Modul: `{BCAEF996-FC2B-420D-A801-5C0B4A021225}`
- Instanzen:
  - OpenWeatherOneCall: `{99C682F3-C735-9EBD-5F74-B1F19518228B}`
  - OpenWeatherData: `{8072158E-53BF-482A-B925-F4FBE522CEF2}`
  - OpenWeatherStation: `{604AD7FF-7883-47E7-A2A8-0C6D3C343BE9}`

Verweise:
- https://openweathermap.org/api

Beispielscripte:
- Zusammenfassung der Wetter-Bedingungen: [docs/oneCallStatus.php](docs/oneCallStatus.php)
- Setzen einer HTML-Box mit dem 'ConditionIcon': [docs/oneCallConditionIcon.php](docs/oneCallConditionIcon.php)

## 7. Versions-Historie

Siehe [CHANGELOG.md](CHANGELOG.md).

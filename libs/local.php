<?php

declare(strict_types=1);

trait OpenWeatherMapLocalLib
{
    public static $IS_SERVERERROR = IS_EBASE + 10;
    public static $IS_HTTPERROR = IS_EBASE + 11;
    public static $IS_INVALIDDATA = IS_EBASE + 12;

    private function GetFormStatus()
    {
        $formStatus = $this->GetCommonFormStatus();

        $formStatus[] = ['code' => self::$IS_SERVERERROR, 'icon' => 'error', 'caption' => 'Instance is inactive (server error)'];
        $formStatus[] = ['code' => self::$IS_HTTPERROR, 'icon' => 'error', 'caption' => 'Instance is inactive (http error)'];
        $formStatus[] = ['code' => self::$IS_INVALIDDATA, 'icon' => 'error', 'caption' => 'Instance is inactive (invalid data)'];

        return $formStatus;
    }

    public static $STATUS_INVALID = 0;
    public static $STATUS_VALID = 1;
    public static $STATUS_RETRYABLE = 2;

    private function CheckStatus()
    {
        switch ($this->GetStatus()) {
            case IS_ACTIVE:
                $class = self::$STATUS_VALID;
                break;
            case self::$IS_SERVERERROR:
            case self::$IS_HTTPERROR:
            case self::$IS_INVALIDDATA:
                $class = self::$STATUS_RETRYABLE;
                break;
            default:
                $class = self::$STATUS_INVALID;
                break;
        }

        return $class;
    }

    // Definition der eigenen Variablenprofile (für CreateVarProfile() bzw. VarProfile2Presentation())
    private function ModuleVarProfile(string $ident)
    {
        switch ($ident) {
            case 'OpenWeatherMap.Temperatur':
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => ' °C',
                    'min'          => -25,
                    'max'          => 45,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => 'Temperature',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.Humidity':
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => ' %',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => 'Drops',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.absHumidity':
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => ' g/m³',
                    'min'          => 0,
                    'max'          => 80,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => 'Drops',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.Dewpoint':
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => ' °C',
                    'min'          => -10,
                    'max'          => 40,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => 'Drops',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.Heatindex':
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => ' °C',
                    'min'          => 0,
                    'max'          => 60,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => 'Temperature',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.Pressure':
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => ' mbar',
                    'min'          => 500,
                    'max'          => 1200,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => 'Gauge',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.UVIndex':
                $associations = [
                    ['Wert' =>  0, 'Name' => '%.1f', 'Farbe' => 0x80FF00],
                    ['Wert' => 3, 'Name' => '%.1f', 'Farbe' => 0xFFFF00],
                    ['Wert' => 6, 'Name' => '%.1f', 'Farbe' => 0xFF8040],
                    ['Wert' => 8, 'Name' => '%.1f', 'Farbe' => 0xFF0000],
                    ['Wert' => 11, 'Name' => '%.1f', 'Farbe' => 0xFF00FF],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 12,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => 'Sun',
                    'associations' => $associations,
                ];
                break;
            case 'OpenWeatherMap.WindSpeed':
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => ' km/h',
                    'min'          => 0,
                    'max'          => 150,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => 'WindSpeed',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.WindStrength':
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => ' bft',
                    'min'          => 0,
                    'max'          => 13,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => 'WindSpeed',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.WindAngle':
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => ' °',
                    'min'          => 0,
                    'max'          => 360,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => 'WindDirection',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.WindDirection':
                $def = [
                    'varType'      => VARIABLETYPE_STRING,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => 'WindDirection',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.Rainfall':
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => ' mm',
                    'min'          => 0,
                    'max'          => 60,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => 'Rainfall',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.RainProbability':
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => ' %',
                    'min'          => 0,
                    'max'          => 100,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => 'Rainfall',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.Snowfall':
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => ' mm',
                    'min'          => 0,
                    'max'          => 60,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => 'Snow',
                    'associations' => [],
                ];
                break;
            case 'OpenWeatherMap.Cloudiness':
                $def = [
                    'varType'      => VARIABLETYPE_FLOAT,
                    'suffix'       => ' %',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => 'Cloud',
                    'associations' => [],
                ];
                break;
            default:
                $def = false;
                break;
        }
        return $def;
    }

    // Namen der eigenen (statischen) Variablenprofile
    private function ModuleVarProfileNames()
    {
        return [
            'OpenWeatherMap.Temperatur',
            'OpenWeatherMap.Humidity',
            'OpenWeatherMap.absHumidity',
            'OpenWeatherMap.Dewpoint',
            'OpenWeatherMap.Heatindex',
            'OpenWeatherMap.Pressure',
            'OpenWeatherMap.UVIndex',
            'OpenWeatherMap.WindSpeed',
            'OpenWeatherMap.WindStrength',
            'OpenWeatherMap.WindAngle',
            'OpenWeatherMap.WindDirection',
            'OpenWeatherMap.Rainfall',
            'OpenWeatherMap.RainProbability',
            'OpenWeatherMap.Snowfall',
            'OpenWeatherMap.Cloudiness',
        ];
    }

    private function InstallVarProfiles(bool $reInstall = false)
    {
        if ($reInstall) {
            $this->SendDebug(__FUNCTION__, 'reInstall=' . $this->bool2str($reInstall), 0);
        }

        $idents = $this->ModuleVarProfileNames();
        foreach ($idents as $ident) {
            $def = $this->ModuleVarProfile($ident);
            $this->CreateVarProfile($ident, $def['varType'], $def['suffix'], $def['min'], $def['max'], $def['stepSize'], $def['digits'], $def['icon'], $def['associations'], $reInstall);
        }
    }

    // Darstellung statt Variablenprofil (aufgerufen von CommonMaintainVariable(), nur wenn Darstellungen gewählt sind)
    private function ModuleMaintainVariable(string $ident, string $profile, bool $withAction)
    {
        $def = $this->ModuleVarProfile($profile);
        if ($def == false) {
            return null;
        }
        return $this->VarProfile2Presentation($def, $withAction);
    }
}

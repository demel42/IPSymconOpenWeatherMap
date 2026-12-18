<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/common.php';
require_once __DIR__ . '/../libs/local.php';

class OpenWeatherOneCall extends IPSModule
{
    use OpenWeather\StubsCommonLib;
    use OpenWeatherMapLocalLib;

    public static $MAX_MINUTELY_FORECAST = 60;
    public static $MAX_HOURLY_FORECAST = 48;
    public static $MAX_DAILY_FORECAST = 7;

    public static $API_VERSION_2_5 = 0;
    public static $API_VERSION_3_0 = 1;
    public static $API_VERSION_4_0 = 2;

    // One Call API 4.0: maximale Anzahl der Einträge je Abruf (weitere Seiten über 'next')
    public static $API4_PAGE_SIZE = [
        'minutely' => 60,
        'hourly'   => 20,
        'daily'    => 10,
    ];
    public static $API4_MAX_PAGES = 5;

    public function __construct(string $InstanceID)
    {
        parent::__construct($InstanceID);

        $this->CommonConstruct(__DIR__);
    }

    public function __destruct()
    {
        $this->CommonDestruct();
    }

    public function Create()
    {
        parent::Create();

        $this->RegisterPropertyBoolean('module_disable', false);

        $this->RegisterPropertyString('appid', '');
        $this->RegisterPropertyString('location', json_encode(['latitude' => 0, 'longitude' => 0]));
        $this->RegisterPropertyFloat('altitude', 0);

        $lang = '';
        if (isset($_ENV['LANG']) && preg_match('/([a-z]*)_.*/', $_ENV['LANG'], $r)) {
            $lang = $r[1];
        }
        $this->RegisterPropertyString('lang', $lang);

        $this->RegisterPropertyInteger('api_version', self::$API_VERSION_3_0);

        $this->RegisterPropertyBoolean('with_absolute_pressure', false);
        $this->RegisterPropertyBoolean('with_absolute_humidity', false);
        $this->RegisterPropertyBoolean('with_dewpoint', false);
        $this->RegisterPropertyBoolean('with_windchill', false);
        $this->RegisterPropertyBoolean('with_heatindex', false);
        $this->RegisterPropertyBoolean('with_uv_index', false);
        $this->RegisterPropertyBoolean('with_windstrength', false);
        $this->RegisterPropertyBoolean('with_windstrength2text', false);
        $this->RegisterPropertyBoolean('with_windangle', true);
        $this->RegisterPropertyBoolean('with_winddirection', false);
        $this->RegisterPropertyBoolean('with_rain_probability', false);
        $this->RegisterPropertyBoolean('with_cloudiness', false);
        $this->RegisterPropertyBoolean('with_conditions', false);
        $this->RegisterPropertyBoolean('with_icon', false);
        $this->RegisterPropertyBoolean('with_condition_id', false);

        $this->RegisterPropertyInteger('minutely_forecast_count', 0);
        $this->RegisterPropertyInteger('hourly_forecast_count', 0);
        $this->RegisterPropertyInteger('daily_forecast_count', 0);

        $this->RegisterPropertyInteger('update_interval', 15);

        // nur API 4.0: Mindestabstand der Abrufe je Vorhersage (0 = bei jeder Aktualisierung) und maximales Alter der zwischengespeicherten Vorhersage
        $this->RegisterPropertyInteger('minutely_forecast_interval', 0);
        $this->RegisterPropertyInteger('hourly_forecast_interval', 0);
        $this->RegisterPropertyInteger('daily_forecast_interval', 60);
        $this->RegisterPropertyInteger('forecast_max_age', 180);

        $this->RegisterPropertyInteger('curl_exec_timeout', 15);
        $this->RegisterPropertyInteger('curl_exec_attempts', 2);
        $this->RegisterPropertyFloat('curl_exec_delay', 1);

        $this->RegisterPropertyBoolean('collectApiCallStats', true);

        $this->RegisterPresentationProperty();

        $this->RegisterAttributeString('UpdateInfo', json_encode([]));
        $this->RegisterAttributeString('ModuleStats', json_encode([]));

        $this->SetMultiBuffer('Data', '');
        $this->SetMultiBuffer('ForecastCache', '');

        $this->RegisterTimer('UpdateData', 0, $this->GetModulePrefix() . '_UpdateData(' . $this->InstanceID . ');');

        $this->RegisterMessage(0, IPS_KERNELMESSAGE);
    }

    public function Migrate($JSONData)
    {
        parent::Migrate($JSONData);

        $data = $this->MigrateDecode($JSONData);
        if ($data == false) {
            return '';
        }
        $changed = $this->MigratePresentationProperty($data);
        return $changed ? $this->MigrateEncode($data) : '';
    }

    public function MessageSink($tstamp, $senderID, $message, $data)
    {
        parent::MessageSink($tstamp, $senderID, $message, $data);

        if ($message == IPS_KERNELMESSAGE && $data[0] == KR_READY) {
            if ($this->CheckStatus() != self::$STATUS_INVALID) {
                $this->SetUpdateInterval();
            }
        }
    }

    private function CheckModuleConfiguration()
    {
        $r = [];

        $appid = $this->ReadPropertyString('appid');
        if ($appid == '') {
            $this->SendDebug(__FUNCTION__, '"appid" is needed', 0);
            $r[] = $this->Translate('API key must be specified');
        }

        return $r;
    }

    private function CheckModuleUpdate(array $oldInfo, array $newInfo)
    {
        $r = [];

        if ($this->version2num($oldInfo) < $this->version2num('2.8')) {
            $old_minutely = false;
            $minutely_forecast_count = $this->ReadPropertyInteger('minutely_forecast_count');
            for ($i = 0; $i < $minutely_forecast_count; $i++) {
                $pre = 'MinutelyForecast';
                $post = '_' . sprintf('%02d', $i);
                @$varID = $this->GetIDForIdent($pre . 'RainProbability' . $post);
                if (@$varID != false) {
                    $old_minutely = true;
                    break;
                }
            }
            if ($old_minutely) {
                $r[] = $this->Translate('Rename variables beginning with \'MinutelyForecastRainProbability_\'');
            }
        }

        if ($this->version2num($oldInfo) < $this->version2num('2.9')) {
            $r[] = $this->Translate('Adjusting the value range of various variable profiles');
        }

        if ($this->version2num($oldInfo) < $this->version2num('2.14')) {
            $r[] = $this->Translate('Adjusting position of forecast variables');
        }

        return $r;
    }

    private function CompleteModuleUpdate(array $oldInfo, array $newInfo)
    {
        if ($this->version2num($oldInfo) < $this->version2num('2.8')) {
            $minutely_forecast_count = $this->ReadPropertyInteger('minutely_forecast_count');
            $with_rain_probability = $this->ReadPropertyBoolean('with_rain_probability');
            for ($i = 0; $i < $minutely_forecast_count; $i++) {
                $vpos = 1000 + (100 * $i);
                $s = ' #M' . ($i + 1);
                $pre = 'MinutelyForecast';
                $post = '_' . sprintf('%02d', $i);
                @$varID = $this->GetIDForIdent($pre . 'RainProbability' . $post);
                if (@$varID != false) {
                    IPS_SetIdent($varID, $pre . 'Precipitation' . $post);
                    IPS_SetName($varID, $this->Translate('Precipitation') . $s);
                    $this->CommonMaintainVariable($pre . 'Precipitation' . $post, $this->Translate('Precipitation') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Rainfall', $vpos++, $with_rain_probability);
                }
            }
        }

        if ($this->version2num($oldInfo) < $this->version2num('2.9')) {
            $vps = [
                'OpenWeatherMap.Temperatur',
                'OpenWeatherMap.Humidity',
                'OpenWeatherMap.absHumidity',
                'OpenWeatherMap.Dewpoint',
                'OpenWeatherMap.Heatindex',
                'OpenWeatherMap.WindSpeed',
                'OpenWeatherMap.RainProbability',
            ];
            foreach ($vps as $vp) {
                if (IPS_VariableProfileExists($vp)) {
                    IPS_DeleteVariableProfile($vp);
                }
            }
            if ($this->UsePresentation() == false) {
                $this->InstallVarProfiles(false);
            }
        }

        if ($this->version2num($oldInfo) < $this->version2num('2.14')) {
            for ($i = 0; $i < self::$MAX_MINUTELY_FORECAST; $i++) {
                $vpos = 1000 + (10 * $i);
                $pre = 'MinutelyForecast';
                $post = '_' . sprintf('%02d', $i);

                $idents = [
                    'Begin',
                    'Precipitation',
                ];
                foreach ($idents as $ident) {
                    @$varID = $this->GetIDForIdent($pre . $ident . $post);
                    if ($varID != false) {
                        IPS_SetPosition($varID, $vpos);
                    }
                    $vpos++;
                }
            }

            for ($i = 0; $i < self::$MAX_HOURLY_FORECAST; $i++) {
                $vpos = 2000 + (25 * $i);
                $pre = 'HourlyForecast';
                $post = '_' . sprintf('%02d', $i);

                $idents = [
                    'Begin',
                    'Temperature',
                    'UVIndex',
                    'Humidity',
                    'Pressure',
                    'AbsolutePressure',
                    'WindSpeed',
                    'WindStrength',
                    'WindStrengthText',
                    'WindAngle',
                    'WindDirection',
                    'WindGust',
                    'Rain_1h',
                    'Snow_1h',
                    'RainProbability',
                    'Cloudiness',
                    'Conditions',
                    'ConditionIcon',
                    'ConditionId',
                ];
                foreach ($idents as $ident) {
                    @$varID = $this->GetIDForIdent($pre . $ident . $post);
                    if ($varID != false) {
                        IPS_SetPosition($varID, $vpos);
                    }
                    $vpos++;
                }
            }

            for ($i = 0; $i < self::$MAX_DAILY_FORECAST; $i++) {
                $vpos = 4000 + (30 * $i);
                $pre = 'DailyForecast';
                $post = '_' . sprintf('%02d', $i);

                $idents = [
                    'Begin',
                    'TemperatureMorning',
                    'TemperatureDay',
                    'TemperatureEvening',
                    'TemperatureNight',
                    'TemperatureMin',
                    'TemperatureMax',
                    'UVIndex',
                    'Humidity',
                    'Pressure',
                    'AbsolutePressure',
                    'WindSpeed',
                    'WindStrength',
                    'WindStrengthText',
                    'WindAngle',
                    'WindDirection',
                    'WindGust',
                    'RainProbability',
                    'Rain',
                    'Cloudiness',
                    'Conditions',
                    'ConditionIcon',
                    'ConditionId',
                ];
                foreach ($idents as $ident) {
                    @$varID = $this->GetIDForIdent($pre . $ident . $post);
                    if ($varID != false) {
                        IPS_SetPosition($varID, $vpos);
                    }
                    $vpos++;
                }
            }

            return '';
        }

        return '';
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        // Variablenprofile nur ohne Darstellungen anlegen; vorhandene bleiben erhalten
        if ($this->UsePresentation() == false) {
            $this->InstallVarProfiles(false);
        }

        $this->MaintainReferences();

        // Einstellungen (Ort, Sprache, Anzahl ...) können sich geändert haben
        $this->SetMultiBuffer('ForecastCache', '');

        if ($this->CheckPrerequisites() != false) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(self::$IS_INVALIDPREREQUISITES);
            return;
        }

        if ($this->CheckUpdate() != false) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(self::$IS_UPDATEUNCOMPLETED);
            return;
        }

        if ($this->CheckConfiguration() != false) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(self::$IS_INVALIDCONFIG);
            return;
        }

        $with_absolute_pressure = $this->ReadPropertyBoolean('with_absolute_pressure');
        $with_absolute_humidity = $this->ReadPropertyBoolean('with_absolute_humidity');
        $with_dewpoint = $this->ReadPropertyBoolean('with_dewpoint');
        $with_windchill = $this->ReadPropertyBoolean('with_windchill');
        $with_heatindex = $this->ReadPropertyBoolean('with_heatindex');
        $with_uv_index = $this->ReadPropertyBoolean('with_uv_index');
        $with_windstrength = $this->ReadPropertyBoolean('with_windstrength');
        $with_windstrength2text = $this->ReadPropertyBoolean('with_windstrength2text');
        $with_windangle = $this->ReadPropertyBoolean('with_windangle');
        $with_winddirection = $this->ReadPropertyBoolean('with_winddirection');
        $with_rain_probability = $this->ReadPropertyBoolean('with_rain_probability');
        $with_cloudiness = $this->ReadPropertyBoolean('with_cloudiness');
        $with_conditions = $this->ReadPropertyBoolean('with_conditions');
        $with_icon = $this->ReadPropertyBoolean('with_icon');
        $with_condition_id = $this->ReadPropertyBoolean('with_condition_id');
        $minutely_forecast_count = $this->ReadPropertyInteger('minutely_forecast_count');
        $hourly_forecast_count = $this->ReadPropertyInteger('hourly_forecast_count');
        $daily_forecast_count = $this->ReadPropertyInteger('daily_forecast_count');

        // One Call API 4.0 liefert in der Tagesvorhersage keine Windböe
        $api_version = $this->ReadPropertyInteger('api_version');
        $with_daily_wind_gust = $api_version != self::$API_VERSION_4_0;

        $vpos = 1;
        $this->CommonMaintainVariable('Temperature', $this->Translate('Temperature'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.Temperatur', $vpos++, true);
        $this->CommonMaintainVariable('Humidity', $this->Translate('Humidity'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.Humidity', $vpos++, true);
        $this->CommonMaintainVariable('AbsoluteHumidity', $this->Translate('absolute humidity'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.absHumidity', $vpos++, $with_absolute_humidity);
        $this->CommonMaintainVariable('Dewpoint', $this->Translate('Dewpoint'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.Dewpoint', $vpos++, $with_dewpoint);
        $this->CommonMaintainVariable('Heatindex', $this->Translate('Heatindex'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.Heatindex', $vpos++, $with_heatindex);
        $this->CommonMaintainVariable('Windchill', $this->Translate('Windchill'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.Temperatur', $vpos++, $with_windchill);
        $this->CommonMaintainVariable('UVIndex', $this->Translate('UV-Index'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.UVIndex', $vpos++, $with_uv_index);
        $this->CommonMaintainVariable('Pressure', $this->Translate('Air pressure'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.Pressure', $vpos++, true);
        $this->CommonMaintainVariable('AbsolutePressure', $this->Translate('absolute pressure'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.Pressure', $vpos++, $with_absolute_pressure);
        $this->CommonMaintainVariable('WindSpeed', $this->Translate('Windspeed'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.WindSpeed', $vpos++, true);
        $this->CommonMaintainVariable('WindStrength', $this->Translate('Windstrength'), VARIABLETYPE_INTEGER, 'OpenWeatherMap.WindStrength', $vpos++, $with_windstrength);
        $this->MaintainVariable('WindStrengthText', $this->Translate('Windstrength'), VARIABLETYPE_STRING, '', $vpos++, $with_windstrength2text);
        $this->CommonMaintainVariable('WindAngle', $this->Translate('Winddirection'), VARIABLETYPE_INTEGER, 'OpenWeatherMap.WindAngle', $vpos++, $with_windangle);
        $this->CommonMaintainVariable('WindDirection', $this->Translate('Winddirection'), VARIABLETYPE_STRING, 'OpenWeatherMap.WindDirection', $vpos++, $with_winddirection);
        $this->CommonMaintainVariable('WindGust', $this->Translate('Windgust'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.WindSpeed', $vpos++, true);
        $this->CommonMaintainVariable('Rain_1h', $this->Translate('Rainfall of last hour'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.Rainfall', $vpos++, true);
        $this->CommonMaintainVariable('Snow_1h', $this->Translate('Snowfall of last hour'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.Snowfall', $vpos++, true);
        $this->CommonMaintainVariable('Cloudiness', $this->Translate('Cloudiness'), VARIABLETYPE_FLOAT, 'OpenWeatherMap.Cloudiness', $vpos++, $with_cloudiness);
        $this->MaintainVariable('Conditions', $this->Translate('Conditions'), VARIABLETYPE_STRING, '', $vpos++, $with_conditions);
        $this->MaintainVariable('ConditionIcon', $this->Translate('Condition-icon'), VARIABLETYPE_STRING, '', $vpos++, $with_icon);
        $this->MaintainVariable('ConditionId', $this->Translate('Condition-id'), VARIABLETYPE_STRING, '', $vpos++, $with_condition_id);

        for ($i = 0; $i < self::$MAX_MINUTELY_FORECAST; $i++) {
            $vpos = 1000 + (10 * $i);
            $use = $i < $minutely_forecast_count;
            $s = ' #M' . ($i + 1);
            $pre = 'MinutelyForecast';
            $post = '_' . sprintf('%02d', $i);

            $this->CommonMaintainVariable($pre . 'Begin' . $post, $this->Translate('Begin of minutely forecast-period') . $s, VARIABLETYPE_INTEGER, '~UnixTimestamp', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'Precipitation' . $post, $this->Translate('Precipitation') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Rainfall', $vpos++, $use && $with_rain_probability);
        }

        for ($i = 0; $i < self::$MAX_HOURLY_FORECAST; $i++) {
            $vpos = 2000 + (25 * $i);
            $use = $i < $hourly_forecast_count;
            $s = ' #H' . ($i + 1);
            $pre = 'HourlyForecast';
            $post = '_' . sprintf('%02d', $i);

            $this->CommonMaintainVariable($pre . 'Begin' . $post, $this->Translate('Begin of hourly forecast-period') . $s, VARIABLETYPE_INTEGER, '~UnixTimestamp', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'Temperature' . $post, $this->Translate('Temperature') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Temperatur', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'UVIndex' . $post, $this->Translate('UV-Index') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.UVIndex', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'Humidity' . $post, $this->Translate('Humidity') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Humidity', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'Pressure' . $post, $this->Translate('Air pressure') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Pressure', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'AbsolutePressure' . $post, $this->Translate('absolute pressure') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Pressure', $vpos++, $use && $with_absolute_pressure);
            $this->CommonMaintainVariable($pre . 'WindSpeed' . $post, $this->Translate('Windspeed') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.WindSpeed', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'WindStrength' . $post, $this->Translate('Windstrength') . $s, VARIABLETYPE_INTEGER, 'OpenWeatherMap.WindStrength', $vpos++, $use && $with_windstrength);
            $this->MaintainVariable($pre . 'WindStrengthText' . $post, $this->Translate('Windstrength') . $s, VARIABLETYPE_STRING, '', $vpos++, $use && $with_windstrength2text);
            $this->CommonMaintainVariable($pre . 'WindAngle' . $post, $this->Translate('Winddirection') . $s, VARIABLETYPE_INTEGER, 'OpenWeatherMap.WindAngle', $vpos++, $use && $with_windangle);
            $this->CommonMaintainVariable($pre . 'WindDirection' . $post, $this->Translate('Winddirection') . $s, VARIABLETYPE_STRING, 'OpenWeatherMap.WindDirection', $vpos++, $use && $with_winddirection);
            $this->CommonMaintainVariable($pre . 'WindGust' . $post, $this->Translate('Windgust') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.WindSpeed', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'Rain_1h' . $post, $this->Translate('Rainfall per hour') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Rainfall', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'Snow_1h' . $post, $this->Translate('Snowfall per hour') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Snowfall', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'RainProbability' . $post, $this->Translate('Rain propability') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.RainProbability', $vpos++, $use && $with_rain_probability);
            $this->CommonMaintainVariable($pre . 'Cloudiness' . $post, $this->Translate('Cloudiness') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Cloudiness', $vpos++, $use && $with_cloudiness);
            $this->MaintainVariable($pre . 'Conditions' . $post, $this->Translate('Conditions') . $s, VARIABLETYPE_STRING, '', $vpos++, $use && $with_conditions);
            $this->MaintainVariable($pre . 'ConditionIcon' . $post, $this->Translate('Condition-icon') . $s, VARIABLETYPE_STRING, '', $vpos++, $use && $with_icon);
            $this->MaintainVariable($pre . 'ConditionId' . $post, $this->Translate('Condition-id') . $s, VARIABLETYPE_STRING, '', $vpos++, $use && $with_condition_id);
        }

        for ($i = 0; $i < self::$MAX_DAILY_FORECAST; $i++) {
            $vpos = 4000 + (30 * $i);
            $use = $i < $daily_forecast_count;
            $s = ' #D' . ($i + 1);
            $pre = 'DailyForecast';
            $post = '_' . sprintf('%02d', $i);

            $this->CommonMaintainVariable($pre . 'Begin' . $post, $this->Translate('Begin of daily forecast-period') . $s, VARIABLETYPE_INTEGER, '~UnixTimestamp', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'TemperatureMorning' . $post, $this->Translate('Morning temperature') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Temperatur', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'TemperatureDay' . $post, $this->Translate('Day temperature') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Temperatur', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'TemperatureEvening' . $post, $this->Translate('Evening temperature') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Temperatur', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'TemperatureNight' . $post, $this->Translate('Night temperature') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Temperatur', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'TemperatureMin' . $post, $this->Translate('minimum temperature') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Temperatur', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'TemperatureMax' . $post, $this->Translate('maximum temperature') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Temperatur', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'UVIndex' . $post, $this->Translate('UV-Index') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.UVIndex', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'Humidity' . $post, $this->Translate('Humidity') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Humidity', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'Pressure' . $post, $this->Translate('Air pressure') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Pressure', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'AbsolutePressure' . $post, $this->Translate('absolute pressure') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Pressure', $vpos++, $use && $with_absolute_pressure);
            $this->CommonMaintainVariable($pre . 'WindSpeed' . $post, $this->Translate('Windspeed') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.WindSpeed', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'WindStrength' . $post, $this->Translate('Windstrength') . $s, VARIABLETYPE_INTEGER, 'OpenWeatherMap.WindStrength', $vpos++, $use && $with_windstrength);
            $this->MaintainVariable($pre . 'WindStrengthText' . $post, $this->Translate('Windstrength') . $s, VARIABLETYPE_STRING, '', $vpos++, $use && $with_windstrength2text);
            $this->CommonMaintainVariable($pre . 'WindAngle' . $post, $this->Translate('Winddirection') . $s, VARIABLETYPE_INTEGER, 'OpenWeatherMap.WindAngle', $vpos++, $use && $with_windangle);
            $this->CommonMaintainVariable($pre . 'WindDirection' . $post, $this->Translate('Winddirection') . $s, VARIABLETYPE_STRING, 'OpenWeatherMap.WindDirection', $vpos++, $use && $with_winddirection);
            $this->CommonMaintainVariable($pre . 'WindGust' . $post, $this->Translate('Windgust') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.WindSpeed', $vpos++, $use && $with_daily_wind_gust);
            $this->CommonMaintainVariable($pre . 'RainProbability' . $post, $this->Translate('Rain propability') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.RainProbability', $vpos++, $use && $with_rain_probability);
            $this->CommonMaintainVariable($pre . 'Rain' . $post, $this->Translate('Rainfall') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Rainfall', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'Snow' . $post, $this->Translate('Snowfall') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Snowfall', $vpos++, $use);
            $this->CommonMaintainVariable($pre . 'Cloudiness' . $post, $this->Translate('Cloudiness') . $s, VARIABLETYPE_FLOAT, 'OpenWeatherMap.Cloudiness', $vpos++, $use && $with_cloudiness);
            $this->MaintainVariable($pre . 'Conditions' . $post, $this->Translate('Conditions') . $s, VARIABLETYPE_STRING, '', $vpos++, $use && $with_conditions);
            $this->MaintainVariable($pre . 'ConditionIcon' . $post, $this->Translate('Condition-icon') . $s, VARIABLETYPE_STRING, '', $vpos++, $use && $with_icon);
            $this->MaintainVariable($pre . 'ConditionId' . $post, $this->Translate('Condition-id') . $s, VARIABLETYPE_STRING, '', $vpos++, $use && $with_condition_id);
        }

        $vpos = 9000;
        $this->CommonMaintainVariable('LastMeasurement', $this->Translate('last measurement'), VARIABLETYPE_INTEGER, '~UnixTimestamp', $vpos++, true);

        $vpos = 10000;
        $collectApiCallStats = $this->ReadPropertyBoolean('collectApiCallStats');
        $this->MaintainMedia('ApiCallStats', $this->Translate('API call statistics'), MEDIATYPE_DOCUMENT, '.txt', false, $vpos++, $collectApiCallStats);

        if ($collectApiCallStats) {
            $apiLimits = [
                [
                    'value' => 1000,
                    'unit'  => 'day',
                ],
            ];
            $apiNotes = '';
            $s = $this->Translate('After the free number has been used, there will be a cost, see here for details');
            $apiNotes .= $s . ': ' . 'https://home.openweathermap.org/subscriptions' . PHP_EOL;
            $this->ApiCallSetInfo($apiLimits, $apiNotes);
        }

        $module_disable = $this->ReadPropertyBoolean('module_disable');
        if ($module_disable) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(IS_INACTIVE);
            return;
        }

        $this->MaintainStatus(IS_ACTIVE);

        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->SetUpdateInterval();
        }
    }

    private function GetFormElements()
    {
        $formElements = $this->GetCommonFormElements('OpenWeatherMap - fetch current observations and forecast');

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            return $formElements;
        }

        $formElements[] = [
            'type'    => 'CheckBox',
            'name'    => 'module_disable',
            'caption' => 'Disable instance'
        ];

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'appid',
                    'caption' => 'API key'
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'station data - if position is not set, Modue \'Location\' is used'
                ],
                [
                    'type'    => 'SelectLocation',
                    'name'    => 'location',
                    'caption' => 'Location',
                ],
                [
                    'type'    => 'NumberSpinner',
                    'name'    => 'altitude',
                    'caption' => 'Altitude',
                    'suffix'  => 'm'
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'Language setting for textual weather-information (de, en, ...)'
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'lang',
                    'caption' => 'Language code'
                ],
                [
                    'type'  => 'RowLayout',
                    'items' => [
                        [
                            'type'    => 'Select',
                            'name'    => 'api_version',
                            'options' => [
                                [
                                    'caption' => '2.5',
                                    'value'   => self::$API_VERSION_2_5,
                                ],
                                [
                                    'caption' => '3.0',
                                    'value'   => self::$API_VERSION_3_0,
                                ],
                                [
                                    'caption' => '4.0 (experimental)',
                                    'value'   => self::$API_VERSION_4_0,
                                ],
                            ],
                            'onChange' => 'IPS_RequestAction($id, "UpdateFormField4ApiVersion", $api_version);',
                            'caption'  => 'API version',
                        ],
                        [
                            'type'    => 'Label',
                            'caption' => ' ... attention: the available variables depend on the API version, variables no longer provided are deleted!'
                        ],
                    ],
                ],
                [
                    'type'    => 'Label',
                    'name'    => 'api_version_4_hint',
                    'visible' => $this->ReadPropertyInteger('api_version') == self::$API_VERSION_4_0,
                    'caption' => 'Attention: API version 4.0 is still experimental; especially the daily forecast is currently not usable (frequent timeouts, empty or incomplete responses)',
                ],
                [
                    'type'    => 'PopupAlert',
                    'name'    => 'api_version_4_popup',
                    'visible' => false,
                    'popup'   => [
                        'caption'      => 'API version 4.0',
                        'closeCaption' => 'Cancel',
                        'items'        => [
                            [
                                'type'    => 'Label',
                                'caption' => 'The One Call API 4.0 of OpenWeatherMap is still in an experimental stage.',
                            ],
                            [
                                'type'    => 'Label',
                                'caption' => 'Especially the daily forecast is currently not usable: retrievals frequently run into timeouts, responses are empty or incomplete.',
                            ],
                            [
                                'type'    => 'Label',
                                'caption' => 'For productive use, API version 3.0 is recommended.',
                            ],
                        ],
                        'buttons' => [
                            [
                                'caption' => 'Use 4.0 anyway',
                                'onClick' => 'IPS_RequestAction($id, "ConfirmApiVersion4", true);',
                            ],
                        ],
                    ],
                ],
            ],
            'caption' => 'Basic settings',
        ];

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_absolute_pressure',
                    'caption' => ' ... absolute Pressure'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_absolute_humidity',
                    'caption' => ' ... absolute Humidity'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_dewpoint',
                    'caption' => ' ... Dewpoint'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_heatindex',
                    'caption' => ' ... Heatindex'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_uv_index',
                    'caption' => ' ... UV-Index'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_windchill',
                    'caption' => ' ... Windchill'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_windstrength',
                    'caption' => ' ... Windstrength'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_windstrength2text',
                    'caption' => ' ... Windstrength as text'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_windangle',
                    'caption' => ' ... Winddirection in degrees'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_winddirection',
                    'caption' => ' ... Winddirection with label'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_rain_probability',
                    'caption' => ' ... Rain propability'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_cloudiness',
                    'caption' => ' ... Cloudiness'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_conditions',
                    'caption' => ' ... Conditions'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_icon',
                    'caption' => ' ... Condition-icon'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'with_condition_id',
                    'caption' => ' ... Condition-id'
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'precipitation forecast by the minute (max 60 minutes)'
                ],
                [
                    'type'  => 'RowLayout',
                    'items' => [
                        [
                            'type'    => 'NumberSpinner',
                            'name'    => 'minutely_forecast_count',
                            'caption' => 'Count',
                            'maximum' => self::$MAX_MINUTELY_FORECAST
                        ],
                        [
                            'type'    => 'Label',
                            'caption' => ' ... attention: decreasing the number deletes the unused variables!'
                        ]
                    ]
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'hourly forecast (max 48 hour)'
                ],
                [
                    'type'  => 'RowLayout',
                    'items' => [
                        [
                            'type'    => 'NumberSpinner',
                            'name'    => 'hourly_forecast_count',
                            'caption' => 'Count',
                            'maximum' => self::$MAX_HOURLY_FORECAST
                        ],
                        [
                            'type'    => 'Label',
                            'caption' => ' ... attention: decreasing the number deletes the unused variables!'
                        ]
                    ]
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'daily forecast (max 7 days)'
                ],
                [
                    'type'  => 'RowLayout',
                    'items' => [
                        [
                            'type'    => 'NumberSpinner',
                            'name'    => 'daily_forecast_count',
                            'caption' => 'Count',
                            'maximum' => self::$MAX_DAILY_FORECAST
                        ],
                        [
                            'type'    => 'Label',
                            'caption' => ' ... attention: decreasing the number deletes the unused variables!'
                        ]
                    ]
                ],
            ],
            'caption' => 'optional weather data',
        ];

        $formElements[] = [
            'type'    => 'RowLayout',
            'items'   => [
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 0,
                    'suffix'  => 'Minutes',
                    'width'   => '200px',
                    'name'    => 'update_interval',
                    'caption' => 'Update interval'
                ],
                [
                    'type'    => 'Label',
                    'caption' => '   ',
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'Hint: the update frequency of the OpenWeather model is not higher than once in 10 minutes (https://openweathermap.org/appid)',
                ],
            ],
        ];

        $api_version = $this->ReadPropertyInteger('api_version');
        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'name'    => 'forecast_retrieval',
            'visible' => $api_version == self::$API_VERSION_4_0,
            'items'   => [
                [
                    'type'    => 'Label',
                    'caption' => 'With API version 4.0, each forecast is a separate API call; a forecast is only retrieved again after the minimum interval, in between the last retrieved data is used (0 = with every update)'
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'A longer interval reduces the number of API calls and also the number of failed retrievals (the daily forecast changes only every few hours, the hourly forecast mainly in the next hours)'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 0,
                    'suffix'  => 'Minutes',
                    'name'    => 'minutely_forecast_interval',
                    'caption' => 'Minimum interval of minutely forecast'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 0,
                    'suffix'  => 'Minutes',
                    'name'    => 'hourly_forecast_interval',
                    'caption' => 'Minimum interval of hourly forecast'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 0,
                    'suffix'  => 'Minutes',
                    'name'    => 'daily_forecast_interval',
                    'caption' => 'Minimum interval of daily forecast'
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'If retrieving a forecast fails, the last retrieved data is kept; an error is only reported if this data is older than'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 0,
                    'suffix'  => 'Minutes',
                    'name'    => 'forecast_max_age',
                    'caption' => 'Maximum age of a forecast'
                ],
            ],
            'caption' => 'Retrieval of forecasts',
        ];

        $calls = $this->EstimateApiCallsPerDay();
        $caption = $this->Translate('Estimated API calls per day') . ': ' . $calls;
        if ($calls > 1000) {
            $caption .= ' - ' . $this->Translate('more than the 1000 free calls per day, additional calls are charged!');
        }
        $formElements[] = [
            'type'    => 'Label',
            'bold'    => $calls > 1000,
            'caption' => $caption,
        ];

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'Label',
                    'caption' => 'Behavior of HTTP requests at the technical level'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 1,
                    'suffix'  => 'Seconds',
                    'name'    => 'curl_exec_timeout',
                    'caption' => 'Timeout of an HTTP call'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 0,
                    'name'    => 'curl_exec_attempts',
                    'caption' => 'Number of attempts after communication failure'
                ],
                [
                    'type'     => 'NumberSpinner',
                    'minimum'  => 0.1,
                    'maximum'  => 60,
                    'digits'   => 1,
                    'suffix'   => 'Seconds',
                    'name'     => 'curl_exec_delay',
                    'caption'  => 'Delay between attempts'
                ],
            ],
            'caption' => 'Communication'
        ];

        $formElements[] = $this->GetPresentationFormItem();

        $formElements = array_merge($formElements, $this->GetLoggingDebugFormElements(true));

        return $formElements;
    }

    private function GetFormActions()
    {
        $formActions = [];

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            $formActions[] = $this->GetCompleteUpdateFormAction();

            $formActions[] = $this->GetInformationFormItem();
            $formActions[] = $this->GetReferencesFormAction();

            return $formActions;
        }

        $formActions[] = [
            'type'    => 'Button',
            'caption' => 'Update weatherdata',
            'onClick' => 'IPS_RequestAction($id, "UpdateDataForced", true);'
        ];

        $items = [
            $this->GetInstallVarProfilesFormItem(),
        ];

        $items[] = $this->GetInformationFormItem();

        $formActions[] = [
            'type'      => 'ExpansionPanel',
            'caption'   => 'Expert area',
            'expanded'  => false,
            'items'     => $items,
        ];

        $formActions[] = $this->GetReferencesFormAction();

        return $formActions;
    }

    public function RequestAction($Ident, $Value)
    {
        if ($this->CommonRequestAction($Ident, $Value)) {
            return;
        }

        // Formular: auch bei inaktiver Instanz
        if ($Ident == 'UpdateFormField4ApiVersion') {
            $Value = (int) $Value;
            if ($Value == self::$API_VERSION_4_0) {
                // 4.0 nur nach Bestätigung im Popup; bis dahin bleibt die vorige Auswahl
                $api_version = $this->ReadPropertyInteger('api_version');
                if ($api_version == self::$API_VERSION_4_0) {
                    $api_version = self::$API_VERSION_3_0;
                }
                $this->UpdateFormField('api_version', 'value', $api_version);
                $this->UpdateFormField('api_version_4_popup', 'visible', true);
                $Value = $api_version;
            }
            $this->UpdateFormField('forecast_retrieval', 'visible', $Value == self::$API_VERSION_4_0);
            $this->UpdateFormField('api_version_4_hint', 'visible', $Value == self::$API_VERSION_4_0);
            return;
        }
        if ($Ident == 'ConfirmApiVersion4') {
            $this->UpdateFormField('api_version', 'value', self::$API_VERSION_4_0);
            $this->UpdateFormField('forecast_retrieval', 'visible', true);
            $this->UpdateFormField('api_version_4_hint', 'visible', true);
            return;
        }

        if ($this->GetStatus() == IS_INACTIVE) {
            $this->SendDebug(__FUNCTION__, 'instance is inactive, skip', 0);
            return;
        }

        switch ($Ident) {
            case 'UpdateDataForced':
                // Schaltfläche: alles abrufen, ohne Rücksicht auf den Mindestabstand der Vorhersagen
                $this->DoUpdateData(true);
                break;
            default:
                $this->SendDebug(__FUNCTION__, 'invalid ident ' . $Ident, 0);
                break;
        }
    }

    protected function SetUpdateInterval()
    {
        $min = $this->ReadPropertyInteger('update_interval');
        $msec = $min > 0 ? $min * 1000 * 60 : 0;
        $this->MaintainTimer('UpdateData', $msec);
    }

    public function UpdateData()
    {
        $this->DoUpdateData(false);
    }

    // $force: bei API 4.0 alle Vorhersagen abrufen, auch wenn der Mindestabstand noch nicht erreicht ist
    private function DoUpdateData(bool $force)
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        $lat = 0;
        $lng = 0;
        $loc = @json_decode($this->ReadPropertyString('location'), true);
        if ($loc != false) {
            $lat = $loc['latitude'];
            $lng = $loc['longitude'];
        }
        if ($lat == 0 && $lng == 0) {
            $loc = $this->GetSystemLocation();
            $lat = $loc['latitude'];
            $lng = $loc['longitude'];
        }

        $args = [
            'lat'   => number_format($lat, 6, '.', ''),
            'lon'   => number_format($lng, 6, '.', ''),
            'units' => 'metric'
        ];

        $lang = $this->ReadPropertyString('lang');
        if ($lang != '') {
            $args['lang'] = $lang;
        }
        $args['units'] = 'metric';

        $excludeS = [];
        $minutely_forecast_count = $this->ReadPropertyInteger('minutely_forecast_count');
        if ($minutely_forecast_count == 0) {
            $excludeS[] = 'minutely';
        }
        $hourly_forecast_count = $this->ReadPropertyInteger('hourly_forecast_count');
        if ($hourly_forecast_count == 0) {
            $excludeS[] = 'hourly';
        }
        $daily_forecast_count = $this->ReadPropertyInteger('daily_forecast_count');
        if ($daily_forecast_count == 0) {
            $excludeS[] = 'daily';
        }
        if ($excludeS != []) {
            $args['exclude'] = implode(',', $excludeS);
        }

        // bei API 4.0: Teile (minutely, hourly, daily), deren Abruf gescheitert ist
        $failed = [];
        // bei API 4.0: Teile, die nicht abgerufen wurden, sondern aus dem Zwischenspeicher stammen (Variablen werden nicht geschrieben)
        $cachedS = [];

        $api_version = $this->ReadPropertyInteger('api_version');
        if ($api_version == self::$API_VERSION_4_0) {
            unset($args['exclude']);
            $counts = [
                'minutely' => $minutely_forecast_count,
                'hourly'   => $hourly_forecast_count,
                'daily'    => $daily_forecast_count,
            ];
            $jdata = $this->GetOneCall4Data($args, $counts, $force, $failed, $cachedS);
        } else {
            if ($api_version == self::$API_VERSION_3_0) {
                $endpoint = 'data/3.0/onecall';
            } else {
                $endpoint = 'data/2.5/onecall';
            }
            $jdata = $this->do_HttpRequest($endpoint, $args);
        }
        $this->SendDebug(__FUNCTION__, 'jdata=' . print_r($jdata, true), 0);
        if ($jdata == '') {
            $this->SetMultiBuffer('Data', '');
            return;
        }

        $with_absolute_pressure = $this->ReadPropertyBoolean('with_absolute_pressure');
        $with_absolute_humidity = $this->ReadPropertyBoolean('with_absolute_humidity');
        $with_dewpoint = $this->ReadPropertyBoolean('with_dewpoint');
        $with_windchill = $this->ReadPropertyBoolean('with_windchill');
        $with_heatindex = $this->ReadPropertyBoolean('with_heatindex');
        $with_uv_index = $this->ReadPropertyBoolean('with_uv_index');
        $with_windstrength = $this->ReadPropertyBoolean('with_windstrength');
        $with_windstrength2text = $this->ReadPropertyBoolean('with_windstrength2text');
        $with_windangle = $this->ReadPropertyBoolean('with_windangle');
        $with_winddirection = $this->ReadPropertyBoolean('with_winddirection');
        $with_rain_probability = $this->ReadPropertyBoolean('with_rain_probability');
        $with_cloudiness = $this->ReadPropertyBoolean('with_cloudiness');
        $with_conditions = $this->ReadPropertyBoolean('with_conditions');
        $with_icon = $this->ReadPropertyBoolean('with_icon');
        $with_condition_id = $this->ReadPropertyBoolean('with_condition_id');

        $timestamp = $this->GetArrayElem($jdata, 'current.dt', 0);
        $temperature = $this->GetArrayElem($jdata, 'current.temp', 0);
        $pressure = $this->GetArrayElem($jdata, 'current.pressure', 0);
        $humidity = $this->GetArrayElem($jdata, 'current.humidity', 0);

        $visibility = $this->GetArrayElem($jdata, 'current.visibility', 0);

        $wind_speed = (float) $this->GetArrayElem($jdata, 'current.wind_speed', 0);
        $wind_speed = (float) $this->ms2kmh($wind_speed);
        $wind_deg = $this->GetArrayElem($jdata, 'current.wind_deg', 0);
        $wind_gust = (float) $this->GetArrayElem($jdata, 'current.wind_gust', 0);
        $wind_gust = (float) $this->ms2kmh($wind_gust);

        $clouds = $this->GetArrayElem($jdata, 'current.clouds', 0);

        $conditions = '';
        $icon = '';
        $id = '';
        $weather = $this->GetArrayElem($jdata, 'current.weather', '');
        if ($weather != '') {
            foreach ($weather as $w) {
                $description = $this->GetArrayElem($w, 'description', '');
                if ($description != '') {
                    $conditions .= ($conditions != '' ? ', ' : '') . $description;
                }
            }
            $icon = $this->GetArrayElem($weather, '0.icon', '');
            $id = $this->GetArrayElem($weather, '0.id', '');
        }

        $this->SetValue('Temperature', $temperature);

        if ($with_dewpoint) {
            $dewpoint = $this->GetArrayElem($jdata, 'current.dew_point', 0);
            $this->SetValue('Dewpoint', $dewpoint);
        }

        if ($with_windchill) {
            $windchill = $this->GetArrayElem($jdata, 'current.feels_like', 0);
            $this->SetValue('Windchill', $windchill);
        }

        if ($with_heatindex) {
            $heatindex = $this->CalcHeatindex($temperature, $humidity);
            $this->SetValue('Heatindex', $heatindex);
        }

        $this->SetValue('Pressure', $pressure);
        if ($with_absolute_pressure) {
            $altitude = $this->ReadPropertyFloat('altitude');
            $abs_pressure = $this->CalcAbsolutePressure($pressure, $temperature, $altitude);
            $this->SetValue('AbsolutePressure', $abs_pressure);
        }

        $this->SetValue('Humidity', $humidity);
        if ($with_absolute_humidity) {
            $abs_humidity = $this->CalcAbsoluteHumidity($temperature, $humidity);
            $this->SetValue('AbsoluteHumidity', $abs_humidity);
        }

        if ($with_uv_index) {
            $uvi = $this->GetArrayElem($jdata, 'current.uvi', 0);
            $this->SetValue('UVIndex', (float) $uvi);
        }

        $this->SetValue('WindSpeed', $wind_speed);
        if ($with_windangle) {
            $this->SetValue('WindAngle', $wind_deg);
        }
        if ($with_windstrength) {
            $windstrength = $this->ConvertWindSpeed2Strength((int) $wind_speed);
            $this->SetValue('WindStrength', $windstrength);
        }
        if ($with_windstrength2text) {
            $bft = $this->ConvertWindSpeed2Strength((int) $wind_speed);
            $windstrength = $this->ConvertWindStrength2Text($bft);
            $this->SetValue('WindStrengthText', $windstrength);
        }
        if ($with_winddirection) {
            $dir = $this->ConvertWindDirection2Text((int) $wind_deg) . ' (' . $wind_deg . '°)';
            $this->SetValue('WindDirection', $dir);
        }
        $this->SetValue('WindGust', $wind_gust);

        $rain_1h = $this->GetArrayElem($jdata, 'current.rain.1h', 0);
        $this->SetValue('Rain_1h', $rain_1h);

        $snow_1h = $this->GetArrayElem($jdata, 'current.snow.1h', 0);
        $this->SetValue('Snow_1h', $snow_1h);

        if ($with_cloudiness) {
            $this->SetValue('Cloudiness', $clouds);
        }

        if ($with_conditions) {
            $this->SetValue('Conditions', $conditions);
        }

        if ($with_icon) {
            $this->SetValue('ConditionIcon', $icon);
        }

        if ($with_condition_id) {
            $this->SetValue('ConditionId', $id);
        }

        $minutely_forecast_count = $this->ReadPropertyInteger('minutely_forecast_count');
        if (in_array('minutely', $cachedS)) {
            $this->SendDebug(__FUNCTION__, 'minutely: from cache, variables unchanged', 0);
            $minutely_forecast_count = 0;
        }
        for ($i = 0; $i < $minutely_forecast_count; $i++) {
            $pre = 'MinutelyForecast';
            $post = '_' . sprintf('%02d', $i);

            $ent = $this->GetArrayElem($jdata, 'minutely.' . $i, '');
            if ($ent == false) {
                $this->SendDebug(__FUNCTION__, 'minutely[' . $i . '] not in data', 0);
                break;
            }
            $this->SendDebug(__FUNCTION__, 'minutely[' . $i . ']=' . print_r($ent, true), 0);

            $begin_ts = $this->GetArrayElem($ent, 'dt', 0);
            $precipitation = $this->GetArrayElem($ent, 'precipitation', 0);

            $this->SetValue($pre . 'Begin' . $post, $begin_ts);
            $this->SetValue($pre . 'Precipitation' . $post, $precipitation);
        }

        $hourly_forecast_count = $this->ReadPropertyInteger('hourly_forecast_count');
        if (in_array('hourly', $cachedS)) {
            $this->SendDebug(__FUNCTION__, 'hourly: from cache, variables unchanged', 0);
            $hourly_forecast_count = 0;
        }
        for ($i = 0; $i < $hourly_forecast_count; $i++) {
            $pre = 'HourlyForecast';
            $post = '_' . sprintf('%02d', $i);

            $ent = $this->GetArrayElem($jdata, 'hourly.' . $i, '');
            if ($ent == false) {
                $this->SendDebug(__FUNCTION__, 'hourly[' . $i . '] not in data', 0);
                break;
            }
            $this->SendDebug(__FUNCTION__, 'hourly[' . $i . ']=' . print_r($ent, true), 0);

            $begin_ts = $this->GetArrayElem($ent, 'dt', 0);
            $temperature = $this->GetArrayElem($ent, 'temp', 0);
            $uvi = $this->GetArrayElem($ent, 'uvi', 0);
            $pressure = $this->GetArrayElem($ent, 'pressure', 0);
            $humidity = $this->GetArrayElem($ent, 'humidity', 0);

            $visibility = $this->GetArrayElem($ent, 'visibility', 0);

            $wind_speed = (float) $this->GetArrayElem($ent, 'wind_speed', 0);
            $wind_speed = (float) $this->ms2kmh($wind_speed);
            $wind_deg = $this->GetArrayElem($ent, 'wind_deg', 0);
            $wind_gust = (float) $this->GetArrayElem($ent, 'wind_gust', 0);
            $wind_gust = (float) $this->ms2kmh($wind_gust);

            $rain_1h = $this->GetArrayElem($ent, 'rain.1h', 0);
            $snow_1h = $this->GetArrayElem($ent, 'snow.1h', 0);

            $pop = $this->GetArrayElem($ent, 'pop', 0);

            $clouds = $this->GetArrayElem($ent, 'clouds', 0);

            $conditions = '';
            $weather = $this->GetArrayElem($ent, 'weather', '');
            if ($weather != '') {
                foreach ($weather as $w) {
                    $description = $this->GetArrayElem($w, 'description', '');
                    if ($description != '') {
                        $conditions .= ($conditions != '' ? ', ' : '') . $description;
                    }
                }
                $icon = $this->GetArrayElem($weather, '0.icon', '');
                $id = $this->GetArrayElem($weather, '0.id', '');
            }

            $this->SetValue($pre . 'Begin' . $post, $begin_ts);

            $this->SetValue($pre . 'Temperature' . $post, $temperature);

            $this->SetValue($pre . 'Pressure' . $post, $pressure);
            if ($with_absolute_pressure) {
                $abs_humidity = $this->CalcAbsoluteHumidity($temperature, $humidity);
                $this->SetValue($pre . 'AbsolutePressure' . $post, $abs_pressure);
            }

            $this->SetValue($pre . 'UVIndex' . $post, (float) $uvi);

            $this->SetValue($pre . 'Humidity' . $post, $humidity);

            $this->SetValue($pre . 'WindSpeed' . $post, $wind_speed);
            if ($with_windangle) {
                $this->SetValue($pre . 'WindAngle' . $post, $wind_deg);
            }
            if ($with_windstrength) {
                $windstrength = $this->ConvertWindSpeed2Strength((int) $wind_speed);
                $this->SetValue($pre . 'WindStrength' . $post, $windstrength);
            }
            if ($with_windstrength2text) {
                $bft = $this->ConvertWindSpeed2Strength((int) $wind_speed);
                $windstrength = $this->ConvertWindStrength2Text($bft);
                $this->SetValue($pre . 'WindStrengthText' . $post, $windstrength);
            }
            if ($with_winddirection) {
                $dir = $this->ConvertWindDirection2Text((int) $wind_deg) . ' (' . $wind_deg . '°)';
                $this->SetValue($pre . 'WindDirection' . $post, $dir);
            }
            $this->SetValue($pre . 'WindGust' . $post, $wind_gust);

            $this->SetValue($pre . 'Rain_1h' . $post, $rain_1h);
            $this->SetValue($pre . 'Snow_1h' . $post, $snow_1h);

            if ($with_rain_probability) {
                $this->SetValue($pre . 'RainProbability' . $post, (float) $pop * 100);
            }

            if ($with_cloudiness) {
                $this->SetValue($pre . 'Cloudiness' . $post, $clouds);
            }

            if ($with_conditions) {
                $this->SetValue($pre . 'Conditions' . $post, $conditions);
            }

            if ($with_icon) {
                $this->SetValue($pre . 'ConditionIcon' . $post, $icon);
            }

            if ($with_condition_id) {
                $this->SetValue($pre . 'ConditionId' . $post, $id);
            }
        }

        $daily_forecast_count = $this->ReadPropertyInteger('daily_forecast_count');
        if (in_array('daily', $cachedS)) {
            $this->SendDebug(__FUNCTION__, 'daily: from cache, variables unchanged', 0);
            $daily_forecast_count = 0;
        }
        for ($i = 0; $i < $daily_forecast_count; $i++) {
            $pre = 'DailyForecast';
            $post = '_' . sprintf('%02d', $i);

            $ent = $this->GetArrayElem($jdata, 'daily.' . $i, '');
            if ($ent == false) {
                $this->SendDebug(__FUNCTION__, 'daily[' . $i . '] not in data', 0);
                break;
            }
            $this->SendDebug(__FUNCTION__, 'daily[' . $i . ']=' . print_r($ent, true), 0);

            $begin_ts = $this->GetArrayElem($ent, 'dt', 0);
            $temperature_morning = $this->GetArrayElem($ent, 'temp.morn', 0);
            $temperature_day = $this->GetArrayElem($ent, 'temp.day', 0);
            $temperature_evening = $this->GetArrayElem($ent, 'temp.eve', 0);
            $temperature_night = $this->GetArrayElem($ent, 'temp.night', 0);
            $temperature_min = $this->GetArrayElem($ent, 'temp.min', 0);
            $temperature_max = $this->GetArrayElem($ent, 'temp.max', 0);

            $uvi = $this->GetArrayElem($ent, 'uvi', 0);
            $pressure = $this->GetArrayElem($ent, 'pressure', 0);
            $humidity = $this->GetArrayElem($ent, 'humidity', 0);

            $visibility = $this->GetArrayElem($ent, 'visibility', 0);

            $wind_speed = $this->GetArrayElem($ent, 'wind_speed', 0);
            $wind_speed = (int) $this->ms2kmh($wind_speed);
            $wind_deg = $this->GetArrayElem($ent, 'wind_deg', 0);
            $has_wind_gust = isset($ent['wind_gust']);
            $wind_gust = (float) $this->GetArrayElem($ent, 'wind_gust', 0);
            $wind_gust = (float) $this->ms2kmh($wind_gust);

            $pop = $this->GetArrayElem($ent, 'pop', 0);
            $rain = $this->GetArrayElem($ent, 'rain', 0);
            $snow = $this->GetArrayElem($ent, 'snow', 0);

            $clouds = $this->GetArrayElem($ent, 'clouds', 0);

            $conditions = '';
            $weather = $this->GetArrayElem($ent, 'weather', '');
            if ($weather != '') {
                foreach ($weather as $w) {
                    $description = $this->GetArrayElem($w, 'description', '');
                    if ($description != '') {
                        $conditions .= ($conditions != '' ? ', ' : '') . $description;
                    }
                }
                $icon = $this->GetArrayElem($weather, '0.icon', '');
                $id = $this->GetArrayElem($weather, '0.id', '');
            }

            $this->SetValue($pre . 'Begin' . $post, $begin_ts);

            $this->SetValue($pre . 'TemperatureMorning' . $post, $temperature_morning);
            $this->SetValue($pre . 'TemperatureDay' . $post, $temperature_day);
            $this->SetValue($pre . 'TemperatureEvening' . $post, $temperature_evening);
            $this->SetValue($pre . 'TemperatureNight' . $post, $temperature_night);
            $this->SetValue($pre . 'TemperatureMin' . $post, $temperature_min);
            $this->SetValue($pre . 'TemperatureMax' . $post, $temperature_max);

            $this->SetValue($pre . 'Pressure' . $post, $pressure);
            if ($with_absolute_pressure) {
                $abs_humidity = $this->CalcAbsoluteHumidity($temperature, $humidity);
                $this->SetValue($pre . 'AbsolutePressure' . $post, $abs_pressure);
            }

            $this->SetValue($pre . 'UVIndex' . $post, (float) $uvi);

            $this->SetValue($pre . 'Humidity' . $post, $humidity);

            $this->SetValue($pre . 'WindSpeed' . $post, $wind_speed);
            if ($with_windangle) {
                $this->SetValue($pre . 'WindAngle' . $post, $wind_deg);
            }
            if ($with_windstrength) {
                $windstrength = $this->ConvertWindSpeed2Strength((int) $wind_speed);
                $this->SetValue($pre . 'WindStrength' . $post, $windstrength);
            }
            if ($with_windstrength2text) {
                $bft = $this->ConvertWindSpeed2Strength((int) $wind_speed);
                $windstrength = $this->ConvertWindStrength2Text($bft);
                $this->SetValue($pre . 'WindStrengthText' . $post, $windstrength);
            }
            if ($with_winddirection) {
                $dir = $this->ConvertWindDirection2Text((int) $wind_deg) . ' (' . $wind_deg . '°)';
                $this->SetValue($pre . 'WindDirection' . $post, $dir);
            }
            if ($has_wind_gust && $api_version != self::$API_VERSION_4_0) {
                $this->SetValue($pre . 'WindGust' . $post, $wind_gust);
            }

            if ($with_rain_probability) {
                $this->SetValue($pre . 'RainProbability' . $post, (float) $pop * 100);
            }
            $this->SetValue($pre . 'Rain' . $post, (float) $rain);
            $this->SetValue($pre . 'Snow' . $post, (float) $snow);

            if ($with_cloudiness) {
                $this->SetValue($pre . 'Cloudiness' . $post, $clouds);
            }

            if ($with_conditions) {
                $this->SetValue($pre . 'Conditions' . $post, $conditions);
            }

            if ($with_icon) {
                $this->SetValue($pre . 'ConditionIcon' . $post, $icon);
            }

            if ($with_condition_id) {
                $this->SetValue($pre . 'ConditionId' . $post, $id);
            }
        }

        $this->SetValue('LastMeasurement', $timestamp);

        if ($failed != []) {
            // fehlende Teile aus dem letzten Abruf übernehmen (wie die Variablen, die ihren Wert behalten), falls nicht schon aus dem Zwischenspeicher
            $old = @json_decode($this->GetMultiBuffer('Data'), true);
            foreach ($failed as $key) {
                if (isset($jdata[$key]) == false && is_array($old) && isset($old[$key])) {
                    $jdata[$key] = $old[$key];
                }
            }
        }
        $this->SetMultiBuffer('Data', json_encode($jdata));

        if ($failed != []) {
            // Status (Fehler) wurde von GetOneCall4Data() gesetzt und bleibt erhalten
            $this->SendDebug(__FUNCTION__, 'incomplete data, failed=' . implode(',', $failed) . ', status=' . $this->GetStatusText(), 0);
        } else {
            $this->MaintainStatus(IS_ACTIVE);
        }

        $this->SendDebug(__FUNCTION__, $this->PrintTimer('UpdateData'), 0);
    }

    // One Call API 4.0: Daten aus den einzelnen Endpunkten holen und in die Struktur von 3.0 überführen
    // (current, minutely, hourly, daily), damit Auswertung und GetRawData() unverändert bleiben
    // Vorhersagen werden zwischengespeichert (Buffer 'ForecastCache'): erneuter Abruf erst nach dem Mindestabstand;
    // scheitert ein Abruf, werden die zwischengespeicherten Daten verwendet, solange sie nicht älter als 'forecast_max_age' sind,
    // danach steht die Vorhersage in $failed (Status und Log); ohne 'current' gibt es kein Ergebnis
    // Teile aus dem Zwischenspeicher stehen in $cachedS (die Variablen werden nur nach einem Abruf geschrieben);
    // die Tagesvorhersage wird nach einem Tageswechsel (Ortszeit) unabhängig vom Mindestabstand neu abgerufen, mit $force alle Vorhersagen
    private function GetOneCall4Data(array $args, array $counts, bool $force, &$failed, &$cachedS)
    {
        $failed = [];
        $cachedS = [];

        $now = time();

        $base = 'data/4.0/onecall/';

        $jdata = $this->do_HttpRequest($base . 'current', $args);
        if ($jdata == '') {
            return '';
        }
        $current = $this->GetArrayElem($jdata, 'data.0', '');
        if (is_array($current) == false) {
            $this->SendDebug(__FUNCTION__, 'current: missing "data"', 0);
            $this->MaintainStatus(self::$IS_INVALIDDATA);
            return '';
        }

        $result = [
            'lat'             => $this->GetArrayElem($jdata, 'lat', 0),
            'lon'             => $this->GetArrayElem($jdata, 'lon', 0),
            'timezone'        => $this->GetArrayElem($jdata, 'timezone', ''),
            'timezone_offset' => $this->GetArrayElem($jdata, 'timezone_offset', 0),
            'current'         => $current,
        ];

        $cache = @json_decode($this->GetMultiBuffer('ForecastCache'), true);
        if (is_array($cache) == false) {
            $cache = [];
        }

        $forecast_max_age = $this->ReadPropertyInteger('forecast_max_age');
        $curl_exec_attempts = $this->ReadPropertyInteger('curl_exec_attempts');

        try {
            $dtz = new DateTimeZone($result['timezone'] != '' ? $result['timezone'] : date_default_timezone_get());
        } catch (\Exception $e) {
            $dtz = new DateTimeZone(date_default_timezone_get());
        }

        $timelines = [
            'minutely' => 'timeline/1min',
            'hourly'   => 'timeline/1h',
            'daily'    => 'timeline/1day',
        ];
        // Abstand der Einträge in Sekunden ('dt' wie geliefert, d.h. volle Stunde bzw. 00:00 UTC) zur Prüfung auf Lücken
        $steps = [
            'hourly' => 3600,
            'daily'  => 86400,
        ];
        foreach ($timelines as $key => $endpoint) {
            $count = $counts[$key] ?? 0;
            if ($count == 0) {
                unset($cache[$key]);
                continue;
            }
            // täglich: einen Tag mehr holen, da der erste Eintrag kurz nach Mitternacht noch der Vortag sein kann (s. SelectDailyForecast())
            $need = $key == 'daily' ? $count + 1 : $count;

            $interval = $this->ReadPropertyInteger($key . '_forecast_interval');

            $tstamp = (int) $this->GetArrayElem($cache, $key . '.tstamp', 0);
            $cached = (array) $this->GetArrayElem($cache, $key . '.data', []);
            $warned = (bool) $this->GetArrayElem($cache, $key . '.warned', false);
            $age = $now - $tstamp;
            $usable = $tstamp > 0 && count($cached) >= $need;

            // täglich: nach einem Tageswechsel neu abrufen, damit der erste Eintrag wieder der heutige Tag ist
            $day_changed = false;
            if ($key == 'daily' && $tstamp > 0) {
                $last = new DateTime('@' . $tstamp);
                $last->setTimezone($dtz);
                $today = new DateTime('now', $dtz);
                $day_changed = $last->format('Y-m-d') != $today->format('Y-m-d');
            }

            // Mindestabstand noch nicht erreicht (1 Minute Spielraum, da sich der Timer verschiebt)
            if ($usable && $force == false && $day_changed == false && $interval > 0 && $age < ($interval * 60 - 60)) {
                $this->SendDebug(__FUNCTION__, $key . ': use cached data (age=' . $this->seconds2duration($age) . ', interval=' . $interval . 'm)', 0);
                $result[$key] = $key == 'daily' ? $this->SelectDailyForecast($cached, $count, $dtz) : $cached;
                $cachedS[] = $key;
                continue;
            }
            if ($force) {
                $this->SendDebug(__FUNCTION__, $key . ': forced retrieval', 0);
            } elseif ($day_changed) {
                $this->SendDebug(__FUNCTION__, $key . ': day changed since last retrieval, retrieve again', 0);
            }

            // gibt es noch ausreichend aktuelle Daten, wird ein Fehler nur im Debug vermerkt und höchstens einmal wiederholt
            $tolerate = $usable && $age < ($forecast_max_age * 60);
            $max_attempts = $tolerate ? min($curl_exec_attempts, 1) : $curl_exec_attempts;

            $error = [];
            $data = $this->GetOneCall4Timeline($base . $endpoint, $args, $need, $steps[$key] ?? 0, $max_attempts, $error);
            if ($data === false) {
                if ($usable) {
                    $result[$key] = $key == 'daily' ? $this->SelectDailyForecast($cached, $count, $dtz) : $cached;
                    $cachedS[] = $key;
                }
                if ($tolerate) {
                    $this->SendDebug(__FUNCTION__, $key . ': retrieval failed, use cached data (age=' . $this->seconds2duration($age) . ')', 0);
                    continue;
                }
                $failed[] = $key;
                $statuscode = (int) ($error['statuscode'] ?? self::$IS_SERVERERROR);
                $err = (string) ($error['err'] ?? '');
                $s = 'url=https://api.openweathermap.org/' . $base . $endpoint . ' => statuscode=' . $statuscode . ', err=' . $err;
                if ($tstamp > 0) {
                    $s .= ', last valid data from ' . date('d.m.Y H:i:s', $tstamp);
                }
                $this->SendDebug(__FUNCTION__, $key . ': ' . $s, 0);
                // nur einmal ins Log, solange der Fehler besteht
                if ($warned == false) {
                    $this->LogMessage($s, KL_WARNING);
                }
                $this->MaintainStatus($statuscode);
                $cache[$key] = [
                    'tstamp' => $tstamp,
                    'data'   => $cached,
                    'warned' => true,
                ];
                continue;
            }

            if ($key == 'daily') {
                foreach ($data as $i => $ent) {
                    // in 3.0 waren 'rain'/'snow' beim Tag eine Zahl (Tagessumme in mm), in 4.0 ggfs. ein Objekt mit '1h'
                    foreach (['rain', 'snow'] as $fld) {
                        if (isset($ent[$fld]) && is_array($ent[$fld])) {
                            $data[$i][$fld] = $ent[$fld]['1h'] ?? 0;
                        }
                    }
                    // 3.0 lieferte als Zeitpunkt des Tages 12:00 Ortszeit, 4.0 liefert 00:00 UTC => wie bisher 12:00 Ortszeit
                    if (isset($ent['dt'])) {
                        $d = new DateTime(gmdate('Y-m-d', (int) $ent['dt']) . ' 12:00:00', $dtz);
                        $data[$i]['dt'] = $d->getTimestamp();
                    }
                }
            }

            if ($warned) {
                $this->LogMessage('url=https://api.openweathermap.org/' . $base . $endpoint . ' => retrieval successful again', KL_MESSAGE);
            }

            $cache[$key] = [
                'tstamp' => $now,
                'data'   => $data,
                'warned' => false,
            ];
            $result[$key] = $key == 'daily' ? $this->SelectDailyForecast($data, $count, $dtz) : $data;
        }

        $this->SetMultiBuffer('ForecastCache', json_encode($cache));

        return $result;
    }

    // 4.0 liefert die Tage nach UTC, kurz nach Mitternacht (Ortszeit) ist der erste Eintrag daher noch der Vortag;
    // Einträge vor dem heutigen Tag überspringen ('dt' ist bereits auf 12:00 Ortszeit umgerechnet)
    private function SelectDailyForecast(array $data, int $count, DateTimeZone $dtz)
    {
        $today = new DateTime('today', $dtz);
        $midnight = $today->getTimestamp();
        $sel = [];
        foreach ($data as $ent) {
            if (isset($ent['dt']) && (int) $ent['dt'] < $midnight) {
                $this->SendDebug(__FUNCTION__, 'skip entry of ' . date('d.m.Y', (int) $ent['dt']) . ' (before today)', 0);
                continue;
            }
            $sel[] = $ent;
        }
        return array_slice($sel, 0, $count);
    }

    // liefert false bei einem Fehler (Details in $error) oder wenn keine Daten geliefert wurden
    // $step > 0: die Einträge müssen mit dem aktuellen Zeitraum (bzw. dem davor) beginnen und lückenlos im Abstand $step folgen;
    // bei Überlastung liefert die API gelegentlich HTTP 200 mit lückenhaften Einträgen, das gilt als gescheiterter Abruf
    private function GetOneCall4Timeline(string $endpoint, array $args, int $count, int $step, int $max_attempts, &$error)
    {
        $data = [];
        for ($page = 0; $page < self::$API4_MAX_PAGES; $page++) {
            $jdata = $this->do_HttpRequest($endpoint, $args, true, $max_attempts, $error);
            if ($jdata == '') {
                return false;
            }
            $data = array_merge($data, (array) $this->GetArrayElem($jdata, 'data', []));
            if ($step > 0) {
                $err = $this->CheckOneCall4Timeline($data, $step);
                if ($err != '') {
                    $error = [
                        'statuscode' => self::$IS_INVALIDDATA,
                        'err'        => $err,
                    ];
                    $this->SendDebug(__FUNCTION__, $endpoint . ': ' . $err, 0);
                    return false;
                }
            }
            if (count($data) >= $count) {
                break;
            }
            $next = (string) $this->GetArrayElem($jdata, 'next', '');
            if ($next == '') {
                break;
            }
            // Folgeseite: nur 'start' und 'cnt' übernehmen, URL und appid bilden wir selbst
            parse_str((string) parse_url($next, PHP_URL_QUERY), $query);
            if (isset($query['start']) == false) {
                break;
            }
            $args['start'] = $query['start'];
            if (isset($query['cnt'])) {
                $args['cnt'] = $query['cnt'];
            }
        }
        if ($data == []) {
            // kommt gelegentlich vor: HTTP 200, aber leere Liste (ohne Zeitzone)
            $error = [
                'statuscode' => self::$IS_INVALIDDATA,
                'err'        => 'no data',
            ];
            $this->SendDebug(__FUNCTION__, $endpoint . ': got no entries', 0);
            return false;
        }
        if (count($data) < $count) {
            $this->SendDebug(__FUNCTION__, $endpoint . ': got ' . count($data) . ' of ' . $count . ' entries', 0);
        }
        return array_slice($data, 0, $count);
    }

    // Prüfung der Einträge einer Zeitreihe: Beginn mit dem aktuellen Zeitraum (bzw. dem davor) und ohne Lücken; liefert '' oder den Fehlertext
    private function CheckOneCall4Timeline(array $data, int $step)
    {
        if ($data == []) {
            return '';
        }
        $now = time();
        $prev = 0;
        foreach ($data as $i => $ent) {
            $dt = (int) ($ent['dt'] ?? 0);
            if ($i == 0) {
                if ($dt > $now || $dt <= $now - 2 * $step) {
                    return 'invalid data (first entry from ' . gmdate('d.m.Y H:i', $dt) . ' UTC)';
                }
            } elseif ($dt != $prev + $step) {
                return 'invalid data (gap after ' . gmdate('d.m.Y H:i', $prev) . ' UTC, next entry from ' . gmdate('d.m.Y H:i', $dt) . ' UTC)';
            }
            $prev = $dt;
        }
        return '';
    }

    // geschätzte Anzahl der API-Aufrufe pro Tag (One Call API 4.0: je Endpunkt und Seite ein Aufruf)
    private function EstimateApiCallsPerDay()
    {
        $update_interval = $this->ReadPropertyInteger('update_interval');
        if ($update_interval <= 0) {
            return 0;
        }

        $api_version = $this->ReadPropertyInteger('api_version');
        if ($api_version == self::$API_VERSION_4_0) {
            $counts = [
                'minutely' => $this->ReadPropertyInteger('minutely_forecast_count'),
                'hourly'   => $this->ReadPropertyInteger('hourly_forecast_count'),
                'daily'    => $this->ReadPropertyInteger('daily_forecast_count'),
            ];
            $n_updates = (int) ceil(1440 / $update_interval);
            $total = $n_updates;
            foreach ($counts as $key => $count) {
                if ($count > 0) {
                    $need = $key == 'daily' ? $count + 1 : $count;
                    $pages = (int) ceil($need / self::$API4_PAGE_SIZE[$key]);
                    // Abruf frühestens nach dem Mindestabstand, aber nur bei einer Aktualisierung
                    $interval = $this->ReadPropertyInteger($key . '_forecast_interval');
                    $n_calls = $interval > 0 ? (int) ceil(1440 / (ceil($interval / $update_interval) * $update_interval)) : $n_updates;
                    $total += $pages * min($n_calls, $n_updates);
                }
            }
            return $total;
        }

        return (int) ceil(1440 / $update_interval);
    }

    // $quiet: Fehler nicht ins Log und nicht als Status, nur in $error (der Aufrufer entscheidet)
    // $max_attempts: abweichende Anzahl der Wiederholungen (-1 = Einstellung 'curl_exec_attempts')
    private function do_HttpRequest($cmd, $args, bool $quiet = false, int $max_attempts = -1, &$error = null)
    {
        $curl_exec_timeout = $this->ReadPropertyInteger('curl_exec_timeout');
        $curl_exec_attempts = $max_attempts >= 0 ? $max_attempts : $this->ReadPropertyInteger('curl_exec_attempts');
        $curl_exec_delay = $this->ReadPropertyFloat('curl_exec_delay');

        $appid = $this->ReadPropertyString('appid');

        $base_url = 'https://api.openweathermap.org/' . $cmd;
        $url = $base_url . '?appid=' . $appid;

        if ($args != '') {
            foreach ($args as $arg => $value) {
                $url .= '&' . $arg;
                if ($value != '') {
                    $url .= '=' . rawurlencode((string) $value);
                }
            }
        }

        $this->SendDebug(__FUNCTION__, 'http-get: url=' . $this->MaskSecrets($url), 0);

        $time_start = microtime(true);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_HEADER, 0);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, $curl_exec_timeout);

        $attempt = 0;
        do {
            $attempt++;
            $cdata = curl_exec($ch);
            $cerrno = curl_errno($ch);
            $cerror = $cerrno ? curl_error($ch) : '';
            $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($cerrno) {
                $this->SendDebug(__FUNCTION__, ' => attempt=' . $attempt . ', got curl-errno ' . $cerrno . ' (' . $cerror . ')', 0);
                if ($attempt <= $curl_exec_attempts) {
                    IPS_Sleep((int) floor($curl_exec_delay * 1000));
                }
            }
        } while ($cerrno && $attempt <= $curl_exec_attempts);
        if (IPS_GetKernelVersion() < 8.5) {
            curl_close($ch);
        }

        $duration = round(microtime(true) - $time_start, 2);
        $this->SendDebug(__FUNCTION__, ' => errno=' . $cerrno . ', httpcode=' . $httpcode . ', duration=' . $duration . 's, attempts=' . $attempt, 0);
        $this->SendDebug(__FUNCTION__, '    cdata=' . $this->MaskSecrets($cdata, [$appid]), 0);

        $statuscode = 0;
        $err = '';
        $jdata = '';
        if ($cerrno) {
            $statuscode = self::$IS_SERVERERROR;
            $err = 'got curl-errno ' . $cerrno . ' (' . $cerror . ')';
        } elseif ($httpcode != 200) {
            if ($httpcode >= 500 && $httpcode <= 599) {
                $statuscode = self::$IS_SERVERERROR;
                $err = 'got http-code ' . $httpcode . ' (server error)';
            } else {
                $err = 'got http-code ' . $httpcode . ' (' . $this->HttpCode2Text($httpcode) . ')';
                $statuscode = self::$IS_HTTPERROR;
            }
            // Fehlermeldung von OpenWeatherMap übernehmen (z.B. fehlende Subscription)
            $jerr = @json_decode((string) $cdata, true);
            if (is_array($jerr)) {
                $msg = (string) ($jerr['message'] ?? '');
                if ($msg != '') {
                    $err .= ': ' . $msg;
                }
            }
        } elseif ($cdata == '') {
            $statuscode = self::$IS_INVALIDDATA;
            $err = 'no data';
        } else {
            $jdata = @json_decode($cdata, true);
            if ($jdata == false) {
                $jdata = '';
                $statuscode = self::$IS_INVALIDDATA;
                $err = 'malformed response';
            }
        }

        $error = [
            'statuscode' => $statuscode,
            'err'        => $err,
        ];
        if ($statuscode) {
            $this->SendDebug(__FUNCTION__, ' => statuscode=' . $statuscode . ', err=' . $err, 0);
            if ($quiet == false) {
                $this->LogMessage('url=' . $base_url . ' => statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
                $this->MaintainStatus($statuscode);
            }
        }

        $collectApiCallStats = $this->ReadPropertyBoolean('collectApiCallStats');
        if ($collectApiCallStats) {
            $this->ApiCallCollect($url, $err, $statuscode);
        }

        return $jdata;
    }

    // relative Luffeuchtigkeit in absolute Feuchte umrechnen
    //   Quelle: https://www.wetterochs.de/wetter/feuchte.html
    public function CalcAbsoluteHumidity(float $temp, float $humidity)
    {
        if ($temp >= 0) {
            $a = 7.5;
            $b = 237.3;
        } else {
            $a = 7.6;
            $b = 240.7;
        }

        $R = 8314.3; // universelle Gaskonstante in J/(kmol*K)
        $mw = 18.016; // Molekulargewicht des Wasserdampfes in kg/kmol

        // Sättigungsdamphdruck in hPa
        $SDD = 6.1078 * pow(10, (($a * $temp) / ($b + $temp)));

        // Dampfdruck in hPa
        $DD = $humidity / 100 * $SDD;

        $v = log10($DD / 6.1078);

        // Taupunkttemperatur in °C
        $TD = $b * $v / ($a - $v);

        // Temperatur in Kelvin
        $TK = $temp + 273.15;

        // absolute Feuchte in g Wasserdampf pro m³ Luft
        $AF = pow(10, 5) * $mw / $R * $DD / $TK;
        $AF = round($AF * 10) / 10; // auf eine NK runden

        return $AF;
    }

    // gemessenen Luftdruck in absoluen Luftdruck (Meereshöhe) umrechnen
    //   Quelle: https://rechneronline.de/barometer/hoehe.php
    public function CalcAbsolutePressure(float $pressure, float $temp, float $altitude)
    {
        // Temperaturgradient (geschätzt)
        $TG = 0.0065;

        // Höhe = Differenz Meereshöhe zu Standort
        $ad = $altitude * -1;

        // Temperatur auf Meereshöhe herunter rechnen
        //     Schätzung: Temperatur auf Meereshöhe = Temperatur + Temperaturgradient * Höhe
        $T = $temp + $TG * $ad;
        // Temperatur in Kelvin
        $TK = $T + 273.15;

        // Luftdruck auf Meereshöhe = Barometeranzeige / (1-Temperaturgradient*Höhe/Temperatur auf Meereshöhe in Kelvin)^(0,03416/Temperaturgradient)
        $AP = $pressure / pow((1 - $TG * $ad / $TK), (0.03416 / $TG));

        return $AP;
    }

    // Windrichtung in Grad als Bezeichnung ausgeben
    //   Quelle: https://www.windfinder.com/wind/windspeed.htm
    public function ConvertWindDirection2Text(int $dir)
    {
        $dir2txt = [
            'N',
            'NNE',
            'NE',
            'ENE',
            'E',
            'ESE',
            'SE',
            'SSE',
            'S',
            'SSW',
            'SW',
            'WSW',
            'W',
            'WNW',
            'NW',
            'NNW',
        ];

        $idx = floor((($dir + 11.25) % 360) / 22.5);
        if ($idx >= 0 && $idx < count($dir2txt)) {
            $txt = $this->Translate($dir2txt[$idx]);
        } else {
            $txt = '';
        }
        return $txt;
    }

    // Windgeschwindigkeit in Beaufort umrechnen
    //   Quelle: https://de.wikipedia.org/wiki/Beaufortskala
    public function ConvertWindSpeed2Strength(int $speed)
    {
        $kn2bft = [1, 4, 7, 11, 16, 22, 28, 34, 41, 48, 56, 64];

        $kn = $speed / 1.852;
        for ($i = 0; $i < count($kn2bft); $i++) {
            if ($kn < $kn2bft[$i]) {
                break;
            }
        }
        return $i;
    }

    // Windstärke als Text ausgeben
    //  Quelle: https://de.wikipedia.org/wiki/Beaufortskala
    public function ConvertWindStrength2Text(int $bft)
    {
        $bft2txt = [
            'Calm',
            'Light air',
            'Light breeze',
            'Gentle breeze',
            'Moderate breeze',
            'Fresh breeze',
            'Strong breeze',
            'High wind',
            'Gale',
            'Strong gale',
            'Storm',
            'Hurricane force',
            'Violent storm'
        ];

        if ($bft >= 0 && $bft < count($bft2txt)) {
            $txt = $this->Translate($bft2txt[$bft]);
        } else {
            $txt = '';
        }
        return $txt;
    }

    // Temperatur als Heatindex umrechnen
    //   Quelle: https://de.wikipedia.org/wiki/Hitzeindex
    public function CalcHeatindex(float $temp, float $hum)
    {
        if ($temp < 27 || $hum < 40) {
            return $temp;
        }
        $c1 = -8.784695;
        $c2 = 1.61139411;
        $c3 = 2.338549;
        $c4 = -0.14611605;
        $c5 = -1.2308094 * pow(10, -2);
        $c6 = -1.6424828 * pow(10, -2);
        $c7 = 2.211732 * pow(10, -3);
        $c8 = 7.2546 * pow(10, -4);
        $c9 = -3.582 * pow(10, -6);

        $hi = $c1
            + $c2 * $temp
            + $c3 * $hum
            + $c4 * $temp * $hum
            + $c5 * pow($temp, 2)
            + $c6 * pow($hum, 2)
            + $c7 * pow($temp, 2) * $hum
            + $c8 * $temp * pow($hum, 2)
            + $c9 * pow($temp, 2) * pow($hum, 2);
        $hi = round($hi); // ohne NK
        return $hi;
    }

    private function ms2kmh($speed)
    {
        return is_numeric($speed) ? $speed * 3.6 : '';
    }

    public function GetRawData()
    {
        $data = $this->GetMultiBuffer('Data');
        $this->SendDebug(__FUNCTION__, 'size=' . strlen($data) . ', data=' . $data, 0);
        return $data;
    }
}

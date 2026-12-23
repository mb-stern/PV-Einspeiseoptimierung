<?php

declare(strict_types=1);

require_once __DIR__ . '/Providers.php';
require_once __DIR__ . '/EnergyManager.php';
require_once __DIR__ . '/EnergyPlan.php';
require_once __DIR__ . '/PurchaseTariff.php';
require_once __DIR__ . '/ArchiveHistory.php';
require_once __DIR__ . '/VehicleChargingHistory.php';
require_once __DIR__ . '/ControlJournal.php';
require_once __DIR__ . '/ForecastVerification.php';
require_once __DIR__ . '/ForecastSources.php';

use PVOptimization\ArchiveHistory;
use PVOptimization\ControlJournal;
use PVOptimization\EnergyManager;
use PVOptimization\EnergyPlan;
use PVOptimization\ForecastSources;
use PVOptimization\ForecastVerification;
use PVOptimization\Providers;
use PVOptimization\PurchaseTariff;
use PVOptimization\VehicleChargingHistory;

class PVEinspeiseoptimierung extends IPSModuleStrict
{
    private const CONTROL_SWITCHES = [
        'FeedInControl' => ['Automatische PV-Abregelung', 200],
        'WallboxControl' => ['Automatische Wallboxregelung', 201],
    ];
    private const WEB_PANELS = [
        'Journal' => ['journalPanel', 'Protokoll', 202],
        'Solar' => ['dailyPanel', 'Solarproduktion und Prognose', 210],
        'PVPower' => ['pvPowerPanel', 'PV-Leistung', 220],
        'Prices' => ['pricePanel', 'Preisübersicht', 230],
        'Grid' => ['integrationPanel', 'Netzanschluss', 240],
        'Wallbox' => ['wallboxPanel', 'Wallbox', 250],
        'Storage' => ['batteryHistoryPanel', 'Speicher', 260],
    ];
    private const UPDATE_INTERVAL = 15000;
    private const INPUT_UPDATE_DELAY = 250;
    private const POWER_UPDATE_DELAY = 2000;
    private const TILE_VISUALIZATION = '{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}';
    private const ECB_RATES = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
    private const FORECAST_DAYS = [
        ['heute', 'TodayForecast', 130],
        ['morgen', 'TomorrowForecast', 150],
        ['übermorgen', 'DayAfterTomorrowForecast', 170],
    ];
    private const PURCHASE_PRICE_FIELDS = [
        'PurchaseTotalPrice', 'FixedPurchasePrice', 'FixedGridPrice',
        'OffPeakTotalPrice', 'OffPeakPurchasePrice', 'OffPeakGridPrice', 'PurchasePriceAdder',
    ];
    public function Create(): void
    {
        parent::Create();
        foreach (self::CONTROL_SWITCHES + self::WEB_PANELS as $key => $_) {
            $this->RegisterPropertyBoolean('Show' . $key, false);
        }
        $this->RegisterPropertyString('Currency', 'EUR');
        $this->RegisterPropertyFloat('PriceFactor', 100);
        $this->RegisterPropertyFloat('PriceFee', 0);
        $this->RegisterPropertyFloat('PriceHknRappen', 0);
        $this->RegisterPropertyBoolean('FloorCompensationAtZero', false);

        $this->RegisterPropertyString('SolarForecasts', '[]');
        $this->RegisterPropertyBoolean('ForecastAutoCalibration', true);

        $this->RegisterPropertyInteger('EnergyManagerInstance', 0);
        $this->RegisterPropertyInteger('WallboxSelection', 0);
        $this->RegisterPropertyInteger('ExternalVehicleSoC', 0);
        $this->RegisterPropertyString('PurchaseTariffType', 'fixed');
        $this->RegisterPropertyString('PurchaseTariffInput', 'total');
        foreach (self::PURCHASE_PRICE_FIELDS as $field) {
            $this->RegisterPropertyFloat($field, 0.0);
            $this->RegisterPropertyFloat($field . 'Rappen', 0.0);
        }
        $this->RegisterPropertyBoolean('DualTariff', false);
        $this->RegisterPropertyString('OffPeakStart', '22:00');
        $this->RegisterPropertyString('OffPeakEnd', '06:00');
        $this->RegisterPropertyBoolean('OffPeakWeekends', false);
        $this->RegisterPropertyString('PeakPushVisualizations', '[]');

        $this->RegisterAttributeString('State', '{}');
        $this->RegisterAttributeString('ChargeTarget', '{}');
        $this->RegisterAttributeString('VehicleChargeHistory', '{}');
        $this->RegisterAttributeString('ControlJournal', '{}');
        $this->RegisterAttributeString('SolarBalanceDate', '');
        $this->RegisterAttributeString('Tile', '{}');
        $this->RegisterAttributeBoolean('FeedInControl', true);
        $this->RegisterAttributeBoolean('WallboxControl', false);
        $this->RegisterAttributeString('PVControlOwnership', '{}');

        $this->RegisterAttributeString('ForecastCalibration', '{}');
        $this->RegisterAttributeString('GroupCalibration', '{}');
        $this->RegisterVariableInteger('MaximumFeedIn', 'Erlaubte Einspeisung', [
            'PRESENTATION' => VARIABLE_PRESENTATION_SLIDER, 'SUFFIX' => ' W', 'DIGITS' => 0
        ], 60);
        $this->RegisterVariableBoolean('MaximumFeedInActive', 'Einspeisebegrenzung aktiv', [], 70);
        foreach (self::FORECAST_DAYS as [$day, $valueIdent, $position]) {
            $this->RegisterVariableFloat($valueIdent, 'Solarprognose ' . $day . ' (kWh)', [], $position);
        }
        $this->RegisterVariableBoolean('WallboxChargePause', 'Wallbox-Ladepause', [], 190);
        $this->RegisterTimer('Update', 0, 'PVOPT_Update($_IPS["TARGET"]);');
        $this->RegisterTimer('InputUpdate', 0, 'PVOPT_UpdateFromInput($_IPS["TARGET"]);');
        $this->RegisterTimer('FeedInTestGuard', 0, 'PVOPT_Update($_IPS["TARGET"]);');
        $this->RegisterTimer('WallboxPauseGuard', 0, 'PVOPT_CheckWallboxPause($_IPS["TARGET"]);');
        $this->SetVisualizationType(1);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->syncConfiguredReferences();
        $this->SetBuffer('FeedInTest', '');
        $this->SetTimerInterval('FeedInTestGuard', 0);
        $this->writeWallboxPause(null, time());
        $this->SetBuffer('ArchiveCharts', '');
        $this->SetBuffer('ArchiveSelection', '');
        $this->SetBuffer('VehicleLearning', '');
        $this->removeObsoleteVariables();
        foreach (self::CONTROL_SWITCHES as $key => [$name, $position]) {
            $show = $this->ReadPropertyBoolean('Show' . $key);
            $ident = 'Set' . $key;
            $this->MaintainVariable($ident, $name, VARIABLETYPE_BOOLEAN, [
                'PRESENTATION' => VARIABLE_PRESENTATION_SWITCH,
            ], $position, $show);
            if ($show) {
                $this->EnableAction($ident);
                $this->setChanged($ident, $this->ReadAttributeBoolean($key));
            }
        }
        $this->SetBuffer('NextWebPanels', '');
        foreach (self::WEB_PANELS as $key => [, $caption, $position]) {
            $this->MaintainVariable('Web' . $key, $caption, VARIABLETYPE_STRING, [
                'PRESENTATION' => VARIABLE_PRESENTATION_WEB_CONTENT, 'HTML_TYPE' => 0, 'PADDING' => false,
            ], $position, $this->ReadPropertyBoolean('Show' . $key));
        }
        // Preserve custom names and existing variable IDs on upgrade.
        foreach (['MaximumFeedIn' => 'Erlaubte Einspeisung', 'MaximumFeedInActive' => 'Einspeisebegrenzung aktiv'] as $ident => $name) {
            $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
            if ($id && IPS_GetName($id) === $name . ' (§9)') {
                IPS_SetName($id, $name);
            }
        }
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') ? INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN : 1);
        $this->SetTimerInterval('Update', self::UPDATE_INTERVAL);
        if (IPS_GetKernelRunlevel() === KR_READY) {
            $this->Update();
        } else {
            $this->publishFeedIn(null);
        }
    }

    private function syncConfiguredReferences(): void
    {
        $ids = [$this->ReadPropertyInteger('EnergyManagerInstance'), $this->ReadPropertyInteger('ExternalVehicleSoC'),
            $this->ReadPropertyInteger('WallboxSelection'), ...$this->pushTargets()];
        $wanted = array_unique(array_filter($ids, fn(int $id): bool => $id > 1 && $id !== $this->InstanceID && IPS_ObjectExists($id)));
        $registered = $this->GetReferenceList();
        foreach (array_diff($registered, $wanted) as $id) {
            $this->UnregisterReference($id);
        }
        foreach (array_diff($wanted, $registered) as $id) {
            $this->RegisterReference($id);
        }
    }

    private function removeObsoleteVariables(): void
    {
        $obsolete = ['MarketPrice', 'Compensation', 'PriceAvailable', 'CurrentPower',
            'CurrencyCode', 'FeedInRecommended', 'RecommendationValid', 'ControlStatus', 'IntegrationStatus',
            'TodayForecastAvailable', 'ForecastAvailable', 'DayAfterTomorrowForecastAvailable'];
        $sourceVariable = '/^Forecast[a-f0-9]{20}Source[1-9][0-9]*(?:TodayForecast(?:Available)?|TomorrowForecast|ForecastAvailable|DayAfterTomorrowForecast(?:Available)?)$/D';
        foreach (IPS_GetChildrenIDs($this->InstanceID) as $id) {
            if (!IPS_VariableExists($id)) {
                continue;
            }
            $ident = IPS_GetObject($id)['ObjectIdent'];
            if (in_array($ident, $obsolete, true) || preg_match($sourceVariable, $ident)) {
                $this->UnregisterVariable($ident);
            }
        }
    }

    public function Migrate(string $JSONData): string
    {
        parent::Migrate($JSONData);
        $data = json_decode($JSONData, false, 512, JSON_THROW_ON_ERROR);
        $original = (array) ($data->configuration ?? []);
        $config = $original;
        $state = json_decode($data->attributes->State ?? '{}', true) ?? [];
        $originalState = $state;
        foreach (['PriceSource', 'EntsoeToken', 'MarketArea', 'TimeZone', 'UseEnergyManagerPrices', 'ExchangeRate', 'ShowForecastMix', 'ForecastChartDays'] as $property) {
            unset($config[$property]);
        }
        foreach (['MinimumPrice', 'UseForecast', 'MinimumForecast', 'OnMissingData', 'CurtailmentMode', 'BatteryLevelVariable', 'BatteryFullLevel'] as $property) {
            unset($config[$property]);
        }
        unset($config['BatteryLookahead'], $config['AllowSurplusLoads'], $state['surplusAt'], $state['loadChangedAt']);
        unset($config['ImportLimitEnabled'], $config['MaximumGridImport'], $config['ImportHeadroom'], $config['ManagedLoads']);
        unset($config['VehicleDetectionVariable'], $config['Vehicles']);
        unset($config['BatteryActionVariable'], $config['BatteryMaximumPriceVariable']);
        if (array_key_exists('PurchasePriceEnabled', $config)) {
            $config['PurchaseTariffType'] ??= $config['PurchasePriceEnabled'] ? 'dynamic' : 'fixed';
            unset($config['PurchasePriceEnabled']);
        }
        if (($config['Currency'] ?? '') === 'CHF') {
            foreach (self::PURCHASE_PRICE_FIELDS as $field) {
                $rappen = $field . 'Rappen';
                if (isset($config[$field]) && !array_key_exists($rappen, $config)) {
                    $config[$rappen] = (float) $config[$field] * 100;
                    unset($config[$field]);
                }
            }
        }
        unset($config['Plants'], $config['PowerVariable'], $config['PowerUnit']);
        $legacy = (int) ($config['PeakPushVisualization'] ?? 0);
        if ($legacy > 0 && !isset($config['PeakPushVisualizations'])) {
            $config['PeakPushVisualizations'] = json_encode([['Instance' => $legacy, 'Enabled' => true]], JSON_THROW_ON_ERROR);
        }
        $targets = json_decode($config['PeakPushVisualizations'] ?? '[]', true);
        if (is_array($targets)) {
            $updated = $targets;
            foreach ($targets as $index => $target) {
                if (!is_array($target)) {
                    continue;
                }
                $enabled = (bool) ($target['Enabled'] ?? true) && ($config['ForecastPushEnabled'] ?? true);
                $updated[$index]['Enabled'] = $enabled;
                $updated[$index] += ['PV' => $enabled, 'Wallbox' => $enabled, 'Faults' => $enabled];
            }
            if ($updated !== $targets) {
                $config['PeakPushVisualizations'] = json_encode($updated, JSON_THROW_ON_ERROR);
            }
        }
        if (!($config['ForecastPushEnabled'] ?? true)) {
            unset($state['forecastPush']);
            foreach (array_keys($state['groupTracking'] ?? []) as $group) {
                unset($state['groupTracking'][$group]['forecastPush']);
            }
        }
        unset($config['ForecastPushEnabled']);
        $removedSettings = [
            'PeakPushVisualization', 'PeakPushEnabled', 'PeakPushHours', 'BatteryArbitrage', 'BatterySelection', 'Batteries', 'MinimumSalePrice',
            'MinimumBatteryMargin', 'HighPriceDifference', 'HighPriceDifferenceRappen', 'BatteryControlMode',
            'BatteryPowerAction', 'BatteryPowerInvert', 'BatteryModeAction', 'BatteryIdleMode', 'BatteryChargeMode',
            'BatteryDischargeMode', 'BatteryChargeLimitVariable', 'BatteryDischargeLimitVariable', 'BatteryChargeMaximum',
            'BatteryDischargeMaximum', 'BatteryPreserveForPeak', 'BatteryEfficiency', 'BatteryReserve', 'BatteryTarget',
        ];
        $config = array_diff_key($config, array_fill_keys($removedSettings, true));
        unset($state['pushTargets'], $state['pushAttempt'], $state['pushUntil'], $state['recentBatteryCharge']);
        unset($config['AutomaticControl'], $config['ControlVariable'],
            $state['pvCurtailment'], $state['pvSurplusWait'], $state['pvCheckUntil'], $state['pvCheckPending'],
            $state['chargingPeak'], $state['journalReleasePending'], $state['journalSelfConsumption']);
        // Keep PVControlOwnership for read-only verification of legacy limits.
        $changedAttributes = false;
        foreach (['ManualControl', 'AutomaticControlState', 'WallboxCommand'] as $obsolete) {
            if (isset($data->attributes->$obsolete)) {
                unset($data->attributes->$obsolete);
                $changedAttributes = true;
            }
        }
        ForecastSources::migrate($config, $state, new DateTimeZone(date_default_timezone_get()));
        if (isset($config['SolarForecasts'])) {
            $rows = ForecastSources::rows($config['SolarForecasts']);
            $updated = array_map(static fn(array $row): array =>
                $row + ['AutoCalibration' => (bool) ($config['ForecastAutoCalibration'] ?? true)], $rows);
            $updated = ForecastSources::groupRows($updated);
            if ($updated !== $rows) {
                $config['SolarForecasts'] = json_encode($updated, JSON_THROW_ON_ERROR);
            }
        }
        unset($config['ForecastAutoCalibration']);
        if ($config === $original && $state === $originalState && !$changedAttributes) {
            return '';
        }
        if ($state !== $originalState) {
            $data->attributes ??= new stdClass();
            $data->attributes->State = json_encode($state, JSON_THROW_ON_ERROR);
        }
        $data->configuration = (object) $config;
        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    public function GetConfigurationForm(): string
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true, 512, JSON_THROW_ON_ERROR);
        $energy = $this->energy();
        $state = json_decode($this->ReadAttributeString('State'), true) ?? [];
        $exchange = $state['exchange'] ?? [];
        $currency = $this->ReadPropertyString('Currency');
        $pauseHint = $this->wallboxPauseHint($energy);
        $hasWallbox = ($energy['configuredWallboxes'] ?? 0) > 0;
        foreach ($this->formFields($form['elements']) as &$element) {
            if (in_array($element['name'] ?? '', ['ShowWallbox', 'ShowWallboxControl'], true)) {
                $element['visible'] = $hasWallbox || $this->ReadPropertyBoolean($element['name']);
            }
            if (($element['name'] ?? '') === 'PeakPushVisualizations' && !$hasWallbox) {
                foreach ($element['columns'] as &$column) {
                    if ($column['name'] === 'Wallbox') {
                        $column['visible'] = false;
                        unset($column['edit']);
                    }
                }
                unset($column);
            } elseif (($element['name'] ?? '') === 'WallboxSelection') {
                $element['visible'] = $hasWallbox && (count($energy['wallboxes']) > 1 || $this->ReadPropertyInteger('WallboxSelection') !== 0);
                $element['options'] = [['value' => 0, 'caption' => 'Automatisch bei einer Wallbox']];
                foreach ($energy['wallboxes'] as $id => $wallbox) {
                    $element['options'][] = ['value' => $id, 'caption' => $wallbox['name']];
                }
            } elseif (($element['name'] ?? '') === 'VehicleSoCSettings') {
                $element['visible'] = $hasWallbox;
            } elseif (($element['name'] ?? '') === 'WallboxPauseSetupStatus') {
                $element['caption'] = $pauseHint;
                $element['visible'] = $pauseHint !== '';
            } elseif (($element['name'] ?? '') === 'SolarForecasts') {
                $element['values'] = $this->forecastRows();
                $element['form'] = 'return json_decode(PVOPT_GetForecastRowForm($id, $SolarForecasts["Provider"] ?? "solcast", $SolarForecasts["LocationSource"] ?? "symcon", (bool) ($SolarForecasts["FetchDaylight"] ?? true), (bool) ($SolarForecasts["SpreadDaylight"] ?? true)), true);';
            } elseif (($element['name'] ?? '') === 'ForecastScheduleStatus') {
                $schedule = $this->forecastSchedule($state, new DateTimeImmutable())['lines'];
                $element['visible'] = $schedule !== [];
                $element['caption'] = implode(' · ', $schedule);
            } elseif (($element['name'] ?? '') === 'PurchaseTariffSettings') {
                $visibility = $this->tariffVisibility(
                    $this->ReadPropertyString('PurchaseTariffInput'),
                    $this->ReadPropertyBoolean('DualTariff'),
                    $currency,
                    $this->dynamicPurchaseTariff()
                );
                $element['items'] = $this->tariffFormItems($element['items'], $visibility, $currency);
            } elseif (($element['name'] ?? '') === 'PriceHknRappen') {
                $element['visible'] = $currency === 'CHF';
            } elseif (($element['name'] ?? '') === 'CompensationSettings' && $currency !== 'EUR') {
                $rate = $this->exchangeRate($exchange, $currency, time());
                foreach ($element['items'] as &$item) {
                    if (($item['name'] ?? '') === 'ExchangeRateStatus' && $rate !== null) {
                        $item['caption'] = 'EZB-Referenzkurs vom ' . gmdate('d.m.Y', $exchange['day']) . ' · 1 EUR = '
                            . number_format($rate, 6, ',', '') . ' ' . $currency;
                    }
                }
                unset($item);
            }
        }
        // The wallbox instructions already appear beside the Energy Manager selection.
        $groups = [];
        foreach ($this->forecastSources(new DateTimeZone(date_default_timezone_get())) as $source) {
            $groups[$source['group']][] = $source['label'];
        }
        ksort($groups);
        foreach ($form['elements'] as &$section) {
            if (($section['name'] ?? '') !== 'SolarSection' || !$groups) {
                continue;
            }
            $buttons = [];
            foreach ($groups as $group => $labels) {
                $name = 'Gruppe ' . $group . ' · ' . implode(' + ', $labels);
                $buttons[] = [
                    'type' => 'Button', 'caption' => $name,
                    'confirm' => $name . ' neu lernen? Der Faktor wird auf 1,000 gesetzt. Nur neue Prognosen zählen. Archivmesswerte bleiben erhalten.',
                    'onClick' => 'echo PVOPT_ResetForecastGroup($id, ' . $group . ');', 'link' => false,
                ];
            }
            $section['items'][] = ['type' => 'ExpansionPanel', 'caption' => 'Prognosekorrektur zurücksetzen',
                'expanded' => false, 'items' => $buttons];
        }
        unset($section);
        $issues = array_diff($this->configurationIssues($energy, $exchange), [$pauseHint]);
        if ($issues !== []) {
            $hints = [['type' => 'Label', 'caption' => 'Hinweise zur gespeicherten Konfiguration']];
            foreach ($issues as $issue) {
                $hints[] = ['type' => 'Label', 'caption' => '• ' . $issue];
            }
            $form['elements'] = array_merge($hints, $form['elements']);
        }
        return json_encode($form, JSON_THROW_ON_ERROR);
    }

    private function formFields(array &$elements): array
    {
        $fields = [];
        foreach ($elements as &$element) {
            $fields[] = &$element;
            if (isset($element['items'])) {
                $fields = array_merge($fields, $this->formFields($element['items']));
            }
        }
        return $fields;
    }

    public function FindEnergyManager(): string
    {
        $instances = IPS_GetInstanceListByModuleID(EnergyManager::MODULE_ID);
        if ($instances === []) {
            return 'Kein Energie Manager gefunden. Lege zuerst die Instanz in Symcon an.';
        }
        if (count($instances) === 1) {
            $instance = reset($instances);
            $this->UpdateFormField('EnergyManagerInstance', 'value', $instance);
            return IPS_GetLocation($instance) . ' (#' . $instance . ') wurde im Formular ausgewählt. Bitte übernehmen.';
        }
        $locations = [];
        foreach ($instances as $instance) {
            $locations[] = IPS_GetLocation($instance) . ' (#' . $instance . ')';
        }
        sort($locations, SORT_NATURAL | SORT_FLAG_CASE);
        return "Mehrere Energie Manager gefunden. Wähle im Formular die passende Instanz.\n" . implode("\n", $locations);
    }

    public function CheckConfiguration(): string
    {
        $state = json_decode($this->ReadAttributeString('State'), true) ?? [];
        $energy = $this->energy();
        $issues = $this->configurationIssues($energy, $state['exchange'] ?? []);
        $report = $this->archiveReport($energy);
        $this->showArchiveAction($report);
        if ($issues === [] && $report['missing'] === [] && $report['external'] === [] && $report['errors'] === []) {
            $issues[] = 'Die gespeicherte Konfiguration ist vollständig.';
        }
        return trim(implode("\n", $issues) . "\n\n" . $report['message']);
    }

    private function historyIds(array $energy, ?array $wallbox): array
    {
        return [
            ...array_keys($energy['gridMeters']), ...array_column($energy['batteries'], 'levelVariable'),
            $wallbox['powerVariable'] ?? 0, $wallbox['socVariable'] ?? 0, $wallbox['plugVariable'] ?? 0,
        ];
    }

    private function archiveReport(array $energy): array
    {
        $archive = ArchiveHistory::instance();
        if ($archive <= 0) {
            $message = 'Symcon-Archiv · Keine Archive-Control-Instanz verfügbar.';
            return ['archive' => 0, 'missing' => [], 'external' => [], 'errors' => [$message], 'message' => $message];
        }
        $wallbox = $this->selectedWallbox($energy);
        $assistant = 'Energie Manager → Energie-Assistent → Archivierung → ';
        $sources = [];
        foreach ($energy['plants'] as $row) {
            $sources[(int) ($row['VariableID'] ?? 0)] = $assistant . 'Energieproduktion';
        }
        foreach (array_keys($energy['gridMeters']) as $id) {
            $deficit = count($energy['gridMeters']) === 2 && $id === array_key_last($energy['gridMeters']);
            $sources[$id] = $assistant . ($deficit ? 'Defizit' : 'Überschuss/Defizit');
        }
        foreach ($energy['batteries'] as $battery) {
            $sources[$battery['levelVariable']] = $assistant . 'Ladestand des Speichers';
        }
        if ($wallbox !== null) {
            $sources[$wallbox['powerVariable']] = $assistant . 'Aktueller Verbrauch der Wallbox';
            $sources[$wallbox['socVariable']] = $this->ReadPropertyInteger('ExternalVehicleSoC') > 0
                ? 'Symcon-Archiv → externer Fahrzeug-SoC' : $assistant . 'Ladestand des Fahrzeugs';
            $sources[$wallbox['plugVariable']] = 'Symcon-Archiv → Steckerstatus';
        }
        $outputs = $this->archivedOutputIds();
        $missing = $external = $errors = [];
        $active = 0;
        foreach (array_unique([...$outputs, ...array_keys($sources)]) as $id) {
            if ($id <= 1 || !IPS_VariableExists($id)) {
                continue;
            }
            try {
                $own = in_array($id, $outputs, true);
                if (!$own) {
                    $types = $id === ($wallbox['plugVariable'] ?? 0) ? [0, 1, 2] : [1, 2];
                    if (IPS_GetParent($id) === $this->InstanceID || !in_array(IPS_GetVariable($id)['VariableType'], $types, true)) {
                        continue;
                    }
                }
                if (AC_GetLoggingStatus($archive, $id)) {
                    ++$active;
                } elseif ($own) {
                    $missing[$id] = IPS_GetName($id) . ' (#' . $id . ')';
                } else {
                    $external[$id] = IPS_GetName(IPS_GetParent($id)) . ' · ' . IPS_GetName($id) . ' (#' . $id . ')'
                        . "\n  " . $sources[$id] . ' → Aufzeichnung aktivieren.';
                }
            } catch (Throwable) {
                $errors[] = 'Archivstatus für #' . $id . ' konnte nicht gelesen werden.';
            }
        }
        ksort($missing);
        $message = sprintf('Symcon-Archiv · %d von %d Aufzeichnungen aktiv.', $active, $active + count($missing) + count($external) + count($errors));
        if ($missing !== []) {
            $message .= "\n\nPV-Einspeiseoptimierung · Fehlende Aufzeichnungen\n• " . implode("\n• ", $missing)
                . "\nZum Aktivieren «Eigene Modulvariablen aufzeichnen» wählen.";
        }
        if ($external !== []) {
            $message .= "\n\nExterne Quellen · Fehlende Aufzeichnungen\n• " . implode("\n• ", $external);
        }
        return compact('archive', 'missing', 'external', 'errors') + ['message' => implode("\n", [$message, ...$errors])];
    }

    private function showArchiveAction(array $report): void
    {
        $missing = $report['missing'];
        $this->SetBuffer('ArchiveSelection', $missing === [] ? '' : json_encode([$report['archive'], array_keys($missing)], JSON_THROW_ON_ERROR));
        if ($missing !== []) {
            $this->UpdateFormField('EnableArchiveButton', 'confirm',
                "Diese Variablen der PV-Einspeiseoptimierung ab jetzt aufzeichnen? Externe Quellen und bestehende Aufzeichnungen bleiben unverändert.\n• "
                . implode("\n• ", $missing));
        }
        $this->UpdateFormField('EnableArchiveButton', 'visible', $missing !== []);
    }

    public function EnableMissingLogging(): string
    {
        $selection = json_decode($this->GetBuffer('ArchiveSelection'), true);
        $report = $this->archiveReport($this->energy());
        $archive = $report['archive'];
        if ($selection !== [$archive, array_keys($report['missing'])]) {
            $this->showArchiveAction($report);
            return "Auswahl geändert. Keine Aufzeichnung aktiviert.\n" . $report['message'];
        }
        $this->SetBuffer('ArchiveSelection', '');
        foreach (array_keys($report['missing']) as $id) {
            try {
                if (IPS_GetParent($id) === $this->InstanceID && !AC_GetLoggingStatus($archive, $id)) {
                    AC_SetLoggingStatus($archive, $id, true);
                }
            } catch (Throwable $error) {
                $this->SendDebug('Archiv #' . $id, $error->getMessage(), 0);
            }
        }
        $result = $this->archiveReport($this->energy());
        $this->showArchiveAction($result);
        return $result['message'];
    }

    private function archivedOutputIds(): array
    {
        $ids = [];
        foreach (self::FORECAST_DAYS as [, $ident]) {
            $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
            if ($id !== false && IPS_VariableExists($id)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    private function configurationIssues(array $energy, array $exchange): array
    {
        $issues = [];
        if (!$energy['available']) {
            $instances = IPS_GetInstanceListByModuleID(EnergyManager::MODULE_ID);
            $issues[] = match (count($instances)) {
                0 => 'Kein Energie Manager gefunden. Lege die Instanz in Symcon an und wähle sie hier aus.',
                1 => 'Energie Manager gefunden: ' . IPS_GetLocation(reset($instances)) . '. Mit Energie Manager finden auswählen und übernehmen.',
                default => 'Mehrere Energie Manager gefunden. Unter «Datenquelle» die passende Instanz auswählen und übernehmen.',
            };
        } else {
            try {
                $rows = $this->marketPrices($energy);
                $now = time();
                if (!array_filter($rows, static fn(array $row): bool => $row['start'] <= $now && $now < $row['end'])) {
                    $issues[] = 'Die Energiepreise im Energie Manager enthalten kein aktuelles Preisintervall. Die Strompreis-Instanz prüfen.';
                } elseif ($this->ReadAttributeBoolean('WallboxControl') && $this->selectedWallbox($energy) !== null
                    && !array_filter($rows, static fn(array $row): bool => $row['start'] > $now)) {
                    $issues[] = 'Die Energiepreise im Energie Manager enthalten noch keine künftigen Preisintervalle für die Planung.';
                }
            } catch (RuntimeException $error) {
                $issues[] = $error->getMessage();
            }
        }
        $currency = $this->ReadPropertyString('Currency');
        if ($this->exchangeRate($exchange, $currency, time()) === null) {
            $issues[] = $this->exchangeMessage($exchange, $currency);
        }

        foreach ($this->pushTargets() as $target) {
            if (!$this->pushVisualizationAvailable($target)) {
                $issues[] = 'Unter «Push-Benachrichtigungen» die Kachel-Visualisierung #' . $target . ' prüfen.';
            }
        }
        array_push($issues, ...$this->meterConfigurationIssues($energy), ...$this->wallboxConfigurationIssues($energy),
            ...$this->forecastConfigurationIssues());
        return $issues;
    }

    private function meterConfigurationIssues(array $energy): array
    {
        $issues = $this->legacyLimitWarnings();
        if (!$energy['available']) {
            return $issues;
        }
        if ($energy['import'] === null || $energy['export'] === null || in_array(0.0, $energy['gridMeters'], true)) {
            $issues[] = 'Energie Manager → Zähler · Smart Meter auswählen und Quelle (W) zuordnen. Bei getrennten Messwerten zusätzlich eine andere Variable für Defizit (W) wählen.';
        }
        $planning = $this->ReadAttributeBoolean('WallboxControl') && $this->selectedWallbox($energy) !== null;
        foreach ($energy['batteries'] as $battery) {
            $missing = $this->batteryMeterIssues($battery, count($energy['batteries']) > 1 || ($planning && ($battery['soc'] ?? 0) < 100));
            if ($missing !== []) {
                $issues[] = 'Energie Manager → Energiespeicher → ' . $battery['name'] . ' · ' . implode(', ', $missing) . ' prüfen.';
            }
        }
        if (!$energy['plants']) {
            return $issues;
        }
        $watts = (int) @IPS_GetObjectIDByIdent('MaximumFeedIn', $this->InstanceID);
        $active = (int) @IPS_GetObjectIDByIdent('MaximumFeedInActive', $this->InstanceID);
        if ($watts <= 1 || $active <= 1 || $energy['feedIn'] !== [2, $watts, $active]) {
            $issues[] = "Energie Manager → Konfiguration für §14a und §9 · Absolute Begrenzung (W) wählen, Einspeisebegrenzung mit #$watts und Einspeisebegrenzung aktiv mit #$active verknüpfen. Netzbetreibervorgaben haben Vorrang.";
        }
        foreach ($energy['plants'] as $row) {
            $where = 'Energie Manager → Energieproduktion → ' . ($row['Name'] ?? 'PV-Anlage') . ' · ';
            if (EnergyManager::number((int) ($row['VariableID'] ?? 0)) === null) {
                $issues[] = $where . 'Variable mit Energieproduktion (W) zuordnen.';
            }
            $id = (int) ($row['RestrictVariableID'] ?? 0);
            if ($id <= 1 || !IPS_VariableExists($id) || !EnergyManager::productionActionAvailable($id)) {
                $issues[] = $where . 'Für die Abregelung eine Variable für Einschränkung (§9) mit Aktion in Watt zuordnen.';
            }
            if (($row['MaximumProduction'] ?? 0) <= 0) {
                $issues[] = $where . 'Maximale Produktion (§9) in Watt eintragen.';
            }
        }
        return $issues;
    }

    private function batteryMeterIssues(array $battery, bool $capacityRequired = true): array
    {
        return array_keys(array_filter([
            'Kapazität (kWh)' => $capacityRequired && (!is_finite($battery['capacity']) || $battery['capacity'] <= 0),
            'Ladestand (%)' => $battery['soc'] === null,
            'aktuelle Batterieleistung (W)' => $battery['power'] === null,
        ]));
    }

    private function wallboxConfigurationIssues(array $energy): array
    {
        if (!$energy['available']
            || $energy['configuredWallboxes'] === 0) {
            return [];
        }
        $wallbox = $this->selectedWallbox($energy);
        if ($wallbox === null) {
            return ['Wallboxregelung · Die Wallbox im Energie Manager prüfen und unter «Datenquelle» auswählen.'];
        }

        $pauseHint = $this->wallboxPauseHint($energy);
        $issues = $pauseHint === '' ? [] : [$pauseHint];
        if ($wallbox['power'] === null) {
            $issues[] = 'Energie Manager → Wallboxen · Aktueller Verbrauch (W) zuordnen.';
        }
        if ($wallbox['socVariable'] <= 1 || !IPS_VariableExists($wallbox['socVariable'])
            || !in_array(IPS_GetVariable($wallbox['socVariable'])['VariableType'], [1, 2], true)) {
            $issues[] = $this->ReadPropertyInteger('ExternalVehicleSoC') > 0
                ? 'Wallbox · Externen Fahrzeug-SoC prüfen oder Auswahl löschen, um den Energie Manager zu verwenden.'
                : 'Energie Manager → Wallboxen · Ladestand des Fahrzeugs zuordnen oder externen Fahrzeug-SoC auswählen.';
        }
        if (!$this->ReadAttributeBoolean('WallboxControl')) {
            return $issues;
        }
        if ($wallbox['mode'] === null) {
            $issues[] = 'Wallboxregelung · Die Modusvariable der Wallbox im Energie Manager prüfen.';
        }
        if (!is_finite($wallbox['maximumPower']) || $wallbox['maximumPower'] <= 0) {
            $issues[] = 'Wallboxregelung · Im Energie Manager Phasen und maximalen Ladestrom der Wallbox prüfen.';
        }

        if (!is_finite($wallbox['minimumPower']) || $wallbox['minimumPower'] <= 0 || $wallbox['minimumPower'] > $wallbox['maximumPower']) {
            $issues[] = 'Wallbox-Ladepause · Im Energie Manager den minimalen Ladestrom der Wallbox prüfen.';
        }
        if (!$energy['plants']) {
            $issues[] = 'Wallbox-Ladepause · PV-Leistung im Energie Manager unter Energieproduktion zuordnen.';
        }
        $sources = $this->forecastSources(new DateTimeZone(date_default_timezone_get()));
        if (!array_filter($sources, static fn(array $source): bool => $source['hourly'] || $source['provider'] === 'solcast')) {
            $issues[] = 'Wallbox-Ladepause · Eine stündliche Solarprognose einrichten.';
        }
        // Der gemeinsame Archivbericht nennt die fehlenden Aufzeichnungen.
        return $issues;
    }

    private function forecastConfigurationIssues(): array
    {
        $zone = new DateTimeZone(date_default_timezone_get());
        $sources = $this->forecastSources($zone);
        $issues = [];
        foreach ($sources as $source) {
            $issue = ForecastSources::credentialIssue($source);
            if ($issue !== '') {
                $issues[] = $source['label'] . ' · ' . $issue;
            }
            if (!$source['daylight'] && $source['schedule'] === null) {
                $issues[] = $source['label'] . ' · Beginn und Ende der Abrufzeit im Format HH:MM eintragen.';
            }
        }
        return $issues;
    }

    public function UpdateForecastFields(string $provider, string $locationSource = 'symcon'): void
    {
        $fields = $this->forecastFormVisibility($provider, $locationSource);
        if ($fields['SymconForecastLocation']) {
            $this->UpdateFormField('SymconForecastLocation', 'caption', $this->forecastLocationCaption());
        }
        foreach ($fields as $field => $visible) {
            $this->UpdateFormField($field, 'visible', $visible);
        }
    }

    public function UpdateForecastLocationFields(string $source): void
    {
        $this->UpdateForecastFields('meteoblue', $source);
    }

    public function UpdateForecastScheduleFields(bool $daylight, bool $spread = true): void
    {
        $this->UpdateFormField('SpreadDaylight', 'visible', $daylight);
        $this->UpdateFormField('FetchInterval', 'visible', !$daylight || !$spread);
        $this->UpdateFormField('ForecastClockWindow', 'visible', !$daylight);
    }

    public function GetForecastRowForm(string $provider, string $locationSource = 'symcon', bool $daylight = false, bool $spread = true): string
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true, 512, JSON_THROW_ON_ERROR);
        $fields = $this->forecastFormVisibility($provider, $locationSource) + [
            'ForecastClockWindow' => !$daylight, 'SpreadDaylight' => $daylight, 'FetchInterval' => !$daylight || !$spread,
        ];
        foreach ($this->formFields($form['elements']) as $element) {
            if (($element['name'] ?? '') !== 'SolarForecasts') {
                continue;
            }
            $editor = $element['form'];
            foreach ($editor as &$item) {
                $name = $item['name'] ?? '';
                if (isset($fields[$name])) {
                    $item['visible'] = $fields[$name];
                    if ($name === 'SymconForecastLocation' && $item['visible']) {
                        $item['caption'] = $this->forecastLocationCaption();
                    }
                }
            }
            unset($item);
            return json_encode($editor, JSON_THROW_ON_ERROR);
        }
        return '[]';
    }

    private function forecastFormVisibility(string $provider, string $locationSource): array
    {
        $meteoblue = $provider === 'meteoblue';
        $manual = $meteoblue && $locationSource === 'manual';
        return [
            'Site' => $provider === 'solcast',
            'SolcastResourceHelp' => $provider === 'solcast',
            'LocationSource' => $meteoblue,
            'SymconForecastLocation' => $meteoblue && !$manual,
            'Latitude' => $manual,
            'Longitude' => $manual,
        ] + array_fill_keys(['MeteoblueResolution', 'Altitude', 'Capacity', 'Tilt', 'Facing', 'Efficiency', 'Tracker', 'Field', 'Unit'], $meteoblue);
    }

    private function forecastLocationCaption(): string
    {
        $location = ForecastSources::symconLocation();
        if ($location === null) {
            return 'In Symcon unter Kern-Instanzen → Standort sind keine gültigen Koordinaten hinterlegt.';
        }
        return 'Breitengrad ' . number_format($location['latitude'], 6, ',', '') . '° · Längengrad '
            . number_format($location['longitude'], 6, ',', '') . '°';
    }

    public function UpdateTariffFields(string $mode, bool $dual, string $currency = '', string $type = ''): void
    {
        $currency = $currency !== '' ? $currency : $this->ReadPropertyString('Currency');
        $this->UpdateFormField('PriceHknRappen', 'visible', $currency === 'CHF');
        $dynamic = $type === '' ? $this->dynamicPurchaseTariff() : $type === 'dynamic';
        foreach ($this->tariffVisibility($mode, $dual, $currency, $dynamic) as $field => $visible) {
            $this->UpdateFormField($field, 'visible', $visible);
        }
        foreach (self::PURCHASE_PRICE_FIELDS as $field) {
            $this->UpdateFormField($field, 'suffix', ' ' . $currency . '/kWh');
        }
    }

    private function tariffVisibility(string $mode, bool $dual, string $currency, bool $dynamic): array
    {
        $fixed = !$dynamic;
        $split = $mode === 'split';
        $offPeak = $fixed && $dual;
        $visible = [
            'PurchaseTariffInput' => $fixed, 'DualTariff' => $fixed,
            'PurchaseTotalPrice' => $fixed && !$split, 'FixedPurchasePrice' => $fixed && $split, 'FixedGridPrice' => $fixed && $split,
            'OffPeakTotalPrice' => $offPeak && !$split, 'OffPeakPurchasePrice' => $offPeak && $split, 'OffPeakGridPrice' => $offPeak && $split,
            'OffPeakStart' => $offPeak, 'OffPeakEnd' => $offPeak, 'OffPeakWeekends' => $offPeak,
            'PurchasePriceAdder' => $dynamic, 'DynamicTariffNote' => $dynamic,
        ];
        foreach (self::PURCHASE_PRICE_FIELDS as $field) {
            $visible[$field . 'Rappen'] = $visible[$field] && $currency === 'CHF';
            $visible[$field] = $visible[$field] && $currency !== 'CHF';
        }
        return $visible;
    }

    private function tariffFormItems(array $items, array $visibility, string $currency): array
    {
        $result = [];
        foreach ($items as $item) {
            $name = $item['name'] ?? '';
            if (isset($visibility[$name])) {
                $item['visible'] = $visibility[$name];
            }
            if (in_array($name, self::PURCHASE_PRICE_FIELDS, true)) {
                $rappen = $name . 'Rappen';
                $result[] = array_replace($item, ['name' => $rappen, 'suffix' => ' Rp./kWh', 'visible' => $visibility[$rappen]]);
                $item['suffix'] = ' ' . $currency . '/kWh';
            }
            $result[] = $item;
        }
        return $result;
    }

    private function updateWebPanels(array $tile): void
    {
        $now = time();
        $due = $now >= (int) $this->GetBuffer('NextWebPanels');
        $template = null;
        foreach (self::WEB_PANELS as $key => [$panel]) {
            if ((!$due && $key !== 'Journal') || !$this->ReadPropertyBoolean('Show' . $key)) {
                continue;
            }
            if ($key === 'Journal' && !isset($tile['controlJournal'])) {
                continue;
            }
            $template ??= file_get_contents(__DIR__ . '/module.html');
            $data = $this->panelData($panel, $tile);
            $this->setChanged('Web' . $key, str_replace('__PV_INITIAL_DATA__', $data, $template));
        }
        if ($due) {
            $this->SetBuffer('NextWebPanels', (string) ($now + 15));
        }
    }

    private function panelData(string $panel, array $tile): string
    {
        $fields = match ($panel) {
            'journalPanel' => ['controlJournal'],
            'dailyPanel' => ['todayForecast', 'tomorrow', 'forecastChart', 'forecastGroups', 'forecastLabel',
                'forecastError', 'forecastEfficiency', 'nextForecast', 'measuredSolar'],
            'pvPowerPanel' => ['power', 'plants', 'measuredSolar'],
            'pricePanel' => ['prices', 'priceChartEnd', 'compensation', 'market', 'marketError', 'hknSurcharge'],
            'integrationPanel' => ['integration', 'hasWallbox'],
            'wallboxPanel' => ['wallbox', 'wallboxControl', 'wallboxStatus', 'wallboxPause', 'hasWallbox'],
            'batteryHistoryPanel' => ['batteryHistory'],
            default => [],
        };
        $data = ['panel' => $panel, 'instanceId' => $this->InstanceID] + array_intersect_key($tile, array_flip(['now', 'zone', 'currency', ...$fields]));
        if ($panel === 'journalPanel') {
            // Keep the web view and its filters stable between journal changes.
            unset($data['now']);
        } elseif (!$fields) {
            $data['panelMessage'] = 'Bitte eine gültige Ansicht auswählen.';
        } elseif (!isset($tile['now'])) {
            $data['panelMessage'] = 'Warte auf Daten der PV-Einspeiseoptimierung.';
        } elseif ($panel === 'dailyPanel') {
            unset($data['measuredSolar']['power']);
        } elseif ($panel === 'pvPowerPanel') {
            unset($data['measuredSolar']['hours']);
        }
        // Zeitmarkierungen nur im Minutenraster ändern, ohne Messwerte zu runden.
        if (isset($data['now']) && in_array($panel, ['dailyPanel', 'pvPowerPanel', 'pricePanel'], true)) {
            $data['now'] = intdiv($data['now'], 60) * 60;
        }
        return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }

    public function GetVisualizationTile(): string
    {
        $tile = json_decode($this->ReadAttributeString('Tile'), true) ?? [];
        $tile['instanceId'] = $this->InstanceID;
        $tile['feedInControl'] = $this->ReadAttributeBoolean('FeedInControl');
        $tile['wallboxControl'] = $this->ReadAttributeBoolean('WallboxControl');
        $payload = json_encode($tile, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        return str_replace('__PV_INITIAL_DATA__', $payload, file_get_contents(__DIR__ . '/module.html'));
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident === 'SetChargeTarget') {
            if (!is_string($Value) || !preg_match('/^(\d+:\d+:[1-9]\d*):(0|[1-9]\d?|100)$/D', $Value, $parts)) {
                throw new InvalidArgumentException('Ungültiges Ladeziel.');
            }
            if (!$this->runUpdate(false, null, null, ['connection' => $parts[1], 'target' => (int) $parts[2]])) {
                throw new RuntimeException('Ladeziel nicht übernommen. Verbindung prüfen.');
            }
            return;
        }
        if (in_array($Ident, ['StartFeedInTest', 'ChangeFeedInTest', 'StopFeedInTest'], true)) {
            if (!is_int($Value) || $Value < 0 || $Value > 10000 || $Value % 500 !== 0) {
                throw new InvalidArgumentException('Erlaubt sind 0 bis 10’000 W in 500-W-Schritten.');
            }
            if (!$this->runUpdate(false, null, ['action' => $Ident, 'watts' => $Value])) {
                throw new RuntimeException('Aktualisierung läuft. Bitte erneut versuchen.');
            }
            return;
        }
        if (!is_bool($Value)) {
            throw new InvalidArgumentException('Ungültige Aktion für die PV-Einspeiseoptimierung.');
        }
        match ($Ident) {
            'SetFeedInControl' => $this->setFeedInControl($Value),
            'SetWallboxControl' => $this->SetWallboxControl($Value),
            default => throw new InvalidArgumentException('Ungültige Aktion für die PV-Einspeiseoptimierung.'),
        };
    }

    private function setFeedInControl(bool $enabled): void
    {
        if (!$this->runUpdate(false, $enabled)) {
            throw new RuntimeException('Aktualisierung läuft. Bitte erneut versuchen.');
        }
    }

    public function SetWallboxControl(bool $enabled): void
    {
        $lock = $this->updateLock();
        if (!IPS_SemaphoreEnter($lock, 5000)) {
            throw new RuntimeException('Die PV-Einspeiseoptimierung aktualisiert ihre Daten. Bitte erneut versuchen.');
        }
        try {
            $changed = $this->ReadAttributeBoolean('WallboxControl') !== $enabled;
            $this->WriteAttributeBoolean('WallboxControl', $enabled);
            if ($this->ReadPropertyBoolean('ShowWallboxControl')) {
                $this->setChanged('SetWallboxControl', $enabled);
            }
            if (!$enabled) {
                $this->writeWallboxPause(null, time());
            }
            $tile = json_decode($this->ReadAttributeString('Tile'), true) ?? [];
            $tile['wallboxControl'] = $enabled;
            $tile['wallboxStatus'] = $enabled ? 'Wallboxregelung wird geprüft' : 'Wallbox wird an den Energie Manager zurückgegeben';
            $tile['wallboxPause'] = null;
            if ($changed) {
                $this->recordUserEvent($tile, 'wallbox-auto', 'load', 'Wallboxregelung', $enabled ? 'Automatik ein' : 'Automatik aus', 'Manuell umgeschaltet');
            }
            $this->updateTile($tile);
            $this->SetTimerInterval('Update', 250);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    public function Refresh(): void
    {
        $this->runUpdate(true);
    }

    public function Update(): void
    {
        if ($this->GetTimerInterval('Update') !== self::UPDATE_INTERVAL) {
            $this->SetTimerInterval('Update', self::UPDATE_INTERVAL);
        }
        if ($this->runUpdate(false) === false) {
            $this->SetTimerInterval('Update', 250);
        }
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message === IM_CHANGESETTINGS && $SenderID === $this->ReadPropertyInteger('EnergyManagerInstance')) {
            $this->scheduleInputUpdate(self::INPUT_UPDATE_DELAY);
        } elseif ($Message === VM_UPDATE && ($Data[1] ?? false)) {
            $inputs = json_decode($this->GetBuffer('InputUpdates'), true) ?? [];
            if (isset($inputs[$SenderID])) {
                $this->scheduleInputUpdate($inputs[$SenderID]);
            }
        }
    }

    public function UpdateFromInput(): void
    {
        if ($this->GetTimerInterval('InputUpdate') > 0) {
            $this->Update();
        }
    }

    private function scheduleInputUpdate(int $delay): void
    {
        $lock = 'PVOptimierung.InputUpdate.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, self::INPUT_UPDATE_DELAY)) {
            return;
        }
        try {
            $pending = $this->GetTimerInterval('InputUpdate');
            if ($pending !== $delay && ($delay === 0 || $pending === 0 || $delay < $pending)) {
                $this->SetTimerInterval('InputUpdate', $delay);
            }
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    public function EvaluateForecast(bool $apply): string
    {
        $today = new DateTimeImmutable('today');
        $meters = $this->configuredForecastMeters($this->energy());
        $state = json_decode($this->ReadAttributeString('State'), true) ?? [];
        $context = $this->forecastCalibrationContext($meters, $today->getTimezone(), $state);
        $key = $context['key'];
        $result = ForecastVerification::compare($state, $meters, $key, $today, $context['efficiencyReference']);
        if ($result['factor'] === null) {
            return $result['message'] . "\nFür eine Korrektur braucht es mindestens drei vergleichbare Tage.";
        }
        $current = $this->storedForecastCalibration();
        $before = $this->forecastCorrection($current, $key);
        $message = sprintf('Bisheriger Faktor %.3f · Vorschlag %.3f anhand von %d Tagen.', $before, $result['factor'], $result['count']);
        if ($apply) {
            $lock = $this->updateLock();
            if (!IPS_SemaphoreEnter($lock, 5000)) {
                return 'Eine Aktualisierung läuft. Den Faktor danach erneut übernehmen.';
            }
            try {
                $this->saveForecastCalibration($this->forecastCalibrationResult($context, $today, $result, false));
            } finally {
                IPS_SemaphoreLeave($lock);
            }
            $this->SetTimerInterval('Update', 250);
            $message = sprintf('Faktor von %.3f auf %.3f geändert · %d Vergleichstage.', $before, $result['factor'], $result['count']);
        }
        return $message . "\n" . $result['message'];
    }

    public function ResetForecastCalibration(): void
    {
        $this->ResetForecastGroup(1);
    }

    public function ResetForecastGroup(int $group): string
    {
        $lock = $this->updateLock();
        if (!IPS_SemaphoreEnter($lock, 5000)) {
            throw new RuntimeException('Eine Aktualisierung läuft. Den Faktor danach erneut zurücksetzen.');
        }
        try {
            $sources = $this->forecastSources(new DateTimeZone(date_default_timezone_get()));
            if (!in_array($group, array_column($sources, 'group'), true)) {
                return 'Die gewählte Prognosegruppe ist nicht aktiv.';
            }
            $state = json_decode($this->ReadAttributeString('State'), true, 512, JSON_THROW_ON_ERROR);
            if ($group === 1) {
                unset($state['forecastJournal'], $state['forecastPush']);
            } else {
                unset($state['groupJournals'][$group], $state['groupTracking'][$group]['forecastPush']);
            }
            $state['forecastResetAt'][$group] = time();
            $this->WriteAttributeString('State', json_encode($state, JSON_THROW_ON_ERROR));
            $this->saveForecastCalibration([], $group);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
        $this->SetTimerInterval('Update', 250);
        return 'Gruppe ' . $group . ' zurückgesetzt. Die Korrektur beginnt nach drei neuen Vergleichstagen.';
    }

    public function TestSolarForecasts(): string
    {
        $lock = $this->updateLock();
        if (!IPS_SemaphoreEnter($lock, 5000)) {
            return 'Eine Aktualisierung läuft. Den Prognosetest danach erneut starten.';
        }
        try {
            $stored = $this->ReadAttributeString('State');
            $state = json_decode($stored, true) ?? [];
            $messages = $this->updateForecast($state, new DateTimeImmutable('today'), true, true);
            $updated = json_encode($state, JSON_THROW_ON_ERROR);
            if ($updated !== $stored) {
                $this->WriteAttributeString('State', $updated);
                $this->scheduleInputUpdate(self::INPUT_UPDATE_DELAY);
            }
            return $messages === [] ? 'Keine aktivierte Solarprognose gespeichert. Eine Tabellenzeile aktivieren und übernehmen.' : implode("\n", $messages);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    public function FindEnergyManagerDevices(): string
    {
        $energy = $this->energy();
        if (!$energy['available']) {
            return 'Eine Energie-Manager-Instanz auswählen und die Konfiguration speichern.';
        }
        $list = [];
        foreach ($energy['plants'] as $plant) {
            $list[] = ($plant['Name'] ?? 'PV-Anlage') . ' · Messvariable #' . (int) ($plant['VariableID'] ?? 0);
        }
        foreach ($energy['loads'] as $id => $load) {
            $list[] = $load['name'] . ' · Modusvariable #' . $id;
        }
        return $list === [] ? 'Keine PV-Anlagen oder Verbraucher zugeordnet.' : implode("\n", $list);
    }

    // null means the module was detached during this cycle. Only a busy lock needs a timer retry.
    private function runUpdate(bool $manual, ?bool $feedInControl = null, ?array $testCommand = null, ?array $goal = null): ?bool
    {
        $lock = $this->updateLock();
        if (!IPS_SemaphoreEnter($lock, $feedInControl === null && $testCommand === null && $goal === null ? 0 : 5000)) {
            return false;
        }
        $automationChanged = false;
        try {
            if ($feedInControl !== null && $feedInControl !== $this->ReadAttributeBoolean('FeedInControl')) {
                $this->WriteAttributeBoolean('FeedInControl', $feedInControl);
                $automationChanged = true;
                if ($this->ReadPropertyBoolean('ShowFeedInControl')) {
                    $this->setChanged('SetFeedInControl', $feedInControl);
                }
            }
            $this->scheduleInputUpdate(0);
            $stored = @$this->ReadAttributeString('State');
            if (!is_string($stored)) {
                return null;
            }
            $state = json_decode($stored, true) ?? [];
            unset($state['market']);
            $energy = $this->energy();
            if ($goal !== null) {
                $box = $this->selectedWallbox($energy);
                if (!$box || !$box['plugged'] || $goal['connection'] !== $this->chargeConnection($box)) {
                    return false;
                }
                $this->WriteAttributeString('ChargeTarget', json_encode($goal, JSON_THROW_ON_ERROR));
            }
            $today = new DateTimeImmutable('today');
            try {
                $market = ['rows' => $this->marketPrices($energy)];
            } catch (RuntimeException $error) {
                if (!is_string(@$this->ReadAttributeString('State'))) {
                    return null;
                }
                $market = ['error' => $error->getMessage()];
            }
            $this->updateExchangeRates($state, time(), $manual);
            if (!$this->publish($state, $today, $energy, $market, $manual, $testCommand, $automationChanged)) {
                return null;
            }
            $updated = json_encode($state, JSON_THROW_ON_ERROR);
            if ($updated !== $stored) {
                $this->WriteAttributeString('State', $updated);
            }
        } catch (Throwable $error) {
            // Never start a second series of instance calls after the interface has gone away.
            if (!is_string(@$this->ReadAttributeString('State'))) {
                return null;
            }
            $this->SetBuffer('FeedInTest', '');
            $this->SetTimerInterval('FeedInTestGuard', 0);
            if ($this->publishFeedIn(null, [], null, $automationChanged) !== null) {
                $this->writeWallboxPause(null, time());
            }
            throw $error;
        } finally {
            IPS_SemaphoreLeave($lock);
        }
        return true;
    }

    private function marketPrices(array $energy): array
    {
        if (!$energy['available']) {
            throw new RuntimeException('Unter «Datenquelle» eine Instanz auswählen.');
        }
        $market = $energy['market'];
        if ($market <= 0 || !IPS_VariableExists($market)) {
            throw new RuntimeException('Im Energie Manager unter Energiepreise die Marktdaten des Symcon-Strompreis-Moduls auswählen.');
        }
        if (IPS_GetParent($market) === $this->InstanceID) {
            throw new RuntimeException('Im Energie Manager sind die Bezugspreise der PV-Einspeiseoptimierung ausgewählt. Dort die Marktdaten des Symcon-Strompreis-Moduls auswählen.');
        }
        return EnergyManager::prices($market);
    }

    private function updateExchangeRates(array &$state, int $now, bool $manual): void
    {
        if ($this->ReadPropertyString('Currency') === 'EUR') {
            return;
        }
        $previous = $state['exchange'] ?? [];
        $delay = $manual ? 60 : (!empty($previous['error']) ? 900 : 21600);
        if ($now - ($previous['attempt'] ?? 0) < $delay) {
            return;
        }
        $state['exchange']['attempt'] = $now;
        try {
            $incoming = Providers::exchangeRates(Providers::get(self::ECB_RATES));
            if ($incoming['day'] > $now || $incoming['day'] < ($previous['day'] ?? 0)) {
                throw new RuntimeException('Die EZB-Antwort enthält ein unerwartetes Kursdatum.');
            }
            $state['exchange'] = $incoming + ['attempt' => $now];
        } catch (RuntimeException $error) {
            $state['exchange']['error'] = $error->getMessage();
        }
    }

    private function exchangeRate(array $exchange, string $currency, int $now): ?float
    {
        if ($currency === 'EUR') {
            return 1.0;
        }
        $day = $exchange['day'] ?? 0;
        $rate = $exchange['rates'][$currency] ?? null;
        return $day <= $now && $now - $day <= 7 * 86400 && is_numeric($rate) && is_finite((float) $rate) && $rate > 0
            ? (float) $rate : null;
    }

    private function exchangeMessage(array $exchange, string $currency): string
    {
        $message = 'Kein aktueller EZB-Referenzkurs für ' . $currency . ' verfügbar.';
        return isset($exchange['error']) ? $message . ' ' . $exchange['error'] : $message;
    }

    private function energy(): array
    {
        return EnergyManager::read(
            $this->ReadPropertyInteger('EnergyManagerInstance'),
            $this->ReadPropertyInteger('WallboxSelection'),
            $this->ReadPropertyInteger('ExternalVehicleSoC')
        );
    }

    private function batteryHistory(array $batteries, array $series): ?array
    {
        if ($batteries === []) {
            return null;
        }
        $count = count($batteries);
        $powerReadings = array_column($batteries, 'power', 'powerVariable');
        $history = [
            'count' => $count,
            'power' => in_array(null, $powerReadings, true) ? null : array_sum($powerReadings),
            'level' => null,
            'samples' => [],
        ];
        $weights = $levels = $validSeries = [];
        foreach ($batteries as $battery) {
            $id = $battery['levelVariable'];
            $capacity = $count === 1 ? 1.0 : $battery['capacity'];
            if ($id <= 0 || !is_finite($capacity) || $capacity <= 0) {
                return $history;
            }
            $weights[$id] = ($weights[$id] ?? 0.0) + $capacity;
            $levels[$id] = $battery['soc'];
            $validSeries[$id] = array_filter($series[$id] ?? [], static fn(float $value): bool => $value >= 0 && $value <= 100);
        }
        $capacity = array_sum($weights);
        foreach ($weights as &$weight) {
            $weight /= $capacity;
        }
        unset($weight);
        if (!in_array(null, $levels, true)) {
            $history['level'] = array_sum(array_map(static fn(int $id): float => $levels[$id] * $weights[$id], array_keys($levels)));
        }
        $history['samples'] = ArchiveHistory::points($weights, $validSeries);
        return $history;
    }

    private function forecastRows(): array
    {
        $legacy = $this->ReadPropertyBoolean('ForecastAutoCalibration');
        return array_map(static fn(array $row): array => $row + ['AutoCalibration' => $legacy],
            ForecastSources::groupRows(ForecastSources::rows($this->ReadPropertyString('SolarForecasts'))));
    }

    private function forecastSources(DateTimeZone $zone): array
    {
        $sources = [];
        $limits = [];
        $location = ForecastSources::symconLocation();
        foreach ($this->forecastRows() as $row) {
            $source = ForecastSources::fromRow($row, $zone, $location);
            if (!$source['enabled']) {
                continue;
            }
            $account = $source['account'];
            $limits[$account] = min($limits[$account] ?? $source['limit'], $source['limit']);
            $sources[] = $source;
        }
        $sizes = array_count_values(array_column($sources, 'account'));
        foreach ($sources as &$source) {
            $source['accountSize'] = $sizes[$source['account']];
            $source['limit'] = $limits[$source['account']] ?? $source['limit'];
        }
        return $sources;
    }

    private function updateForecast(array &$state, DateTimeImmutable $today, bool $manual, bool $test = false): array
    {
        $sources = $this->forecastSources($today->getTimezone());
        $now = time();
        if (isset($state['forecastSources'])) {
            $state['forecastSources'] = array_filter($state['forecastSources'], static fn(array $cache): bool =>
                $now - max($cache['attempt'] ?? 0, $cache['updated'] ?? 0) < 7 * 86400);
        }
        if (isset($state['quota'])) {
            $state['quota'] = array_filter($state['quota'], static fn(array $usage): bool => $now - ($usage['attempt'] ?? 0) < 2 * 86400);
        }
        $attempts = array_column($state['forecastSources'] ?? [], 'attempt', 'key');
        usort($sources, static fn(array $a, array $b): int => ($attempts[$a['key']] ?? 0) <=> ($attempts[$b['key']] ?? 0));
        $messages = [];
        $fetched = false;
        $groupSizes = array_count_values(array_column($sources, 'group'));
        foreach ($sources as $source) {
            $key = $source['key'];
            $state['forecastSources'][$key] ??= ['key' => $key];
            $cache = &$state['forecastSources'][$key];
            [$attempted, $message] = $this->updateForecastProvider(
                $state, $cache, $today->getTimezone(), $source, $manual, $test, $test || !$fetched,
                $groupSizes[$source['group']] === 1
            );
            $fetched = $fetched || $attempted;
            $messages[] = $source['label'] . ' · ' . $message;
            unset($cache);
        }
        return $messages;
    }

    private function updateForecastProvider(
        array &$state, array &$cache, DateTimeZone $zone, array $source, bool $manual, bool $test, bool $allowed, bool $soleSource = false
    ): array
    {
        $issue = ForecastSources::credentialIssue($source);
        if ($issue !== '') {
            $cache['error'] = $issue;
            return [false, $issue];
        }
        $now = time();
        $daylight = null;
        if (!$test && $source['daylight']) {
            $localTime = (new DateTimeImmutable('@' . $now))->setTimezone($zone);
            $daylight = ForecastSources::daylightWindow($localTime, ForecastSources::symconLocation(true));
            if ($daylight === null || $now < $daylight['start'] || $now >= $daylight['end']) {
                return [false, 'Abruf nur bei Tageslicht gemäss Symcon-Standort.'];
            }
        } elseif (!$test && !$manual) {
            if ($source['schedule'] === null) {
                return [false, 'Abrufzeit im Format HH:MM eintragen.'];
            }
            $localTime = (new DateTimeImmutable('@' . $now))->setTimezone($zone);
            if (!ForecastSources::inWindow($source['schedule'], $localTime)) {
                return [false, 'Ausserhalb des Abruffensters.'];
            }
        }
        $day = gmdate('Y-m-d', $now);
        $usage = &$state['quota'][$source['account']];
        if (($usage['day'] ?? null) !== $day) {
            $usage = ['day' => $day, 'count' => 0, 'attempt' => $usage['attempt'] ?? 0];
        }
        $delay = match (true) {
            $daylight !== null => ForecastSources::intervalSeconds($source, $daylight),
            $manual && !$source['hourly'] => 60,
            $source['schedule'] === null => 3600,
            default => ForecastSources::intervalSeconds($source),
        };
        $attempt = $cache['attempt'] ?? $cache['updated'] ?? 0;
        if ($usage['count'] >= $source['limit'] || (!$test && $now - $attempt < $delay) || !$allowed) {
            $message = $usage['count'] >= $source['limit'] ? 'Tageslimit erreicht.' : 'Abruf wartet auf das nächste Intervall.';
            if (!empty($cache['error'])) {
                $message .= ' Letzter Abruf · ' . $cache['error'];
            } elseif (isset($cache['updated'])) {
                $message .= ' Letzter Abruf erfolgreich am ' . (new DateTimeImmutable('@' . $cache['updated']))->setTimezone($zone)->format('d.m. H:i') . '.';
            }
            return [false, $message];
        }
        $usage['count']++;
        $usage['attempt'] = $now;
        $cache['attempt'] = $now;
        // Reserve the request before I/O so an interrupted call still counts.
        $this->WriteAttributeString('State', json_encode($state, JSON_THROW_ON_ERROR));
        try {
            if ($source['provider'] === 'meteoblue') {
                $package = $source['hourly'] ? 'pvpro-1h,pvpro-day' : 'pvpro-day';
                $parameters = $source['parameters'] + ['apikey' => $source['token']];
                $applied = null;
                if ($soleSource && $source['autoCalibration']) {
                    $meters = $this->configuredForecastMeters($this->energy());
                    $context = $this->forecastCalibrationContext($meters, $zone, $state, $source['group']);
                    $calibration = $this->reviewForecastCalibration(
                        $this->storedForecastCalibration($source['group']), $state, $meters, $context, new DateTimeImmutable('today', $zone)
                    );
                    $applied = $this->meteoblueCalibration($calibration, $context['key'], $parameters['power_efficiency']);
                    if ($applied !== null) {
                        $parameters['power_efficiency'] = $applied['efficiency'];
                    }
                }
                if ($source['hourly']) {
                    $parameters += ['tz' => $zone->getName(), 'timeformat' => 'iso8601'];
                }
                $body = Providers::get('https://my.meteoblue.com/packages/' . $package . '?'
                    . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986));
                $rows = Providers::meteoblue($body, $zone, $source['field'], $source['unit']);
                if ((float) ($cache['meteoblueCalibration']['ratio'] ?? 1.0) !== ($applied['ratio'] ?? 1.0)) {
                    unset($cache['hours'], $cache['hoursUpdated']);
                }
                $cache['meteoblueCalibration'] = $applied;
                $efficiency = $parameters['power_efficiency'];
                $cache['rows'] = array_map(static fn(array $row): array => $row + ['efficiency' => $efficiency], $rows);
                $cache['updated'] = $now;
                if ($source['hourly']) {
                    $this->cacheMeteoblueHours($cache, Providers::meteoblueHourly($body, $zone), $zone, $now);
                } else {
                    unset($cache['hours'], $cache['hoursUpdated']);
                }
            } else {
                $url = 'https://api.solcast.com.au/rooftop_sites/' . rawurlencode($source['site']) . '/forecasts?format=json&hours=72';
                $rows = Providers::solcast(Providers::get($url, ['Authorization: Bearer ' . $source['token']]));
                $cache['rows'] = $this->mergeSolcastRows($cache, $rows, $zone, $now);
            }
            $cache['updated'] = $now;
            $cache['error'] = '';
            $count = count($cache['rows']) + count($cache['hours'] ?? []);
            return [true, $count === 1 ? 'API-Schlüssel akzeptiert · 1 Prognosewert empfangen.'
                : 'API-Schlüssel akzeptiert · ' . $count . ' Prognosewerte empfangen.'];
        } catch (RuntimeException $error) {
            $cache['error'] = match ($error->getCode()) {
                401 => 'API-Schlüssel abgelehnt (HTTP 401).',
                403 => 'Zugriff verweigert (HTTP 403). API-Schlüssel und Berechtigung für den Dienst prüfen.',
                429 => 'Der Anbieter meldet zu viele Anfragen (HTTP 429).',
                default => $error->getMessage(),
            };
            return [true, $cache['error']];
        }
    }

    private function mergeSolcastRows(array $cache, array $rows, DateTimeZone $zone, int $now): array
    {
        if ($now - ($cache['updated'] ?? 0) > 36 * 3600) {
            return $rows;
        }
        // Each new forecast supersedes matching slots. Retain earlier slots
        // and previously supplied half hours missing from this day's response.
        $today = (new DateTimeImmutable('@' . $now))->setTimezone($zone)->setTime(0, 0);
        $start = $today->getTimestamp();
        $end = $today->modify('+1 day')->getTimestamp();
        $byStart = array_column($rows, null, 'start');
        foreach ($cache['rows'] ?? [] as $row) {
            if ($row['start'] >= $start && $row['start'] < $end) {
                $byStart[$row['start']] ??= $row;
            }
        }
        ksort($byStart);
        return array_values($byStart);
    }

    private function cacheMeteoblueHours(array &$cache, array $rows, DateTimeZone $zone, int $now): void
    {
        $today = (new DateTimeImmutable('@' . $now))->setTimezone($zone)->setTime(0, 0);
        if ($now - ($cache['hoursUpdated'] ?? 0) <= 36 * 3600) {
            // New forecasts take precedence. Keep the current hour if the response starts later.
            $byStart = array_column($rows, null, 'start');
            foreach ($cache['hours'] ?? [] as $row) {
                if ($row['end'] > $today->getTimestamp() && $row['start'] <= $now) {
                    $byStart[$row['start']] ??= $row;
                }
            }
            ksort($byStart);
            $rows = array_values($byStart);
        }
        $cache['hours'] = $rows;
        $cache['hoursUpdated'] = $now;
    }

    private function publish(
        array &$state, DateTimeImmutable $today, array $energy, array $market, bool $manual = false,
        ?array $testCommand = null, bool &$automationChanged = false
    ): bool
    {
        $now = time();
        $currency = $this->ReadPropertyString('Currency');
        $exchange = $state['exchange'] ?? [];
        $rate = $this->exchangeRate($exchange, $currency, $now);
        $price = null;
        $compensation = null;
        $purchasePrice = null;
        $purchasePrices = [];
        $graphPrices = [];
        $hkn = $currency === 'CHF' ? max(0.0, $this->ReadPropertyFloat('PriceHknRappen')) / 100 : 0.0;
        $priceFactor = $this->ReadPropertyFloat('PriceFactor') / 100;
        $priceFee = $this->ReadPropertyFloat('PriceFee');
        $floorAtZero = $this->ReadPropertyBoolean('FloorCompensationAtZero');
        $purchaseEnabled = $this->dynamicPurchaseTariff();
        $purchaseAdder = $this->purchasePriceProperty('PurchasePriceAdder');
        foreach ($market['rows'] ?? [] as $row) {
            $base = $rate !== null ? $row['value'] / 1000 * $rate * $priceFactor - $priceFee : null;
            $converted = $base === null ? null : $base + $hkn;
            if ($converted !== null && !is_finite($converted)) {
                $converted = null;
            }
            if ($floorAtZero && $converted !== null) {
                $converted = max(0.0, $converted);
            }
            $purchase = $purchaseEnabled && $rate !== null && is_finite($purchaseAdder)
                ? $row['value'] / 1000 * $rate + $purchaseAdder : null;
            if ($row['start'] <= $now && $now < $row['end']) {
                $price = $row['value'];
                $compensation = $converted;
                $purchasePrice = $purchase;
            }
            if ($purchase !== null && $row['end'] > $now) {
                $purchasePrices[] = ['start' => $row['start'], 'end' => $row['end'], 'price' => round($purchase * 100, 4)];
            }
            $interval = ['start' => $row['start'], 'end' => $row['end']];
            if ($row['end'] > $now - 7200) {
                $graphPrices[] = $interval + ['value' => $converted];
            }
        }
        $test = $this->feedInTest($compensation, $energy, $testCommand);
        $testing = isset($test['until']);
        $status = $this->publishFeedIn($compensation, $energy, $testing ? $test['limit'] : null, $automationChanged);
        // A later error may withdraw the limit, but must not log the same switch twice.
        $automationChanged = false;
        if ($status === null) {
            return false;
        }
        $this->updateForecast($state, $today, $manual);
        $limit = $this->GetValue('MaximumFeedIn');
        $pvApplied = $this->GetValue('MaximumFeedInActive');
        $purchaseTariff = $purchaseEnabled
            ? ($purchasePrice === null ? null : ['total' => $purchasePrice, 'period' => 'Spotpreis', 'split' => false])
            : $this->fixedPurchaseTariffAt($now, $today->getTimezone());

        $plants = $this->productionMeters($energy);
        $this->syncInputSubscriptions($energy, $plants);
        $meters = $this->forecastMeters($plants);
        $groups = [];
        $sources = $this->forecastSources($today->getTimezone());
        $schedule = $this->forecastSchedule($state, (new DateTimeImmutable('@' . $now))->setTimezone($today->getTimezone()), $sources);
        foreach ($sources as $source) {
            $groups[$source['group']][] = $source;
        }
        $views = $summaries = [];
        foreach (($groups ?: [1 => []]) as $group => $sources) {
            $view = $this->calibratedGroup($state, $meters, $today, $now, $group, $sources);
            $views[$group] = $view;
            $summaries[] = $view['summary'] + ['requests' => $schedule['requests'][$group] ?? []];
        }
        $forecast = $this->combineForecasts($views);
        $mixedForecast = $forecast['mixed'];
        $hourlyForecast = $forecast['hourly'];
        $tomorrow = $mixedForecast[1]['value'];
        $forecastLabel = $forecast['label'];
        $appliedCalibration = $forecast['applied'];
        $power = $this->measure($plants);
        $wallbox = $this->selectedWallbox($energy);
        $historyIds = $this->historyIds($energy, $wallbox);
        $archiveID = ArchiveHistory::instance();
        $archiveCache = json_decode($this->GetBuffer('ArchiveCharts'), true) ?? [];
        $archive = $archiveCache['history'] ?? [];
        $series = ArchiveHistory::read($archiveID, $historyIds, $now, $archive);
        $midnight = $today->setTime(0, 0);
        $pvDaylight = ForecastSources::daylightWindow($today, ForecastSources::symconLocation(true));
        $production = $archiveCache['production'] ?? [];
        $measured = ArchiveHistory::production($archiveID, $meters, $midnight->getTimestamp(), $now, $production);
        $newCache = ['history' => $archive, 'production' => $production];
        if ($newCache !== $archiveCache) {
            $this->SetBuffer('ArchiveCharts', json_encode($newCache, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
        }
        unset($state['samples'], $state['plantSamples'], $state['measurement'], $state['batteryHistory'], $state['gridHistory']);
        $batteryHistory = $this->batteryHistory($energy['batteries'], $series);
        $gridSamples = ArchiveHistory::points($energy['gridMeters'], $series);
        // Archive access can outlive the instance during a module reload.
        $storedJournal = @$this->ReadAttributeString('ControlJournal');
        if (!is_string($storedJournal)) {
            return false;
        }
        $journal = new ControlJournal(json_decode($storedJournal, true) ?? [], $now);
        if (!isset($state['notificationState'])) {
            // Establish a baseline before the first control cycle after an update.
            $state['notificationState'] = [
                'pv' => false,
                'paused' => $this->GetValue('WallboxChargePause') === true,
                'initial' => true,
            ];
        }
        $journalContext = ['currency' => $currency, 'price' => $compensation, 'import' => $energy['import'], 'export' => $energy['export']];
        foreach ($views as $group => $view) {
            if ($group === 1) {
                $tracking =& $state;
            } else {
                $state['groupTracking'][$group] ??= [];
                $tracking =& $state['groupTracking'][$group];
            }
            if (array_column($view['mixed'], 'value') !== [null, null, null]) {
                $this->journalForecastCorrection($tracking, $journal, $view['applied'], $view, $view['comparison'], $now);
            }
            $this->notifyForecastCorrection($tracking, $now);
            unset($tracking);
        }
        $loadStatuses = [];
        foreach ($energy['loads'] as $load) {
            if (($load['power'] ?? 0) > 50) {
                $loadStatuses[] = $load['name'] . ' · ' . number_format($load['power'] / 1000, 2, ',', '') . ' kW';
            }
        }
        $negativeWindows = $wallbox !== null || $pvApplied
            ? VehicleChargingHistory::negativeWindows($graphPrices, $hourlyForecast, $now) : [];
        if ($wallbox !== null) {
            $wallbox['surplus'] = $energy['export'] ?? null;
        }
        $wallboxView = $wallbox === null ? null : $this->wallboxView(
            $wallbox, $archiveID, $series, $graphPrices, $negativeWindows, $now
        );
        [$wallboxPause, $wallboxStatus] = $this->updateWallboxPause(
            $energy, $wallbox, $wallboxView, $hourlyForecast, $power, $compensation, $now, $journal, $journalContext
        );
        // A requested restriction can distort the forecast comparison.
        if ($pvApplied) {
            $state['forecastCurtailment'][$today->format('Y-m-d')] = true;
        }
        $oldestForecast = $today->modify('-14 days')->format('Y-m-d');
        foreach (['forecastJournal', 'forecastCurtailment'] as $key) {
            $state[$key] = array_filter($state[$key] ?? [], static fn(string $date): bool => $date >= $oldestForecast, ARRAY_FILTER_USE_KEY);
        }
        foreach ($state['groupJournals'] ?? [] as $number => $entries) {
            $state['groupJournals'][$number] = array_filter($entries, static fn(string $date): bool => $date >= $oldestForecast, ARRAY_FILTER_USE_KEY);
        }
        $plantReadings = [];
        $balance = $this->solarBalance($today, $now, $pvDaylight, $forecast, $summaries, $groups, $measured['total'], $journal);
        $this->updateControlJournal($journal, $storedJournal);
        if ($balance !== null) {
            // The update lock serializes timer and input events. Mark before dispatch, even on push failure.
            $this->WriteAttributeString('SolarBalanceDate', $today->format('Y-m-d'));
            $this->pushChange('SolarBalance', $balance['title'], $balance['message']);
        }
        $currentNegativeWindow = $negativeWindows[0] ?? null;
        $pvCurtailmentUntil = $pvApplied
            && $currentNegativeWindow !== null && $currentNegativeWindow['start'] <= $now
            ? $currentNegativeWindow['end'] : null;
        foreach ($plants as $plant) {
            $plantReadings[] = [
                'name' => $plant['name'],
                'power' => $plant['reading'],
            ];
        }

        foreach (self::FORECAST_DAYS as $offset => [, $ident]) {
            $this->setChanged($ident, $mixedForecast[$offset]['value'] ?? 0.0);
        }
        $this->publishPurchasePrices($purchaseEnabled, $purchasePrices);
        $this->updateTile([
            'now' => $now,
            'zone' => $today->getTimezone()->getName(),
            'currency' => $currency,
            'market' => $price,
            'compensation' => $compensation,
            'hknSurcharge' => $hkn,
            'power' => $power,
            'plants' => $plantReadings,
            'todayForecast' => $mixedForecast[0]['value'],
            'tomorrow' => $tomorrow,
            'status' => $status,
            'feedInControl' => $this->ReadAttributeBoolean('FeedInControl'),
            'feedInActive' => $pvApplied,
            'feedInTest' => $test,
            'feedInLimit' => $limit,
            'pvCurtailmentUntil' => $pvCurtailmentUntil,
            'wallboxControl' => $this->ReadAttributeBoolean('WallboxControl'),
            'hasWallbox' => ($energy['configuredWallboxes'] ?? 0) > 0,
            'wallboxStatus' => $wallboxStatus,
            'wallbox' => $wallboxView,
            'wallboxPause' => $wallboxPause,
            'integration' => $this->ReadPropertyInteger('EnergyManagerInstance') > 0 ? [
                'import' => $energy['import'],
                'export' => $energy['export'],
                'housePowerKW' => EnergyPlan::housePowerKW($energy, $power, $batteryHistory),
                'samples' => $gridSamples,
                'purchase' => $purchaseTariff,
                'status' => $loadStatuses,
            ] : null,
            'measuredSolar' => [
                'today' => [
                    'start' => $midnight->getTimestamp(),
                    'end' => $midnight->modify('+1 day')->getTimestamp(),
                    'value' => $measured['total'],
                    'startedAt' => $measured['startedAt'],
                ],
                'hours' => $measured['hours'],
                'power' => $measured['power'],
                'daylight' => $pvDaylight,
            ],
            'batteryHistory' => $batteryHistory,
            'forecastLabel' => $forecastLabel, 'forecastGroups' => $summaries,
            'nextForecast' => $schedule['next'],
            'forecastCorrection' => $appliedCalibration,
            'forecastChart' => $forecast['hasSources'] ? ['rows' => $mixedForecast, 'hours' => $hourlyForecast] : null,
            'prices' => $graphPrices,
            'priceChartEnd' => $graphPrices === [] ? null : max(array_column($graphPrices, 'end')),
            'controlJournal' => $journal->entries(),
            'marketError' => $market['error'] ?? ($rate !== null ? '' : $this->exchangeMessage($exchange, $currency)),
            'forecastError' => $forecast['error'] ?? '',
        ]);
        $this->notifyControlChanges($state, $now, $pvApplied, $limit, $wallboxPause, [
                'Preisdaten' => $this->ReadPropertyInteger('EnergyManagerInstance') > 0 ? $compensation === null : null,
                'Solarprognose' => $forecast['hasSources'] ? $mixedForecast[0]['value'] === null : null,
            ], $testing);
        return true;
    }

    private function publishPurchasePrices(bool $enabled, array $prices): void
    {
        $ident = 'PurchaseMarketData';
        $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        if ($id === false && $enabled) {
            $this->RegisterVariableString($ident, 'Bezugspreise für Energie Manager', [], 110);
            $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        }
        if ($id <= 0 || !IPS_VariableExists($id) || IPS_GetVariable($id)['VariableType'] !== 3) {
            return;
        }
        $data = json_encode($prices, JSON_THROW_ON_ERROR);
        if ($data !== $this->GetValue($ident)) {
            $this->setChanged($ident, $data);
        }
    }

    private function journalForecastCorrection(
        array &$state, ControlJournal $journal, ?array $correction, array $forecast, array $comparison, int $now
    ): void {
        $previous = $state['appliedForecastCorrection'] ?? null;
        if ($previous == $correction) {
            return;
        }
        $state['appliedForecastCorrection'] = $correction;
        $percent = $correction['percent'] ?? 0;
        $change = $correction === null ? 'Korrektur zurückgesetzt'
            : 'Prognosekorrektur ' . ($percent > 0 ? '+' : '') . number_format($percent, 1, ',', '') . ' %';
        $efficiency = $forecast['meteoblueUsed'];
        $method = match (true) {
            $efficiency !== null => 'Meteoblue-Wirkungsgrad ' . number_format($efficiency, 3, ',', ''),
            $correction === null => 'Aktuelle Prognose verwendet wieder die Grundeinstellung',
            default => 'Korrektur der zusammengefassten Prognose',
        };
        $details = $method;
        if ($efficiency !== null) {
            $oldEfficiency = isset($previous['efficiency']) ? $previous['efficiency'] / 100 : $forecast['meteoblueBase'];
            if ($oldEfficiency !== null && abs($oldEfficiency - $efficiency) >= 0.0005) {
                $details = 'Meteoblue-Wirkungsgrad ' . number_format($oldEfficiency, 3, ',', '')
                    . ' → ' . number_format($efficiency, 3, ',', '');
            }
        }
        if ($correction !== null && isset($comparison['count'], $comparison['predicted'], $comparison['measured'])) {
            $details .= sprintf(' · %d Vergleichstage · Prognose %s kWh · gemessen %s kWh', $comparison['count'],
                number_format($comparison['predicted'], 1, ',', ''), number_format($comparison['measured'], 1, ',', ''));
        }
        $group = $forecast['group'];
        $journal->command('forecast-correction-' . $group, ['kind' => 'forecast', 'device' => 'Solarprognose · Gruppe ' . $group,
            'action' => $change, 'reason' => $details], [], true, false);
        $oldPercent = (float) ($previous['percent'] ?? 0);
        $newPercent = (float) ($correction['percent'] ?? 0);
        $targets = $this->pushTargets('Enabled');
        if ($targets !== []
            && ($oldPercent !== $newPercent || ($newPercent !== 0.0 && ($previous['efficiency'] ?? null) != ($correction['efficiency'] ?? null)))) {
            $state['forecastPush'] = [
                'text' => 'Gruppe ' . $group . ' · ' . $change . ' · ' . $method,
                'expires' => $now + 86400,
                'attempts' => array_fill_keys($targets, 0),
            ];
        }
    }

    private function recordUserEvent(array &$tile, string $key, string $kind, string $device, string $action, string $reason, bool $onlyChanged = false): void
    {
        $storedJournal = @$this->ReadAttributeString('ControlJournal');
        if (!is_string($storedJournal)) {
            return;
        }
        $journal = new ControlJournal(json_decode($storedJournal, true) ?? [], time());
        if ($journal->note($key, compact('kind', 'device', 'action', 'reason'), $onlyChanged)) {
            $this->WriteAttributeString('ControlJournal', json_encode($journal->data(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
            $tile['controlJournal'] = $journal->entries();
        }
    }

    private function updateControlJournal(ControlJournal $journal, string $stored): void
    {
        $active = [];
        if ($this->GetValue('WallboxChargePause') === true) {
            $active['wallbox-pause'] = [];
        }
        $journal->update($active, static function (int $id): mixed {
            try {
                return IPS_VariableExists($id) ? GetValue($id) : null;
            } catch (Throwable) {
                return null;
            }
        });
        $updated = json_encode($journal->data(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        if ($updated !== $stored) {
            $this->WriteAttributeString('ControlJournal', $updated);
        }
    }

    private function forecastSchedule(array $state, DateTimeImmutable $now, ?array $sources = null): array
    {
        $sources ??= $this->forecastSources($now->getTimezone());
        $days = array_map(static fn(int $offset): DateTimeImmutable => $now->setTime(0, 0)->modify($offset . ' days'), [-1, 0, 1, 2]);
        $format = static fn(int $time, string $format): string => (new DateTimeImmutable('@' . $time))->setTimezone($now->getTimezone())->format($format);
        $lines = [];
        $daylight = [];
        if (array_filter($sources, static fn(array $source): bool => $source['daylight']) !== []) {
            $location = ForecastSources::symconLocation(true);
            if ($location === null) {
                $lines[] = 'Für den Tageslichtabruf Koordinaten unter Kern-Instanzen → Standort hinterlegen.';
            } else {
                $daylight = array_map(static fn(DateTimeImmutable $day): ?array => ForecastSources::daylightWindow($day, $location), array_slice($days, 1));
                $lines[] = $daylight[0] === null ? 'Kein Tageslichtfenster heute' : 'Sonne heute '
                    . $format($daylight[0]['start'], 'H:i') . '–' . $format($daylight[0]['end'], 'H:i');
            }
        }
        $next = null;
        $requests = [];
        foreach ($sources as $source) {
            $group = $source['group'];
            $index = count($requests[$group] ?? []);
            $requests[$group][] = [
                'provider' => ForecastSources::PROVIDERS[$source['provider']] ?? $source['label'],
                'time' => null,
            ];
            if (ForecastSources::credentialIssue($source) !== '' || (!$source['daylight'] && $source['schedule'] === null)) {
                continue;
            }
            $windows = $source['daylight'] ? $daylight : array_map(static function (DateTimeImmutable $day) use ($source): array {
                ['from' => $from, 'until' => $until] = $source['schedule'];
                if ($from === $until) {
                    return ['start' => $day->getTimestamp(), 'end' => $day->modify('+1 day')->getTimestamp()];
                }
                $endDay = $until < $from ? $day->modify('+1 day') : $day;
                return [
                    'start' => $day->setTime(intdiv($from, 60), $from % 60)->getTimestamp(),
                    'end' => $endDay->setTime(intdiv($until, 60), $until % 60)->getTimestamp(),
                ];
            }, $days);
            $cache = $state['forecastSources'][$source['key']] ?? [];
            $attempt = $cache['attempt'] ?? $cache['updated'] ?? 0;
            $quota = $state['quota'][$source['account']] ?? [];
            $caption = $source['label'] . ' · ' . ($source['interval'] > 0 ? 'alle ' . $source['interval'] . ' min' : 'nach Tageslimit verteilt');
            foreach (array_filter($windows) as $window) {
                $delay = ForecastSources::intervalSeconds($source, $source['daylight'] ? $window : null);
                $candidate = max($window['start'], $now->getTimestamp(), $attempt + $delay);
                if (($quota['day'] ?? '') === gmdate('Y-m-d', $candidate) && ($quota['count'] ?? 0) >= $source['limit']) {
                    $candidate = intdiv($candidate, 86400) * 86400 + 86400;
                }
                if ($candidate < $window['end']) {
                    $requests[$group][$index]['time'] = $candidate;
                    $next = min($next ?? $candidate, $candidate);
                    $caption .= ' · Nächster Abruf ' . $format($candidate, 'd.m. H:i');
                    break;
                }
            }
            $lines[] = $caption;
        }
        return ['next' => $next, 'lines' => $lines, 'requests' => $requests];
    }

    private function combineForecasts(array $views): array
    {
        if (count($views) === 1) {
            return reset($views);
        }
        $combined = ['hasSources' => true, 'label' => 'Mittelwert vollständiger Gruppen', 'applied' => null,
            'error' => implode(' · ', array_filter(array_column($views, 'error')))];
        foreach (['mixed', 'hourly'] as $period) {
            $slots = [];
            foreach ($views as $view) {
                foreach ($view[$period] as $row) {
                    $start = $row['start'];
                    $slots[$start] ??= ['start' => $start, 'end' => $row['end'], 'values' => []];
                    if ($row['value'] !== null) {
                        $slots[$start]['values'][] = $row['value'];
                    }
                }
            }
            $combined[$period] = [];
            foreach ($slots as $slot) {
                $values = $slot['values'];
                $combined[$period][] = ['start' => $slot['start'], 'end' => $slot['end'],
                    'value' => $values === [] ? null : array_sum($values) / count($values)];
            }
        }
        return $combined;
    }

    private function calibratedGroup(array &$state, array $meters, DateTimeImmutable $today, int $now, int $group, array $sources): array
    {
        $forecast = $this->forecastView($state, $today, $now, $sources);
        $mixedForecast = $forecast['mixed'];
        $hourlyForecast = $forecast['hourly'];
        $tomorrow = $mixedForecast[1]['value'];
        if ($group === 1) {
            $daysJournal =& $state['forecastJournal'];
        } else {
            $daysJournal =& $state['groupJournals'][$group];
        }
        $daysJournal ??= [];
        $calibrationContext = $this->forecastCalibrationContext($meters, $today->getTimezone(), $state, $group);
        $calibrationKey = $calibrationContext['key'];
        // Old forecasts remain visible but must never seed a new learning period.
        $reset = $state['forecastResetAt'][$group] ?? null;
        if ($reset !== null && !array_filter($sources, static fn(array $source): bool =>
            ($state['forecastSources'][$source['key']]['updated'] ?? 0) <= $reset)) {
            unset($state['forecastResetAt'][$group]);
        }
        if ($tomorrow !== null && !isset($state['forecastResetAt'][$group])) {
            $date = $today->modify('+1 day')->format('Y-m-d');
            $efficiency = $mixedForecast[1]['efficiency'] ?? null;
            $base = $forecast['meteoblueBase'];
            $ratio = $efficiency > 0 && $base > 0 ? $efficiency / $base : 1.0;
            $daysJournal[$date] = ['key' => $calibrationKey, 'value' => $tomorrow / $ratio];
            $reference = $calibrationContext['efficiencyReference'];
            if ($reference !== null) {
                $daysJournal[$date] += ['referenceKey' => $reference['key'], 'baseEfficiency' => $reference['base']];
            }
            if ($forecast['partialCalibration']) {
                $daysJournal[$date]['adjustable'] = $forecast['adjustableDays'][1];
            }
        }
        $calibration = $this->storedForecastCalibration($group);
        if ($forecast['calibrationEnabled']) {
            $calibration = $this->reviewForecastCalibration($calibration, $state, $meters, $calibrationContext, $today);
        }
        $correction = $forecast['calibrationEnabled'] ? $this->forecastCorrection($calibration, $calibrationKey) : 1.0;
        if (!$forecast['directCorrection'] && $correction !== 1.0) {
            $mixedForecast = $this->correctForecast($mixedForecast, $correction, $forecast['adjustableDays']);
            $hourlyForecast = $this->correctForecast($hourlyForecast, $correction, $forecast['adjustableHours']);
        }
        // At the day boundary the cached Meteoblue response still uses the
        // previous efficiency. Scale only the view, never the cache or journal.
        if ($forecast['directCorrection'] && $forecast['meteoblueUsed'] !== null) {
            $base = $forecast['meteoblueBase'];
            $target = $forecast['calibrationEnabled']
                ? $this->meteoblueCalibration($calibration, $calibrationKey, $base) : null;
            $efficiency = $target['efficiency'] ?? $base;
            $cached = $forecast['meteoblueUsed'];
            foreach ($mixedForecast as $index => $row) {
                $used = $row['efficiency'] ?? $cached;
                if ($row['value'] !== null && $used > 0 && $used != $efficiency) {
                    $mixedForecast[$index]['value'] *= $efficiency / $used;
                    $mixedForecast[$index]['efficiency'] = $efficiency;
                }
            }
            if ($cached > 0 && $cached != $efficiency) {
                $hourlyForecast = $this->correctForecast($hourlyForecast, $efficiency / $cached);
            }
            $forecast['meteoblueUsed'] = $efficiency;
            $forecast['meteoblueCalibration'] = $target;
        }
        $requestCalibration = $forecast['meteoblueCalibration'];
        $appliedCalibration = $requestCalibration === null ? null : [
            'percent' => round(($requestCalibration['ratio'] - 1) * 100, 1),
            'automatic' => $requestCalibration['automatic'], 'efficiency' => $requestCalibration['efficiency'] * 100,
        ];
        if (!$forecast['directCorrection'] && $forecast['calibrationEnabled'] && ($calibration['key'] ?? '') === $calibrationKey
            && isset($calibration['factor']) && max([0, ...$forecast['adjustableDays']]) > 0) {
            $appliedCalibration = ['percent' => round(($correction - 1) * 100, 1), 'automatic' => $calibration['automatic'] ?? false];
            if ($forecast['partialCalibration']) {
                $appliedCalibration['partial'] = true;
            }
            foreach ($forecast['adjustableDays'] as $offset => $contribution) {
                if ($contribution > 0) {
                    $mixedForecast[$offset]['correctionFactor'] = $correction;
                }
            }
        }
        $forecast['mixed'] = $mixedForecast;
        $forecast['hourly'] = $hourlyForecast;
        $forecast['group'] = $group;
        $forecast['applied'] = $appliedCalibration;
        $forecast['comparison'] = $forecast['directCorrection'] ? ($requestCalibration['comparison'] ?? []) : $calibration;
        $forecast['summary'] = [
            'name' => 'Gruppe ' . $group . ' · ' . implode(' + ', array_column($sources, 'label')),
            'today' => $mixedForecast[0]['value'], 'tomorrow' => $mixedForecast[1]['value'],
            'efficiency' => $forecast['meteoblueUsed'], 'factor' => $correction,
            'enabled' => $forecast['calibrationEnabled'], 'days' => $calibration['review']['count'] ?? 0,
        ];
        return $forecast;
    }

    private function forecastView(array $state, DateTimeImmutable $today, int $now, array $sources): array
    {
        $days = [];
        for ($offset = 0; $offset < count(self::FORECAST_DAYS); $offset++) {
            $days[] = $today->modify('+' . $offset . ' days');
        }
        $daylight = [];
        if (in_array('solcast', array_column($sources, 'provider'), true)) {
            $location = ForecastSources::symconLocation(true);
            $daylight = array_map(static fn(DateTimeImmutable $day): ?array =>
                ForecastSources::daylightWindow($day, $location), $days);
        }
        $directCorrection = count($sources) === 1 && $sources[0]['provider'] === 'meteoblue';
        $calibratedSources = count(array_filter($sources, static fn(array $source): bool => $source['autoCalibration']));
        $meteoblueBase = $directCorrection ? $sources[0]['parameters']['power_efficiency'] : null;
        $meteoblueUsed = null;
        $meteoblueCalibration = null;
        $meteoblueRows = [];
        $hourSlots = [];
        if (array_filter($sources, static fn(array $source): bool => $source['hourly'] || $source['provider'] === 'solcast') !== []) {
            $end = $days[2]->getTimestamp();
            for ($start = $days[0]->getTimestamp(); $start < $end; $start += 3600) {
                $hourSlots[] = [
                    'start' => $start, 'end' => min($start + 3600, $end),
                    'daylight' => $daylight[$start < $days[1]->getTimestamp() ? 0 : 1] ?? null,
                ];
            }
        }
        $areas = [];
        $errors = [];
        foreach ($sources as $source) {
            $cache = $state['forecastSources'][$source['key']] ?? [];
            $rows = $now - ($cache['updated'] ?? 0) <= 36 * 3600 ? $cache['rows'] ?? [] : [];
            $daily = $source['provider'] === 'meteoblue';
            $intervals = !$daily ? $rows : [];
            if ($source['hourly'] && $now - ($cache['hoursUpdated'] ?? 0) <= 36 * 3600) {
                $intervals = $cache['hours'] ?? [];
            }
            $applied = $cache['meteoblueCalibration'] ?? null;
            if ($directCorrection && ($rows !== [] || $intervals !== [])) {
                $meteoblueCalibration = $applied;
                $meteoblueUsed = $applied['efficiency'] ?? $meteoblueBase;
                $meteoblueRows = array_column($rows, null, 'start');
            } elseif ($applied !== null) {
                $rows = $this->correctForecast($rows, 1 / $applied['ratio']);
                $intervals = $this->correctForecast($intervals, 1 / $applied['ratio']);
            }
            // Retain averaging for duplicate named areas in pre-group configurations.
            $area = $source['area'] === '' ? 'source:' . count($areas) : 'legacy:' . $source['area'];
            $areas[$area][] = [
                'calibrate' => $source['autoCalibration'],
                'days' => array_map(static fn(int $index): ?float =>
                    Providers::dayEnergy($rows, $days[$index], $daily, $daylight[$index] ?? null), array_keys($days)),
                'hours' => array_map(static function (array $slot) use ($intervals, $daily): ?float {
                    $duration = $slot['end'] - $slot['start'];
                    $energy = $daily
                        ? Providers::intervalEnergy($intervals, $slot['start'], $slot['end'])
                        : Providers::solcastHourEnergy($intervals, $slot['start'], $slot['end'], $slot['daylight']);
                    return $energy === null ? null : $energy * 3600 / $duration;
                }, $hourSlots),
            ];
            if (!empty($cache['error'])) {
                $errors[] = $source['label'] . ' · ' . $cache['error'];
            }
        }
        $mixed = $adjustableDays = [];
        foreach ($days as $offset => $day) {
            [$value, $adjustableDays[$offset]] = $this->forecastTotal($areas, $offset, 'days');
            $mixed[] = [
                'start' => $day->getTimestamp(), 'end' => $day->modify('+1 day')->getTimestamp(),
                'value' => $value,
            ];
            if ($directCorrection && $value !== null) {
                $mixed[$offset]['efficiency'] = $meteoblueRows[$day->getTimestamp()]['efficiency'] ?? $meteoblueUsed;
            }
        }
        $hourly = $adjustableHours = [];
        foreach ($hourSlots as $index => $slot) {
            [$value, $adjustableHours[$index]] = $this->forecastTotal($areas, $index, 'hours');
            $hourly[] = ['start' => $slot['start'], 'end' => $slot['end'], 'value' => $value];
        }
        $selected = $sources[0] ?? null;
        return [
            'mixed' => $mixed, 'hourly' => $hourly, 'hasSources' => $sources !== [],
            'directCorrection' => $directCorrection, 'meteoblueCalibration' => $meteoblueCalibration,
            'meteoblueBase' => $meteoblueBase, 'meteoblueUsed' => $meteoblueUsed,
            'calibrationEnabled' => $calibratedSources > 0,
            'partialCalibration' => $calibratedSources > 0 && $calibratedSources < count($sources),
            'adjustableDays' => $adjustableDays, 'adjustableHours' => $adjustableHours,
            'label' => match (true) {
                count($areas) > 1 => 'Summe der Teilanlagen',
                $sources === [] => 'Keine aktive Quelle für die Solarprognose',
                count($sources) === 1 => $selected['label'],
                default => 'Mittelwert der Prognosen',
            },
            'error' => implode(' · ', $errors),
        ];
    }

    private function correctForecast(array $rows, float $factor, ?array $contributions = null): array
    {
        foreach ($rows as $index => &$row) {
            if ($row['value'] !== null) {
                $row['value'] += ($contributions[$index] ?? $row['value']) * ($factor - 1);
            }
        }
        return $rows;
    }

    private function forecastTotal(array $areas, int $index, string $period): array
    {
        if ($areas === []) {
            return [null, 0.0];
        }
        $total = $adjustable = 0.0;
        foreach ($areas as $members) {
            $sum = $selected = 0.0;
            $count = 0;
            foreach ($members as $source) {
                $value = $source[$period][$index];
                if ($value !== null) {
                    $sum += $value;
                    $selected += $source['calibrate'] ? $value : 0.0;
                    $count++;
                }
            }
            if ($count === 0) {
                return [null, 0.0];
            }
            $total += $sum / $count;
            $adjustable += $selected / $count;
        }
        return [$total, $adjustable];
    }

    private function updateTile(array $tile): void
    {
        $data = json_encode($tile, JSON_THROW_ON_ERROR);
        if ($data !== $this->ReadAttributeString('Tile')) {
            $this->WriteAttributeString('Tile', $data);
            $this->UpdateVisualizationValue($data);
        }
        $this->updateWebPanels($tile);
    }

    private function updateLock(): string
    {
        return 'PVOptimierung.' . $this->InstanceID;
    }

    private function syncInputSubscriptions(array $energy, array $plants): void
    {
        $powerVariables = array_merge(
            array_keys($energy['gridMeters']),
            array_column($energy['loads'], 'powerVariable'),
            array_column($energy['loads'], 'commandVariable'),
            array_column($energy['batteries'], 'powerVariable'),
            array_column($energy['batteries'], 'levelVariable'),
            array_column($energy['wallboxes'], 'socVariable'),
            array_column($plants, 'power')
        );
        $inputs = array_fill_keys($powerVariables, self::POWER_UPDATE_DELAY);
        $inputs[$energy['market']] = self::INPUT_UPDATE_DELAY;
        foreach ($energy['loads'] as $mode => $load) {
            foreach (EnergyManager::conditionVariables($load['condition']) as $id) {
                $inputs[$id] ??= self::INPUT_UPDATE_DELAY;
            }
            $inputs[$mode] = self::INPUT_UPDATE_DELAY;
            if (is_bool($load['command'])) {
                $inputs[$load['commandVariable']] = self::INPUT_UPDATE_DELAY;
            }
        }
        foreach (array_column($energy['wallboxes'], 'plugVariable') as $id) {
            $inputs[$id] = self::INPUT_UPDATE_DELAY;
        }
        $inputs = array_filter($inputs, fn(int $id): bool => $id > 1 && IPS_VariableExists($id)
            && IPS_GetParent($id) !== $this->InstanceID, ARRAY_FILTER_USE_KEY);
        $mapping = json_encode($inputs, JSON_THROW_ON_ERROR);
        if ($this->GetBuffer('InputUpdates') !== $mapping) {
            $this->SetBuffer('InputUpdates', $mapping);
        }

        $manager = $energy['available'] ? $this->ReadPropertyInteger('EnergyManagerInstance') : 0;
        $registered = $this->GetMessageList();
        foreach ($registered as $id => $messages) {
            if (!isset($inputs[$id]) && in_array(VM_UPDATE, $messages, true)) {
                $this->UnregisterMessage($id, VM_UPDATE);
            }
            if ($id !== $manager && in_array(IM_CHANGESETTINGS, $messages, true)) {
                $this->UnregisterMessage($id, IM_CHANGESETTINGS);
            }
        }
        foreach (array_keys($inputs) as $id) {
            if (!in_array(VM_UPDATE, $registered[$id] ?? [], true)) {
                $this->RegisterMessage($id, VM_UPDATE);
            }
        }
        if ($manager > 1 && !in_array(IM_CHANGESETTINGS, $registered[$manager] ?? [], true)) {
            $this->RegisterMessage($manager, IM_CHANGESETTINGS);
        }
    }

    private function forecastMeters(array $plants): array
    {
        $meters = [];
        foreach ($plants as $plant) {
            $id = $plant['power'];
            if ($id <= 0 || ($meters[$id] ?? $plant['unit']) !== $plant['unit']) {
                return [];
            }
            $meters[$id] = $plant['unit'];
        }
        ksort($meters);
        return $meters;
    }

    private function forecastCalibrationContext(array $meters, DateTimeZone $zone, array $state, int $group = 1): array
    {
        $rows = array_filter($this->forecastRows(), static fn(array $row): bool => (int) $row['Group'] === $group);
        $signature = ForecastSources::signature($rows, $zone, ForecastSources::symconLocation());
        $key = hash('sha256', serialize([$meters, $zone->getName(), $signature]));
        $legacy = $state['legacyForecastCalibration'] ?? [];
        if (($legacy['signature'] ?? '') === json_encode($signature, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)) {
            $fields = json_decode($legacy['fields'], true, 512, JSON_THROW_ON_ERROR);
            $key = hash('sha256', serialize([$meters, $zone->getName(), ...$fields]));
        }
        $reference = null;
        if (count($signature) === 1 && $signature[0][0] === 'meteoblue') {
            $base = $signature[0][2][0]['power_efficiency'];
            if (is_finite($base) && $base > 0) {
                $signature[0][2][0]['power_efficiency'] = null;
                $reference = [
                    'base' => $base, 'signature' => $signature,
                    'key' => hash('sha256', serialize([$meters, $zone->getName(), $signature])),
                ];
            }
        }
        return ['key' => $key, 'group' => $group, 'efficiencyReference' => $reference];
    }

    private function configuredForecastMeters(array $energy): array
    {
        $plants = $this->productionMeters($energy);
        return $this->forecastMeters($plants);
    }

    private function storedForecastCalibration(int $group = 1): array
    {
        if ($group !== 1) {
            return json_decode($this->ReadAttributeString('GroupCalibration'), true)[$group] ?? [];
        }
        return json_decode($this->ReadAttributeString('ForecastCalibration'), true) ?? [];
    }

    private function forecastCorrection(array $current, string $key): float
    {
        return ($current['key'] ?? '') === $key ? (float) ($current['factor'] ?? 1.0) : 1.0;
    }

    private function meteoblueCalibration(array $current, string $key, float $base): ?array
    {
        if (($current['key'] ?? '') !== $key || !isset($current['factor']) || !is_finite($base) || $base <= 0) {
            return null;
        }
        $efficiency = max(0.00001, min(1.0, round($base * $this->forecastCorrection($current, $key), 5)));
        return [
            'base' => $base, 'efficiency' => $efficiency, 'ratio' => $efficiency / $base,
            'automatic' => $current['automatic'] ?? false,
            'comparison' => array_intersect_key($current, ['count' => true, 'predicted' => true, 'measured' => true]),
        ];
    }

    private function reviewForecastCalibration(array $current, array $state, array $meters, array $context, DateTimeImmutable $today): array
    {
        $key = $context['key'];
        $date = $today->format('Y-m-d');
        $review = $current['review'] ?? [];
        $reference = $context['efficiencyReference']['key'] ?? null;
        if (($review['key'] ?? '') === $key && ($review['date'] ?? '') === $date && ($review['efficiencyReference'] ?? null) === $reference) {
            return $current;
        }
        try {
            if ($context['group'] !== 1) {
                $state['forecastJournal'] = $state['groupJournals'][$context['group']] ?? [];
            }
            $result = ForecastVerification::compare($state, $meters, $key, $today, $context['efficiencyReference']);
        } catch (Throwable $error) {
            $this->SendDebug('Solarprognose', $error->getMessage(), 0);
            $result = ['factor' => null, 'count' => 0];
        }
        if ($result['factor'] !== null) {
            $current = $this->forecastCalibrationResult($context, $today, $result, true);
        } else {
            $current['review'] = ['key' => $key, 'date' => $date, 'count' => $result['count'], 'efficiencyReference' => $reference];
        }
        $this->saveForecastCalibration($current, $context['group']);
        return $current;
    }

    private function forecastCalibrationResult(array $context, DateTimeImmutable $today, array $result, bool $automatic): array
    {
        $key = $context['key'];
        $date = $today->format('Y-m-d');
        return [
            'key' => $key, 'date' => $date, 'automatic' => $automatic,
            'factor' => $result['factor'], 'count' => $result['count'],
            'predicted' => $result['predicted'], 'measured' => $result['measured'],
            'review' => [
                'key' => $key, 'date' => $date, 'count' => $result['count'],
                'efficiencyReference' => $context['efficiencyReference']['key'] ?? null,
            ],
        ];
    }

    private function saveForecastCalibration(array $current, int $group = 1): void
    {
        if ($group !== 1) {
            $all = json_decode($this->ReadAttributeString('GroupCalibration'), true) ?? [];
            $all[$group] = $current;
            $this->WriteAttributeString('GroupCalibration', json_encode($all, JSON_THROW_ON_ERROR));
            return;
        }
        $this->WriteAttributeString('ForecastCalibration', json_encode((object) $current, JSON_THROW_ON_ERROR));
    }

    private function productionMeters(array $energy): array
    {
        $meters = [];
        foreach ($energy['plants'] as $row) {
            $id = (int) ($row['VariableID'] ?? 0);
            if ($id <= 1 || !IPS_VariableExists($id) || IPS_GetParent($id) === $this->InstanceID) {
                $id = 0;
            }
            $name = trim((string) ($row['Name'] ?? ''));
            $meters[$id] = ['name' => $name ?: ($id ? IPS_GetName($id) : 'PV-Anlage'), 'power' => $id, 'unit' => 'w'];
        }
        return array_values($meters);
    }

    private function dynamicPurchaseTariff(): bool
    {
        return $this->ReadPropertyString('PurchaseTariffType') === 'dynamic';
    }

    private function purchaseTariff(): array
    {
        $split = $this->ReadPropertyString('PurchaseTariffInput') === 'split';
        return [
            'split' => $split,
            'highEnergy' => $this->purchasePriceProperty($split ? 'FixedPurchasePrice' : 'PurchaseTotalPrice'),
            'highGrid' => $split ? $this->purchasePriceProperty('FixedGridPrice') : 0,
            'lowEnergy' => $this->purchasePriceProperty($split ? 'OffPeakPurchasePrice' : 'OffPeakTotalPrice'),
            'lowGrid' => $split ? $this->purchasePriceProperty('OffPeakGridPrice') : 0,
            'dual' => $this->ReadPropertyBoolean('DualTariff'),
            'start' => trim($this->ReadPropertyString('OffPeakStart')),
            'end' => trim($this->ReadPropertyString('OffPeakEnd')),
            'weekends' => $this->ReadPropertyBoolean('OffPeakWeekends'),
        ];
    }

    private function purchasePriceProperty(string $field): float
    {
        return $this->ReadPropertyString('Currency') === 'CHF'
            ? $this->ReadPropertyFloat($field . 'Rappen') / 100
            : $this->ReadPropertyFloat($field);
    }

    private function fixedPurchaseTariffAt(int $now, DateTimeZone $zone): ?array
    {
        $tariff = $this->purchaseTariff();
        $purchase = PurchaseTariff::at($now, $zone, $tariff);
        return isset($purchase['total']) ? $purchase + ['split' => $tariff['split']] : null;
    }

    private function notifyControlChanges(array &$state, int $now, bool $pv, int $limit, ?array $pause, array $missing, bool $testing = false): void
    {
        $previous = $state['notificationState'] ?? [];
        if ($testing !== ($previous['testing'] ?? false) || $pv !== ($previous['pv'] ?? false) || ($pv && $limit !== ($previous['limit'] ?? $limit))) {
            $this->pushChange('PV', $pv ? 'Einspeisebegrenzung aktiv' : 'Einspeisebegrenzung inaktiv',
                $testing ? "Einspeisetest · Erlaubte Einspeisung $limit W." : ($pv ? "Negative Vergütung · Erlaubte Einspeisung $limit W." : 'Die wirtschaftliche Einschränkung ist aufgehoben.'));
        }
        $paused = $pause !== null;
        if ($paused !== ($previous['paused'] ?? false)) {
            $this->pushChange('Wallbox', $paused ? 'Ladepause gestartet' : 'Ladepause beendet',
                $paused ? $pause['device'] . ' · Geplant bis ' . date('d.m. H:i', $pause['start']) . ' Uhr.'
                    : 'Der Energie Manager entscheidet wieder über die Ladung.');
        }

        $faults = [];
        $since = [];
        foreach ($missing as $name => $unavailable) {
            if ($unavailable === null) {
                continue;
            }
            if ($unavailable) {
                $since[$name] = $previous['since'][$name] ?? $now;
                if ($now - $since[$name] >= 900) {
                    $faults[$name] = true;
                    if (empty($previous['faults'][$name])) {
                        $this->pushChange('Faults', 'Daten fehlen', $name . ' · Seit mindestens 15 Minuten kein aktueller Wert.');
                    }
                }
            } elseif (!empty($previous['faults'][$name])) {
                $this->pushChange('Faults', 'Daten wieder verfügbar', $name . ' · Aktueller Wert vorhanden.');
            }
        }
        $state['notificationState'] = compact('pv', 'limit', 'paused', 'faults', 'since', 'testing');
    }

    private function solarBalance(
        DateTimeImmutable $today, int $now, ?array $daylight, array $forecast, array $summaries,
        array $groups, ?float $actual, ControlJournal $journal
    ): ?array {
        $date = $today->format('Y-m-d');
        if (!$forecast['hasSources'] || $daylight === null || $now < $daylight['end'] + 1800
            || $this->ReadAttributeString('SolarBalanceDate') === $date) {
            return null;
        }

        // Use the same corrected group totals and combined forecast as the dashboard.
        $expected = $forecast['mixed'][0]['value'];
        $tomorrow = $forecast['mixed'][1]['value'];
        $energy = static fn(?float $value): string => $value === null
            ? 'nicht verfügbar' : number_format($value, 1, ',', '') . ' kWh';
        $difference = static function (float $value) use ($actual, $energy): string {
            $delta = $actual - $value;
            $result = (round($delta, 1) > 0 ? '+' : '') . $energy($delta);
            if ($value > 0) {
                $percent = round(100 * $delta / $value, 1);
                $result .= ' (' . ($percent > 0 ? '+' : '') . number_format($percent, 1, ',', '') . ' %)';
            }
            return $result;
        };
        $lines = [
            'Tagesprognose ' . $energy($expected),
            $actual === null ? 'Ertrag unbekannt · Messwerte unvollständig' : 'Produziert ' . $energy($actual),
        ];
        if ($expected !== null && $actual !== null) {
            $lines[] = 'Abweichung ' . $difference($expected);
        }
        $lines[] = 'Prognose morgen ' . $energy($tomorrow);
        $message = implode("\n", $lines);
        $sources = array_values($groups);
        foreach ($summaries as $index => $summary) {
            $providers = array_unique(array_column($sources[$index], 'provider'));
            $name = $summary['name'];
            foreach ($providers as $provider) {
                $label = ForecastSources::PROVIDERS[$provider] ?? $provider;
                if (stripos($name, $label) === false) {
                    $name .= ' · ' . $label;
                }
            }
            $value = $summary['today'];
            $lines[] = $name . ' · ' . $energy($value)
                . ($value !== null && $actual !== null ? ' · Abweichung ' . $difference($value) : '');
        }
        $journal->note('solar-balance', [
            'kind' => 'forecast', 'device' => 'Solar-Tagesbilanz',
            'action' => $actual === null ? 'Messwerte unvollständig' : $energy($actual) . ' produziert',
            'reason' => implode("\n", $lines),
        ]);
        return ['title' => 'Solar-Tagesbilanz · ' . $today->format('d.m.Y'), 'message' => $message];
    }

    private function pushChange(string $topic, string $title, string $message): void
    {
        foreach ($this->pushTargets($topic) as $target) {
            try {
                if ($this->pushVisualizationAvailable($target)) {
                    if (@VISU_PostNotification($target, $title, $message, 'Info', $this->InstanceID) === false) {
                        $this->SendDebug('Push #' . $target, 'Versand fehlgeschlagen · ' . $title, 0);
                    }
                }
            } catch (Throwable $error) {
                $this->SendDebug('Push #' . $target, $error->getMessage(), 0);
            }
        }
    }

    private function pushTargets(?string $topic = null): array
    {
        $rows = json_decode($this->ReadPropertyString('PeakPushVisualizations'), true);
        $targets = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if ($topic === null ? !empty($row['Enabled']) || !empty($row['PV']) || !empty($row['Wallbox']) || !empty($row['Faults'])
                || !empty($row['SolarBalance'])
                : !empty($row[$topic])) {
                $targets[(int) ($row['Instance'] ?? 0)] = true;
            }
        }
        return array_keys($targets);
    }

    private function pushVisualizationAvailable(int $id): bool
    {
        return $id > 0 && IPS_InstanceExists($id) && function_exists('VISU_PostNotification')
            && IPS_GetInstance($id)['ModuleInfo']['ModuleID'] === self::TILE_VISUALIZATION;
    }

    private function notifyForecastCorrection(array &$state, int $now): void
    {
        $notice = $state['forecastPush'] ?? null;
        if ($notice === null || $notice['expires'] <= $now) {
            unset($state['forecastPush']);
            return;
        }
        $attempts = array_intersect_key($notice['attempts'], array_fill_keys($this->pushTargets('Enabled'), true));
        foreach ($attempts as $target => $last) {
            if ($now - $last < 900 || !$this->pushVisualizationAvailable($target)) {
                continue;
            }
            $attempts[$target] = $now;
            try {
                if (@VISU_PostNotification($target, 'Solarprognose angepasst', $notice['text'], 'Info', $this->InstanceID) !== false) {
                    unset($attempts[$target]);
                }
            } catch (Throwable $error) {
                $this->SendDebug('Solarprognose #' . $target, $error->getMessage(), 0);
            }
        }
        if ($attempts === []) {
            unset($state['forecastPush']);
        } else {
            $state['forecastPush']['attempts'] = $attempts;
        }
    }

    private function wallboxPauseHint(array $energy): string
    {
        $wallbox = $this->selectedWallbox($energy);
        if ($wallbox === null) {
            return '';
        }
        $pause = EnergyManager::ident($this->InstanceID, 'WallboxChargePause');
        $hints = [];
        if (!is_bool($wallbox['plugged'])) {
            $hints[] = 'Steckerstatus fehlt oder ist nicht eindeutig. Genau eine boolesche Variable wie «Steckerstatus» oder «Fahrzeug angeschlossen» auf «gleich Ein» setzen.';
        }
        if ($pause <= 1 || !IPS_VariableExists($pause)) {
            $hints[] = 'Die Variable «Wallbox-Ladepause» fehlt in der PV-Einspeiseoptimierung.';
        } elseif (EnergyManager::wallboxConditionsWithoutPause($energy['loads'], $wallbox['modeVariable'], $pause) === null) {
            $hints[] = 'Ladepause fehlt oder ist falsch verknüpft. «Wallbox-Ladepause» (#' . $pause
                . ') nur bei dieser Wallbox genau einmal auf «gleich Aus» setzen.';
        }
        if (!$hints) {
            return '';
        }
        return 'Energie Manager → Wallboxen → «' . $wallbox['name'] . '» → Bedingungen → oberste UND-Gruppe'
            . "\n• " . implode("\n• ", $hints) . "\nManuell anpassen, übernehmen und die Konfiguration erneut prüfen.";
    }

    private function selectedWallbox(array $energy): ?array
    {
        $wallboxes = $energy['wallboxes'];
        $mode = $this->ReadPropertyInteger('WallboxSelection');
        if ($mode === 0 && count($wallboxes) === 1) {
            $mode = array_key_first($wallboxes);
        }
        return isset($wallboxes[$mode]) ? $wallboxes[$mode] + ['modeVariable' => $mode] : null;
    }

    private function vehicleLearning(array $wallbox, int $archive, int $now, ?float $currentSoC): array
    {
        $soc = $wallbox['socVariable'];
        $power = $wallbox['powerVariable'];
        $plug = $wallbox['plugVariable'];
        if ($archive <= 0 || $soc <= 0 || $power <= 0) {
            return [];
        }
        $key = implode(':', [$archive, $soc, $power, $plug, intdiv($now, 300), $currentSoC, $wallbox['connectedSince'] ?? 0]);
        $cache = json_decode($this->GetBuffer('VehicleLearning'), true) ?? [];
        $sameSource = ($cache['source'] ?? null) === [$archive, $soc, $power, $plug];
        if ($sameSource && ($cache['key'] ?? null) === $key && $now < ($cache['validUntil'] ?? 0)) {
            return $cache['sessions'];
        }
        $sessions = [];
        $validUntil = (intdiv($now, 300) + 1) * 300;
        try {
            $from = $now - 30 * 86400;
            $socRows = ArchiveHistory::recentReadings($archive, $soc, $from, $now);
            $latestSoC = $socRows[array_key_last($socRows)]['Value'] ?? null;
            if ($currentSoC !== null && (!is_numeric($latestSoC) || (float) $latestSoC !== $currentSoC)) {
                $validUntil = min($validUntil, $now + 15);
            }
            if (count($socRows) >= 2) {
                $plugRows = ArchiveHistory::recentReadings($archive, $plug, $from, $now);
                $lastPlug = $plugRows[array_key_last($plugRows)]['TimeStamp'] ?? null;
                // Reuse older connections during this charge. Rebuild once daily and on plug changes.
                $reuse = $sameSource && $lastPlug !== null && ($cache['lastPlug'] ?? null) === $lastPlug
                    && ($cache['day'] ?? null) === intdiv($now, 86400);
                // Once the last SoC has had time to settle, unchanged readings need no new power scan.
                $socKey = hash('sha256', serialize([array_column($socRows, 'TimeStamp'), array_column($socRows, 'Value')]));
                if ($reuse && ($cache['socKey'] ?? null) === $socKey && ($currentSoC === null || $currentSoC === (float) $latestSoC)
                    && ($cache['readAt'] ?? 0) >= $socRows[array_key_last($socRows)]['TimeStamp'] + 900) {
                    $cache['sessions'] = array_values(array_filter($cache['sessions'], static fn(array $s): bool => $s['start'] >= $from));
                    $cache['key'] = $key;
                    $cache['validUntil'] = $validUntil;
                    $this->SetBuffer('VehicleLearning', json_encode($cache, JSON_THROW_ON_ERROR));
                    return $cache['sessions'];
                }
                if ($reuse) {
                    $sessions = array_values(array_filter($cache['sessions'], static fn(array $s): bool =>
                        $s['start'] >= $from && $s['last'] < $lastPlug));
                    $socRows = array_values(array_filter($socRows, static fn(array $r): bool => $r['TimeStamp'] > $lastPlug));
                    $from = $lastPlug;
                }
                if (count($socRows) >= 2) {
                    $energy = VehicleChargingHistory::energyFromPower(
                        ArchiveHistory::chargingReadings($archive, $power, $from, $now, $socRows),
                        $now
                    );
                    $sessions = array_merge($sessions, VehicleChargingHistory::sessions($socRows, $energy, $plugRows));
                }
            }
        } catch (Throwable $error) {
            $this->SendDebug('Fahrzeug-Ladeenergie', $error->getMessage(), 0);
            return $sameSource ? $cache['sessions'] : [];
        }
        $this->SetBuffer('VehicleLearning', json_encode([
            'socKey' => $socKey ?? null, 'readAt' => $now,
            'lastPlug' => $lastPlug ?? null, 'day' => intdiv($now, 86400),
            'key' => $key, 'source' => [$archive, $soc, $power, $plug], 'sessions' => $sessions, 'validUntil' => $validUntil,
        ], JSON_THROW_ON_ERROR));
        return $sessions;
    }

    private function chargeConnection(array $box): string
    {
        return $box['modeVariable'] . ':' . $box['socVariable'] . ':' . ($box['connectedSince'] ?? 0);
    }

    // A stopped car is evidence of a target only while charging is still offered.
    private function observedTarget(array $box, ?array $current, int $now, int $override): ?float
    {
        $soc = $box['soc'];
        $eligible = $box['plugged'] === true && $box['connectedSince'] > 0 && $override === 0
            && $current !== null && $current['points'] >= VehicleChargingHistory::MINIMUM_PROFILE_SOC_GAIN
            && $soc !== null && $soc > 0 && abs($current['soc'] - $soc) < 0.01
            && $box['power'] !== null && $box['power'] <= 50 && !$this->GetValue('WallboxChargePause')
            && ($soc >= 100 || (is_numeric($box['command'] ?? null)
                && $box['command'] > 0 && ($box['mode'] === EnergyManager::LOAD_ACTIVE
                    || ($box['mode'] === EnergyManager::LOAD_AUTOMATIC && $box['minimumPower'] > 0
                        && ($box['surplus'] ?? 0) >= $box['minimumPower']))));
        if (!$eligible) {
            $this->SetBuffer('ChargeStop', '');
            return null;
        }
        $key = $this->chargeConnection($box) . ':' . $soc;
        $stop = json_decode($this->GetBuffer('ChargeStop'), true) ?? [];
        $since = ($stop['key'] ?? '') === $key && $now - $stop['seen'] <= 90 ? $stop['since'] : $now;
        $this->SetBuffer('ChargeStop', json_encode(['key' => $key, 'since' => $since, 'seen' => $now], JSON_THROW_ON_ERROR));
        return $soc >= 100 || $now - $since >= 900 ? (float) $soc : null;
    }

    // Only the archive scan is limited to 30 days. Keep one summary per connection.
    private function rememberCharges(array $wallbox, array $sessions): array
    {
        $source = $wallbox['modeVariable'] . ':' . $wallbox['socVariable'];
        $raw = $this->ReadAttributeString('VehicleChargeHistory');
        $history = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $saved = $history[$source] ?? [];
        $dirty = false;
        foreach ($sessions as $session) {
            if ($session['points'] < VehicleChargingHistory::MINIMUM_PROFILE_SOC_GAIN) {
                continue;
            }
            $key = $session['plug'] ?? $session['start'];
            $known = $saved[$key] ?? null;
            if ($known === null) {
                // A rolling window can lose the plug event and part of the first charge.
                foreach ($saved as $id => $previous) {
                    if ($previous['last'] >= $session['start'] && $previous['start'] <= $session['last']) {
                        $key = $id;
                        $known = $previous;
                        break;
                    }
                }
            }
            if (isset($known['target']) && $known['last'] === $session['last'] && $known['soc'] == $session['soc']) {
                $session['target'] = $known['target'];
            }
            if ($known !== null && ($session['last'] < $known['last']
                || ($session['start'] > $known['start'] && $session['last'] === $known['last'])
                || $known == $session)) {
                continue;
            }
            $saved[$key] = $session;
            $dirty = true;
        }
        if ($dirty) {
            $history[$source] = $saved;
            $this->WriteAttributeString('VehicleChargeHistory', json_encode($history, JSON_THROW_ON_ERROR));
        }
        return $saved;
    }

    private function wallboxView(
        array $wallbox, int $archive, array $series, array $prices, array $negativeWindows, int $now
    ): array {
        $plug = $wallbox['plugVariable'];
        $plugged = $wallbox['plugged'];
        $socVariable = $wallbox['socVariable'];
        $soc = $wallbox['soc'];
        $waitingSoc = $wallbox['waitingSoc'];
        $connectedSince = $wallbox['connectedSince'];
        $sessions = $this->vehicleLearning($wallbox, $archive, $now, $soc);
        $recent = $sessions[array_key_last($sessions)] ?? null;
        $current = null;
        if ($soc !== null && $recent !== null) {
            $currentConnection = $plugged === true
                ? $recent['start'] > $connectedSince
                : $recent['last'] >= $now - 900 && ($wallbox['power'] ?? 0) > 50;
            if ($currentConnection && $soc >= $recent['soc'] - 2) {
                $current = $recent;
            }
        }
        $connection = $this->chargeConnection($wallbox);
        $choice = json_decode($this->ReadAttributeString('ChargeTarget'), true);
        $override = $plugged && ($choice['connection'] ?? '') === $connection ? $choice['target'] : 0;
        $observed = $this->observedTarget($wallbox, $current, $now, $override);
        if ($observed !== null) {
            $sessions[array_key_last($sessions)]['target'] = $observed;
        }
        $saved = $this->rememberCharges($wallbox, $sessions);
        // Only fresh archive data may identify the current vehicle. Never let it confirm itself.
        $prior = $current === null ? $saved : array_filter($saved, static fn(array $s): bool =>
            $s['last'] < $current['start'] && ($current['plug'] === null || $s['plug'] !== $current['plug']));
        $profiles = VehicleChargingHistory::profiles($prior);
        $estimate = $current === null ? null : VehicleChargingHistory::currentEstimate($current, $profiles);
        $match = $estimate['profile'] ?? null;
        $learned = $match !== null ? $profiles[$match]['target'] : null;
        $target = $override ?: ($learned ?? 100);
        // Show the live session once, without letting it confirm its own planning estimate.
        if ($current !== null && $current['points'] >= VehicleChargingHistory::MINIMUM_PROFILE_SOC_GAIN) {
            $profiles = VehicleChargingHistory::profiles($saved, $current['start']);
        } elseif ($current !== null && count($prior) !== count($saved)) {
            $profiles = VehicleChargingHistory::profiles($saved);
        } elseif ($match !== null) {
            $profiles[$match]['active'] = true;
        }
        $remaining = max(0, $target - ($soc ?? $target)) / 100;
        $levelSamples = array_filter($series[$socVariable] ?? [], static fn(float $value, int $time): bool =>
            $value >= 0 && $value <= 100 && (!$waitingSoc || $time < $connectedSince)
            && ($plug === 0 || ($series[$plug][$time] ?? 0.0) === 1.0), ARRAY_FILTER_USE_BOTH);
        return [
            'mode' => $wallbox['mode'], 'plugged' => $plugged, 'soc' => $soc, 'power' => $wallbox['power'],
            'estimates' => $profiles,
            'connection' => $plugged && $connectedSince ? $connection : null,
            'target' => $target, 'override' => $override, 'learnedTarget' => $learned,
            'planningCapacity' => $estimate['planningCapacity'] ?? null,
            'learningStatus' => match (true) {
                $waitingSoc => 'Warte auf aktuellen Ladestand',
                $socVariable <= 0 => $this->ReadPropertyInteger('ExternalVehicleSoC') > 0
                    ? 'Externe SoC-Variable prüfen.' : 'Fahrzeug-SoC im Energie Manager fehlt.',
                $estimate['ambiguous'] ?? false => 'Mehrere Ladeprofile passen zum aktuellen SoC-Verlauf.',
                $estimate !== null, $plugged === false => '',
                default => 'Erste Schätzung ab 5 Prozentpunkten Ladestandsanstieg.',
            },
            'estimatedCapacity' => $estimate['capacity'] ?? null,
            'energyToFull' => $estimate === null ? null : $estimate['capacity'] * $remaining,
            'energyToFullForControl' => isset($estimate['planningCapacity']) ? $estimate['planningCapacity'] * $remaining : null,
            'estimateProvisional' => $estimate['provisional'] ?? false,
            'socSamples' => ArchiveHistory::points([$socVariable => 1.0], [$socVariable => $levelSamples]),
            'powerSamples' => ArchiveHistory::points([$wallbox['powerVariable'] => 0.001], $series),
            'windows' => $negativeWindows,
            'pricesAvailable' => (bool) array_filter($prices, static fn(array $row): bool => $row['end'] > $now && $row['value'] !== null),
        ];
    }

    private function updateWallboxPause(
        array $energy, ?array $wallbox, ?array &$view, array $forecast, ?float $pv, ?float $price, int $now,
        ControlJournal $journal, array $context
    ): array {
        $id = EnergyManager::ident($this->InstanceID, 'WallboxChargePause');
        $conditions = $wallbox === null || $id <= 0 ? null
            : EnergyManager::wallboxConditionsWithoutPause($energy['loads'], $wallbox['modeVariable'], $id);
        $previous = json_decode($this->GetBuffer('WallboxPause'), true) ?? [];
        $enabled = $this->ReadAttributeBoolean('WallboxControl');
        $plan = null;
        if ($enabled && $conditions !== null && $view['plugged'] === true && $price !== null && $price >= 0
            && $wallbox['mode'] === EnergyManager::LOAD_AUTOMATIC && EnergyManager::conditionPassing($conditions)
            && !$this->wallboxChargeOverride($wallbox['enable']) && !$this->wallboxChargeOverride($wallbox['overnight'])) {
            $chargeWatts = $previous === [] ? ($wallbox['power'] ?? 0) : $previous['chargeWatts'];
            $plan = EnergyPlan::wallboxPause($wallbox, $view, $forecast, $energy, $pv, min($wallbox['maximumPower'], $chargeWatts), $now, $view['reservation']);
            if ($plan !== null) {
                $plan['mode'] = $wallbox['modeVariable'];
                $plan['device'] = $wallbox['name'];
                if ($previous !== [] && ($previous['start'] !== $plan['start'] || $previous['mode'] !== $plan['mode'])) {
                    $plan = null;
                }
            }
        }
        $changed = $this->writeWallboxPause($plan, $now);
        $ended = json_decode($this->GetBuffer('WallboxPauseEnded'), true);
        if (is_array($ended) && $id > 0) {
            $journal->command('wallbox-pause', ['kind' => 'load', 'device' => $ended['device'],
                'action' => 'Ladepause beendet', 'reason' => 'Ladefreigabe an den Energie Manager zurückgeben', 'window' => $ended,
            ] + $context, [$id => false], true, false);
            $this->SetBuffer('WallboxPauseEnded', '');
        }
        if ($changed && $plan !== null && $id > 0) {
            $journal->command('wallbox-pause', [
                'kind' => 'load', 'device' => $plan['device'], 'action' => 'Ladepause vor Minuspreisfenster',
                'reason' => sprintf('Erwarteter PV-Überschuss %.1f kWh · Ladebedarf %.1f kWh', $plan['available'], $plan['required']),
                'window' => $plan,
            ] + $context, [$id => true], true, true);
        }
        $status = match (true) {
            !$enabled => '',
            $wallbox === null && empty($energy['configuredWallboxes']) => '',
            $wallbox === null => count($energy['wallboxes']) > 1
                ? 'Wallbox in der Konfiguration auswählen' : 'Wallbox im Energie Manager einrichten',
            $wallbox['mode'] === EnergyManager::LOAD_ACTIVE => 'Wallbox-Modus im Energie Manager · Aktiv',
            $wallbox['mode'] === EnergyManager::LOAD_INACTIVE => 'Wallbox-Modus im Energie Manager · Inaktiv',
            $wallbox['mode'] !== EnergyManager::LOAD_AUTOMATIC => 'Wallbox-Modus im Energie Manager unbekannt',
            !is_bool($wallbox['plugged']) => 'Steckerbedingung im Energie Manager prüfen',
            $conditions === null => 'Ladepause im Energie Manager verknüpfen',
            $plan !== null => 'Ladepause vor negativer Einspeisevergütung',
            $price !== null && $price < 0 => 'Minuspreisfenster · Energie Manager regelt',
            default => '',
        };
        return [$plan, $status];
    }

    private function wallboxChargeOverride(int $id): bool
    {
        return $id > 0 && IPS_VariableExists($id) && GetValue($id) === true;
    }

    public function CheckWallboxPause(): void
    {
        $this->writeWallboxPause(null, time(), true);
    }

    private function writeWallboxPause(?array $plan, int $now, bool $expireOnly = false): bool
    {
        $lock = 'PVOptimierung.WallboxPause.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 1000)) {
            throw new RuntimeException('Die Ladefreigabe wird gerade aktualisiert.');
        }
        try {
            $current = $this->GetValue('WallboxChargePause') === true;
            $previous = $current ? $this->GetBuffer('WallboxPause') : '';
            $previousExpiry = json_decode($previous, true)['expires'] ?? 0;
            if ($expireOnly && $previousExpiry > $now) {
                $this->SetTimerInterval('WallboxPauseGuard', ($previousExpiry - $now) * 1000);
                return false;
            }
            $paused = $plan !== null;
            $expires = $paused ? min($plan['start'], $now + 60) : 0;
            $this->SetBuffer('WallboxPause', $paused ? json_encode($plan + ['expires' => $expires], JSON_THROW_ON_ERROR) : '');
            $timer = $this->GetTimerInterval('WallboxPauseGuard');
            if ($expires !== $previousExpiry || $paused !== ($timer > 0)) {
                $this->SetTimerInterval('WallboxPauseGuard', $paused ? max(1, $expires - $now) * 1000 : 0);
            }
            if ($paused !== $current) {
                $this->setChanged('WallboxChargePause', $paused);
                if (!$paused && $previous !== '') {
                    $this->SetBuffer('WallboxPauseEnded', $previous);
                }
            }
            return $paused !== $current;
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function setChanged(string $ident, mixed $value): void
    {
        if ($this->GetValue($ident) !== $value) {
            $this->SetValue($ident, $value);
        }
    }

    private function testBlocker(?float $price, array $energy): string
    {
        if (!$this->ReadAttributeBoolean('FeedInControl')) {
            return 'Zuerst die automatische PV-Abregelung einschalten.';
        }
        if ($price === null || !is_finite($price) || $price < 0) {
            return 'Test nur bei gültiger, nicht negativer Vergütung möglich.';
        }
        $watts = (int) @IPS_GetObjectIDByIdent('MaximumFeedIn', $this->InstanceID);
        $active = (int) @IPS_GetObjectIDByIdent('MaximumFeedInActive', $this->InstanceID);
        if (empty($energy['available']) || $watts <= 1 || $active <= 1 || $energy['feedIn'] !== [2, $watts, $active]) {
            return '§9-Zuordnung im Energie Manager prüfen.';
        }
        if ($energy['import'] === null || $energy['export'] === null) {
            return 'Netzmesswerte fehlen.';
        }
        foreach ($energy['plants'] as $plant) {
            $id = (int) ($plant['RestrictVariableID'] ?? 0);
            if ($id > 1 && ($plant['MaximumProduction'] ?? 0) > 0 && IPS_VariableExists($id)
                && EnergyManager::productionActionAvailable($id)) {
                return '';
            }
        }
        return 'Im Energie Manager fehlt eine steuerbare PV-Anlage.';
    }

    private function testReading(array $energy): array
    {
        $plants = $this->productionMeters($energy);
        $pv = $this->measure($plants);
        $battery = $this->batteryHistory($energy['batteries'], []);
        $targets = [];
        foreach ($energy['plants'] as $row) {
            $id = (int) ($row['RestrictVariableID'] ?? 0);
            if ($id > 1 && IPS_VariableExists($id)) {
                $targets[] = ['name' => IPS_GetName($id) . ' (#' . $id . ')', 'watts' => EnergyManager::number($id)];
            }
        }
        return [
            'time' => time(), 'pv' => $pv, 'battery' => $battery['power'] ?? null, 'soc' => $battery['level'] ?? null,
            'house' => EnergyPlan::housePowerKW($energy, $pv, $battery),
            'import' => $energy['import'], 'export' => $energy['export'], 'targets' => $targets,
        ];
    }

    private function feedInTest(?float $price, array $energy, ?array $command): array
    {
        $test = json_decode($this->GetBuffer('FeedInTest'), true) ?? [];
        $now = time();
        $blocked = $this->testBlocker($price, $energy);
        $action = $command['action'] ?? '';
        if (isset($test['until'])) {
            if (!empty($energy['available'])) {
                $test['during'] = $this->testReading($energy);
                $test['duringLimit'] = $test['limit'];
            }
            if ($blocked !== '' || $action === 'StopFeedInTest' || $now >= $test['until']) {
                $test['ended'] = $now;
                unset($test['until']);
                $this->SetTimerInterval('FeedInTestGuard', 0);
            } else {
                if ($action === 'ChangeFeedInTest') {
                    $test['limit'] = $command['watts'];
                }
            }
        } elseif ($action === 'StartFeedInTest' && $blocked === '' && !$this->GetValue('MaximumFeedInActive')) {
            $test = ['before' => $this->testReading($energy), 'limit' => $command['watts'], 'until' => $now + 180];
            $this->SetTimerInterval('FeedInTestGuard', 180000);
        }
        if (isset($test['ended']) && !isset($test['after']) && $now >= $test['ended'] + 60 && $now < $test['ended'] + 120 && !empty($energy['available'])) {
            $test['after'] = $this->testReading($energy);
        }
        $this->SetBuffer('FeedInTest', json_encode($test, JSON_THROW_ON_ERROR));
        return $test + ['blocked' => $blocked];
    }

    private function publishFeedIn(
        ?float $price, array $energy = [], ?int $testLimit = null, bool $automationChanged = false
    ): ?string
    {
        $storedJournal = @$this->ReadAttributeString('ControlJournal');
        if (!is_string($storedJournal)) {
            return null;
        }
        $enabled = $this->ReadAttributeBoolean('FeedInControl');
        $valid = $price !== null && is_finite($price);
        $active = $enabled && $valid && ($price < 0 || $testLimit !== null);
        $limit = $testLimit ?? 0;
        $changed = $this->GetValue('MaximumFeedInActive') !== $active || $this->GetValue('MaximumFeedIn') !== $limit;
        // Withdraw first, or publish watts before activating the limit.
        if (!$active) {
            $this->setChanged('MaximumFeedInActive', false);
        }
        $this->setChanged('MaximumFeedIn', $limit);
        if ($active) {
            $this->setChanged('MaximumFeedInActive', true);
        }

        // A change in price availability alone is not a control action.
        if ($changed || $automationChanged) {
            $journal = new ControlJournal(json_decode($storedJournal, true) ?? [], time());
            $reason = !$valid ? 'Keine gültige Vergütung' : ($price < 0 ? 'Negative Einspeisevergütung' : 'Vergütung mindestens null');
            if ($testLimit !== null) {
                $reason = 'Manueller Einspeisetest';
            }
            $journal->note('feed-in', [
                'kind' => 'pv', 'device' => 'Energie Manager',
                'action' => ($active ? 'Vorgabe aktiv' : 'Vorgabe inaktiv') . " · $limit W",
                'reason' => ($enabled ? 'Automatik ein' : 'Automatik aus') . ' · ' . $reason,
                'currency' => $this->ReadPropertyString('Currency'), 'price' => $valid ? $price : null,
                'import' => $energy['import'] ?? null, 'export' => $energy['export'] ?? null
            ]);
            $this->WriteAttributeString('ControlJournal', json_encode($journal->data(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
        }

        $status = match (true) {
            $testLimit !== null => "PV · Einspeisetest mit $limit W",
            !$valid => 'PV · Vergütung fehlt',
            !$enabled => 'PV · Automatik aus',
            $active => "PV · Begrenzung auf $limit W",
            default => 'PV · Kein Eingriff'
        };
        return implode(" · ", [$status, ...$this->legacyLimitWarnings()]);
    }

    private function legacyLimitWarnings(): array
    {
        $stored = json_decode($this->ReadAttributeString('PVControlOwnership'), true) ?? [];
        $warnings = [];
        foreach ($stored as $id => $record) {
            $guard = (int) ($record['guard'] ?? 0);
            $original = $record['original'] ?? null;
            $enabled = !($record['switchWasOff'] ?? false);
            if ($original !== null && IPS_VariableExists((int) $id) && GetValue((int) $id) === $original
                && (!$guard || (IPS_VariableExists($guard) && (bool) GetValue($guard) === $enabled))) {
                continue;
            }
            $warnings[$id] = "Alte Begrenzung prüfen · #$id zuvor " . json_encode($original)
                . ($guard ? " · #$guard zuvor " . ($enabled ? 'Ein' : 'Aus') : '');
        }
        if (count($warnings) !== count($stored)) {
            $this->WriteAttributeString('PVControlOwnership', json_encode((object) array_intersect_key($stored, $warnings),
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
        }
        return array_values($warnings);
    }

    private function measure(array &$plants): ?float
    {

        $complete = $plants !== [];
        $sum = 0.0;
        foreach ($plants as &$plant) {
            $watts = EnergyManager::number($plant['power']);
            $plant['reading'] = $watts === null ? null : max(0.0, $watts) / 1000;
            $complete = $complete && $watts !== null;
            $sum += $plant['reading'] ?? 0.0;
        }
        unset($plant);
        return $complete ? $sum : null;
    }

}
